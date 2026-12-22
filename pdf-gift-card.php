<?php
/**
 * Plugin Name:       PDF Gift Cards for WooCommerce
 * Description:       Automatically generate personalized PDF gift cards for WooCommerce orders with a Drag & Drop template editor.
 * Version:           1.3.1
 * Author:            KafeStudio
 * Author URI:        https://kafestudio.fr
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       kafestudio-pdf-gift-cards
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 */

defined( 'ABSPATH' ) || exit;

// ── Constantes ────────────────────────────────────────────────────────────────
define( 'KSGC_VERSION',         '1.3.1' );
define( 'KSGC_PLUGIN_FILE',     __FILE__ );
define( 'KSGC_PLUGIN_DIR',      plugin_dir_path( __FILE__ ) );
define( 'KSGC_PLUGIN_URL',      plugin_dir_url( __FILE__ ) );
define( 'KSGC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );


// ── Autoloader ────────────────────────────────────────────────────────────────
spl_autoload_register( function ( string $class ) {
    $prefix = 'KSGC_';
    if ( strpos( $class, $prefix ) !== 0 ) return;

    $file_name = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

    $locations = [
        KSGC_PLUGIN_DIR . 'includes/' . $file_name,
        KSGC_PLUGIN_DIR . 'admin/'    . $file_name,
        KSGC_PLUGIN_DIR . 'public/'   . $file_name,
    ];

    foreach ( $locations as $path ) {
        if ( file_exists( $path ) ) {
            require_once $path;
            return;
        }
    }
} );

// ── Activation / Désactivation ────────────────────────────────────────────────
register_activation_hook( __FILE__, [ 'KSGC_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, function () {
    KSGC_Activator::deactivate();
} );

// ── WooCommerce HPOS ──────────────────────────────────────────────────────────
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', __FILE__, true
        );
    }
} );

// ── Bootstrap ─────────────────────────────────────────────────────────────────
add_action( 'plugins_loaded', 'ksgc_init' );
add_action( 'plugins_loaded', [ 'KSGC_Activator', 'maybe_upgrade' ], 5 );

function ksgc_init(): void {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo '<strong>KafeStudio PDF Gift Cards</strong> ' . esc_html__( 'requires WooCommerce to work.', 'kafestudio-pdf-gift-cards' );
            echo '</p></div>';
        } );
        return;
    }

    // Traductions : depuis WP 4.6 les .mo du Domain Path sont chargés tout seuls,
    // dans la langue de WordPress.

    KSGC_Woocommerce::init();
    KSGC_Coupons::init();
    KSGC_Cards::init();
    KSGC_Privacy::init();

    if ( is_admin() ) {
        KSGC_Admin::init();
    } else {
        KSGC_Public::init();
    }

    /**
     * Le plugin est chargé, WooCommerce présent.
     *
     * @since 1.3.1
     */
    do_action( 'ksgc_loaded' );
}

// ── Helpers globaux ───────────────────────────────────────────────────────────

function ksgc_upload_dir(): string {
    $upload = wp_upload_dir();
    $dir    = trailingslashit( $upload['basedir'] ) . 'pdf-gift-cards';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
        // « Deny from all » seul échoue sur Apache 2.4 sans mod_access_compat :
        // on écrit les deux syntaxes.
        file_put_contents(
            $dir . '/.htaccess',
            "Options -Indexes\n" .
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
        );
        // Nginx ignore .htaccess : un index.php vide empêche au moins le listage
        // du répertoire. Les noms de fichiers sont par ailleurs tirés au hasard
        // sur 96 bits, donc non devinables.
        file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
    }
    return $dir;
}

function ksgc_preview_dir(): string {
    $dir = ksgc_upload_dir() . '/previews';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
        file_put_contents(
            $dir . '/.htaccess',
            "<IfModule mod_authz_core.c>\n    Require all granted\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n    Allow from all\n    Satisfy Any\n</IfModule>\n"
        );
    }
    return $dir;
}

function ksgc_preview_base_url(): string {
    $upload = wp_upload_dir();
    return trailingslashit( $upload['baseurl'] ) . 'pdf-gift-cards/previews';
}

function ksgc_download_url( int $generated_id ): string {
    $args = [
        'ksgc_download' => $generated_id,
        'nonce'         => wp_create_nonce( 'ksgc_download_' . $generated_id ),
    ];

    // Le nonce expire au bout de 24 h et n'est pas valable pour un acheteur
    // invité : on joint la clé de commande, mécanisme standard de WooCommerce
    // pour donner accès à une commande sans compte (comme la page de réception).
    $row = KSGC_Database::get_generated( $generated_id );
    if ( $row && $row->order_id && function_exists( 'wc_get_order' ) ) {
        $order = wc_get_order( (int) $row->order_id );
        if ( $order ) {
            $args['key'] = $order->get_order_key();
        }
    }

    return add_query_arg( $args, home_url() );
}

// ── Téléchargement sécurisé ───────────────────────────────────────────────────
add_action( 'init', function () {
    if ( ! isset( $_GET['ksgc_download'] ) ) return;

    $generated_id = absint( $_GET['ksgc_download'] );
    $nonce        = sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) );
    $order_key    = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );

    $row = KSGC_Database::get_generated( $generated_id );
    if ( ! $row || $row->pdf_path === '' || ! is_readable( $row->pdf_path ) ) {
        wp_die( esc_html__( 'File not found.', 'kafestudio-pdf-gift-cards' ), 404 );
    }

    $order = ( $row->order_id && function_exists( 'wc_get_order' ) )
        ? wc_get_order( (int) $row->order_id )
        : null;

    // Trois preuves d'accès possibles. Un acheteur invité n'a ni compte ni nonce
    // valable : la clé de commande est sa seule voie, comme pour la page de
    // réception de commande et les téléchargements WooCommerce.
    $allowed = current_user_can( 'manage_woocommerce' );

    if ( ! $allowed && $order && $order_key ) {
        $allowed = hash_equals( $order->get_order_key(), $order_key );
    }

    if ( ! $allowed && is_user_logged_in() && $order ) {
        $allowed = $order->get_customer_id() === get_current_user_id()
            && wp_verify_nonce( $nonce, 'ksgc_download_' . $generated_id );
    }

    if ( ! $allowed ) {
        wp_die( esc_html__( 'Invalid or expired link.', 'kafestudio-pdf-gift-cards' ), 403 );
    }

    $filename = basename( $row->pdf_path );

    // Aucune sortie ne doit précéder le flux binaire, sinon le PDF est corrompu.
    while ( ob_get_level() > 0 ) {
        ob_end_clean();
    }

    header( 'Content-Type: application/pdf' );
    header( 'Content-Disposition: inline; filename="' . $filename . '"' );
    header( 'Content-Length: ' . filesize( $row->pdf_path ) );
    header( 'Cache-Control: private, no-cache' );

    // Lecture directe : WP_Filesystem() passe par FTP sur certains hébergements et
    // ne rendait alors qu'un fichier vide.
    readfile( $row->pdf_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
    exit;
} );
