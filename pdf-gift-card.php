<?php
/**
 * Plugin Name:       PDF Gift Cards for WooCommerce
 * Description:       Automatically generate personalized PDF gift cards for WooCommerce orders with a Drag & Drop template editor.
 * Version:           1.1.8
 * Author:            KafeStudio
 * Author URI:        https://kafestudio.fr
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       kafestudio-pdf-gift-cards
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * WC requires at least: 8.0
 * Tested up to:      7.1
 * WC tested up to:   11.2
 */

defined( 'ABSPATH' ) || exit;

// ── Constantes ────────────────────────────────────────────────────────────────
define( 'KSGC_VERSION',         '1.1.8' );
define( 'KSGC_PLUGIN_FILE',     __FILE__ );
define( 'KSGC_PLUGIN_DIR',      plugin_dir_path( __FILE__ ) );
define( 'KSGC_PLUGIN_URL',      plugin_dir_url( __FILE__ ) );
define( 'KSGC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// ── Freemius ───────────────────────────────────────────────────────────────────
if ( ! function_exists( 'ksgc_fs' ) ) {
    function ksgc_fs(): ?\Freemius {
        global $ksgc_fs;
        if ( ! isset( $ksgc_fs ) ) {
            $freemius_start = KSGC_PLUGIN_DIR . 'freemius/start.php';
            if ( ! file_exists( $freemius_start ) ) {
                return null; // Version Lite sans Freemius
            }
            require_once $freemius_start;
            $ksgc_fs = fs_dynamic_init( [
                'id'                  => '29638',
                'slug'                => 'pdf-gift-card',
                'type'                => 'plugin',
                'public_key'          => 'pk_530072fb954f18ca0d4e791784874',
                'is_premium'          => false,
                'is_org_compliant'    => true,
                'premium_suffix'      => 'Pro',
                'has_addons'          => false,
                'has_paid_plans'      => true,
                'trial'               => [
                    'days'               => 14,
                    'is_require_payment' => false,
                ],
                'menu'                => [
                    'slug'    => 'ksgc-templates',
                    'contact' => false,
                    'support' => true,
                ],
            ] );
        }
        return $ksgc_fs ?? null;
    }

    if ( file_exists( KSGC_PLUGIN_DIR . 'freemius/start.php' ) ) {
        ksgc_fs();
        do_action( 'ksgc_fs_loaded' );

        // ── Désinstallation via Freemius ──────────────────────────────────────
        // Les tables et données ne sont JAMAIS supprimées pour protéger les données client.
        // Seules les options de configuration sont nettoyées.
        ksgc_fs()->add_action( 'after_uninstall', function () {
            delete_option( 'ksgc_db_version' );
            delete_option( 'ksgc_settings' );
        } );
    }
}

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
    if ( function_exists( 'ksgc_fs' ) && ksgc_fs() !== null ) {
        ksgc_fs()->_deactivate_plugin_hook();
    }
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

    // ── Chargement des traductions ────────────────────────────────────────────
    // Les deux éditions sont traduites dans les 5 langues et suivent la locale de
    // WordPress : depuis WP 4.6 les .mo du Domain Path sont chargés tout seuls, il
    // n'y a donc rien à faire pour ce cas. Ce que Pro ajoute, c'est de pouvoir
    // épingler le plugin sur une langue DIFFÉRENTE de celle du site.
    $forced = '';
    if ( class_exists( 'KSGC_License' ) && KSGC_License::can_change_language() ) {
        $settings = get_option( 'ksgc_settings', [] );
        $forced   = $settings['plugin_language'] ?? '';
    }

    if ( $forced ) {
        // Unload d'abord : WP 6.5+ enregistre le textdomain en JIT avant plugins_loaded,
        // ce qui empêche load_textdomain() de charger un fichier différent.
        unload_textdomain( 'kafestudio-pdf-gift-cards' );
        load_textdomain(
            'kafestudio-pdf-gift-cards',
            KSGC_PLUGIN_DIR . 'languages/kafestudio-pdf-gift-cards-' . $forced . '.mo'
        );
    }

    KSGC_Woocommerce::init();

    if ( is_admin() ) {
        KSGC_Admin::init();
    } else {
        KSGC_Public::init();
    }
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
    $nonce        = sanitize_text_field( $_GET['nonce'] ?? '' );
    $order_key    = sanitize_text_field( $_GET['key'] ?? '' );

    $row = KSGC_Database::get_generated( $generated_id );
    if ( ! $row || ! file_exists( $row->pdf_path ) ) {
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

    // Ce handler tourne sur « init », donc aussi côté boutique où les fonctions
    // de wp-admin ne sont pas chargées : sans ce require, WP_Filesystem() est
    // indéfinie et la réponse se termine en erreur fatale après l'envoi des
    // en-têtes PDF — le navigateur reçoit un fichier illisible.
    if ( ! function_exists( 'WP_Filesystem' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    global $wp_filesystem;
    WP_Filesystem();
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF stream
    echo $wp_filesystem->get_contents( $row->pdf_path );
    exit;
} );
