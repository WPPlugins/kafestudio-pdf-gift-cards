<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Admin {

    public static function init(): void {
        add_action( 'admin_menu',             [ __CLASS__, 'register_menus' ] );
        add_action( 'admin_enqueue_scripts',  [ __CLASS__, 'enqueue_assets' ] );

        // AJAX handlers
        add_action( 'wp_ajax_ksgc_save_template',     [ __CLASS__, 'ajax_save_template' ] );
        add_action( 'wp_ajax_ksgc_delete_template',   [ __CLASS__, 'ajax_delete_template' ] );
        add_action( 'wp_ajax_ksgc_save_associations', [ __CLASS__, 'ajax_save_associations' ] );
        add_action( 'wp_ajax_ksgc_save_settings',     [ __CLASS__, 'ajax_save_settings' ] );
        add_action( 'wp_ajax_ksgc_regenerate_pdf',    [ __CLASS__, 'ajax_regenerate_pdf' ] );
        add_action( 'wp_ajax_ksgc_get_pdf_preview',   [ __CLASS__, 'ajax_get_pdf_preview' ] );
        add_action( 'wp_ajax_ksgc_get_products',      [ __CLASS__, 'ajax_get_products' ] );
        add_action( 'wp_ajax_ksgc_generate_preview',  [ __CLASS__, 'ajax_generate_preview' ] );

        // Écran « Cartes cadeaux » : créer le coupon d'une carte qui n'en a pas
        add_action( 'admin_post_ksgc_create_coupon', [ __CLASS__, 'handle_create_coupon' ] );

        // Métabox sur la fiche commande
        add_action( 'add_meta_boxes', [ __CLASS__, 'register_order_metabox' ] );

        // Alerte si les tables n'ont pas pu être créées
        add_action( 'admin_notices', [ __CLASS__, 'render_db_error_notice' ] );

        add_action( 'admin_post_ksgc_review', [ 'KSGC_Review', 'handle' ] );

        // Présentation de la version Pro : une page, une ligne sur l'écran des cartes et un
        // lien sur l'écran des extensions
        add_action( 'ksgc_cards_screen_top', [ __CLASS__, 'render_pro_hint' ] );
        add_action( 'admin_menu', [ __CLASS__, 'register_upgrade_page' ], 20 );
        add_filter( 'plugin_action_links_' . KSGC_PLUGIN_BASENAME, [ __CLASS__, 'add_upgrade_link' ] );
    }

    // ── Menus ─────────────────────────────────────────────────────────────────

    public static function register_menus(): void {
        add_menu_page(
            __( 'PDF Cadeaux', 'kafestudio-pdf-gift-cards' ),
            __( 'PDF Cadeaux', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-templates',
            [ __CLASS__, 'page_templates' ],
            'dashicons-media-document',
            56
        );

        add_submenu_page(
            'ksgc-templates',
            __( 'Templates', 'kafestudio-pdf-gift-cards' ),
            __( 'Templates', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-templates',
            [ __CLASS__, 'page_templates' ]
        );

        add_submenu_page(
            'ksgc-templates',
            __( 'Éditeur', 'kafestudio-pdf-gift-cards' ),
            __( 'Éditeur', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-editor',
            [ __CLASS__, 'page_editor' ]
        );

        add_submenu_page(
            'ksgc-templates',
            __( 'Associations', 'kafestudio-pdf-gift-cards' ),
            __( 'Associations', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-associations',
            [ __CLASS__, 'page_associations' ]
        );

        add_submenu_page(
            'ksgc-templates',
            __( 'Cartes cadeaux', 'kafestudio-pdf-gift-cards' ),
            __( 'Cartes cadeaux', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-cards',
            [ __CLASS__, 'page_cards' ]
        );

        add_submenu_page(
            'ksgc-templates',
            __( 'Réglages', 'kafestudio-pdf-gift-cards' ),
            __( 'Réglages', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-settings',
            [ __CLASS__, 'page_settings' ]
        );
    }

    /** Nombre de templates de la version gratuite. */
    const FREE_TEMPLATE_LIMIT = 1;

    /**
     * Nombre de templates que l'on peut créer, 0 = sans limite (l'édition Pro).
     */
    public static function template_limit(): int {
        return max( 0, (int) apply_filters( 'ksgc_template_limit', self::FREE_TEMPLATE_LIMIT ) );
    }

    /**
     * Peut-on créer un template de plus ? Ne concerne que la création : un site qui en a
     * déjà davantage les garde tous, et ils continuent de produire des cartes.
     */
    public static function can_add_template(): bool {
        $limit = self::template_limit();
        return $limit === 0 || count( KSGC_Database::get_templates() ) < $limit;
    }

    /** Page de présentation de la version Pro. */
    public static function upgrade_url(): string {
        return (string) apply_filters( 'ksgc_upgrade_url', admin_url( 'admin.php?page=ksgc-upgrade' ) );
    }

    public static function register_upgrade_page(): void {
        add_submenu_page(
            'ksgc-templates',
            __( 'Upgrade to Pro', 'kafestudio-pdf-gift-cards' ),
            __( 'Upgrade to Pro', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-upgrade',
            [ __CLASS__, 'page_upgrade' ]
        );
    }

    /** Une ligne, une seule, là où l'on suit l'utilisation des cartes. */
    public static function render_pro_hint(): void {
        printf(
            '<p class="description ksgc-pro-hint">%s <a href="%s">%s</a></p>',
            esc_html__( 'With the Pro version, a card can be spent in several goes and checked in your shop by scanning its QR code.', 'kafestudio-pdf-gift-cards' ),
            esc_url( admin_url( 'admin.php?page=ksgc-upgrade' ) ),
            esc_html__( 'See what it adds', 'kafestudio-pdf-gift-cards' )
        );
    }

    public static function add_upgrade_link( $links ): array {
        $links   = (array) $links;
        $links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ksgc-upgrade' ) ) . '">' . esc_html__( 'Upgrade to Pro', 'kafestudio-pdf-gift-cards' ) . '</a>';
        return $links;
    }

    // ── Assets ────────────────────────────────────────────────────────────────

    /**
     * L'écran affiché est-il la fiche d'une commande WooCommerce ?
     * Couvre le stockage haute performance (HPOS) et le stockage hérité.
     */
    private static function is_order_screen( string $hook ): bool {
        // HPOS : woocommerce_page_wc-orders
        if ( function_exists( 'wc_get_page_screen_id' ) && $hook === wc_get_page_screen_id( 'shop-order' ) ) {
            return true;
        }

        // Stockage hérité : post.php / post-new.php sur un shop_order
        if ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) && function_exists( 'get_current_screen' ) ) {
            $screen = get_current_screen();
            return $screen && $screen->post_type === 'shop_order';
        }

        return false;
    }

    public static function enqueue_assets( string $hook ): void {
        $ksgc_pages = [ 'toplevel_page_ksgc-templates', 'pdf-cadeaux_page_ksgc-editor', 'pdf-cadeaux_page_ksgc-associations', 'pdf-cadeaux_page_ksgc-settings' ];

        $is_ksgc_page = in_array( $hook, $ksgc_pages, true ) || strpos( $hook, 'ksgc' ) !== false;

        // La fiche commande porte la métabox « Cartes cadeaux PDF » : sans ces
        // assets, le bouton « Régénérer & Renvoyer » n'a aucun gestionnaire JS
        // et le clic reste sans effet (aucune requête, aucune erreur console).
        if ( ! $is_ksgc_page && ! self::is_order_screen( $hook ) ) return;

        // CSS Admin
        wp_enqueue_style(
            'ksgc-admin',
            KSGC_PLUGIN_URL . 'admin/css/ksgc-admin.css',
            [],
            KSGC_VERSION
        );

        // JS Admin général
        wp_enqueue_script(
            'ksgc-admin',
            KSGC_PLUGIN_URL . 'admin/js/ksgc-admin.js',
            [ 'jquery' ],
            KSGC_VERSION,
            true
        );

        // Éditeur D&D — uniquement sur la page éditeur
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page slug for script enqueue
        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( strpos( $hook, 'ksgc-editor' ) !== false || $current_page === 'ksgc-editor' ) {
            // PDF.js (bundled locally — no CDN)
            wp_enqueue_script(
                'pdfjs',
                KSGC_PLUGIN_URL . 'admin/js/lib/pdf.min.js',
                [],
                '5.7.284',
                true
            );
            wp_add_inline_script(
                'pdfjs',
                'window.pdfjsLib = window["pdfjs-dist/build/pdf"]; if (window.pdfjsLib) { window.pdfjsLib.GlobalWorkerOptions.workerSrc = ' . wp_json_encode( KSGC_PLUGIN_URL . 'admin/js/lib/pdf.worker.min.js' ) . '; }',
                'after'
            );

            // Fabric.js (bundled locally — no CDN)
            wp_enqueue_script(
                'fabricjs',
                KSGC_PLUGIN_URL . 'admin/js/lib/fabric.min.js',
                [],
                '5.3.0',
                true
            );

            // Éditeur
            wp_enqueue_script(
                'ksgc-editor',
                KSGC_PLUGIN_URL . 'admin/js/ksgc-editor.js',
                [ 'jquery', 'pdfjs', 'fabricjs' ],
                KSGC_VERSION,
                true
            );

            // window.KSGC_EDITOR est injecté directement dans page-editor.php
            // (wp_add_inline_script() appelé depuis la vue, après que les données existent)

            // Médiathèque WP
            wp_enqueue_media();
        }

        // Données JS
        wp_localize_script( 'ksgc-admin', 'KSGC', [
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'ksgc_nonce' ),
            'plugin_url'  => KSGC_PLUGIN_URL,
            'i18n'        => [
                'saving'          => __( 'Enregistrement...', 'kafestudio-pdf-gift-cards' ),
                'saved'           => __( 'Enregistré !', 'kafestudio-pdf-gift-cards' ),
                'error'           => __( 'Erreur. Veuillez réessayer.', 'kafestudio-pdf-gift-cards' ),
                'confirm_delete'  => __( 'Supprimer ce template ? Cette action est irréversible.', 'kafestudio-pdf-gift-cards' ),
                'drop_hint'       => __( 'Déposez le champ ici', 'kafestudio-pdf-gift-cards' ),
                'select_field'    => __( 'Sélectionnez un champ', 'kafestudio-pdf-gift-cards' ),
                'select_template' => __( 'Sélectionnez un template.', 'kafestudio-pdf-gift-cards' ),
                'badge_active'    => __( '✓ Actif', 'kafestudio-pdf-gift-cards' ),
                'badge_standard'  => __( '— Standard', 'kafestudio-pdf-gift-cards' ),
                'generating'      => __( '⏳ Génération...', 'kafestudio-pdf-gift-cards' ),
                'regen_btn'           => __( '🔄 Régénérer & Renvoyer', 'kafestudio-pdf-gift-cards' ),
                'saved_reloading'     => __( 'Enregistré ! Rechargement...', 'kafestudio-pdf-gift-cards' ),
                // Éditeur
                'field_already_placed'  => __( 'Ce champ est déjà placé sur cette page.', 'kafestudio-pdf-gift-cards' ),
                'no_pdf_loaded'         => __( "Aucun PDF chargé. Uploadez d'abord un PDF template.", 'kafestudio-pdf-gift-cards' ),
                'save_before_preview'   => __( "Enregistrez d'abord le template avant de lancer un aperçu.", 'kafestudio-pdf-gift-cards' ),
                'no_fields_to_clear'    => __( "Cette page n'a aucun champ à effacer.", 'kafestudio-pdf-gift-cards' ),
                /* translators: %d: page number */
                'confirm_clear_page'    => __( 'Supprimer tous les champs de la page %d ?', 'kafestudio-pdf-gift-cards' ),
                'template_name_required'=> __( 'Veuillez saisir un nom pour le template.', 'kafestudio-pdf-gift-cards' ),
                'media_title'           => __( 'Sélectionner le PDF template', 'kafestudio-pdf-gift-cards' ),
                'media_button'          => __( 'Utiliser ce PDF', 'kafestudio-pdf-gift-cards' ),
                'pdf_open_error'        => __( "Erreur lors de l'ouverture du PDF.", 'kafestudio-pdf-gift-cards' ),
                'generation_error'      => __( 'Erreur lors de la génération.', 'kafestudio-pdf-gift-cards' ),
            ],
            'current_language' => get_option( 'ksgc_settings', [] )['plugin_language'] ?? '',
            'fields'           => self::get_available_fields(),
        ] );
    }

    /**
     * Liste des champs injectables disponibles.
     */
    public static function get_available_fields(): array {
        $fields = [
            'text' => [
                [ 'key' => 'product_name',     'label' => __( 'Nom du produit',       'kafestudio-pdf-gift-cards' ), 'icon' => '📄' ],
                [ 'key' => 'client_name',      'label' => __( 'Nom du client',        'kafestudio-pdf-gift-cards' ), 'icon' => '👤' ],
                [ 'key' => 'beneficiary_name', 'label' => __( 'Nom du bénéficiaire',  'kafestudio-pdf-gift-cards' ), 'icon' => '🎁' ],
                [ 'key' => 'custom_message',   'label' => __( 'Message personnalisé', 'kafestudio-pdf-gift-cards' ), 'icon' => '💬' ],
                [ 'key' => 'purchase_date',    'label' => __( "Date d'achat",         'kafestudio-pdf-gift-cards' ), 'icon' => '📅' ],
                [ 'key' => 'delivery_date',    'label' => __( 'Date de remise',       'kafestudio-pdf-gift-cards' ), 'icon' => '📆' ],
                [ 'key' => 'expiry_date',      'label' => __( "Date d'expiration",    'kafestudio-pdf-gift-cards' ), 'icon' => '⏳' ],
                [ 'key' => 'order_number',     'label' => __( 'N° de commande',       'kafestudio-pdf-gift-cards' ), 'icon' => '🔢' ],
                [ 'key' => 'voucher_code',     'label' => __( 'Code voucher',         'kafestudio-pdf-gift-cards' ), 'icon' => '🔑' ],
                [ 'key' => 'price',            'label' => __( 'Prix',                 'kafestudio-pdf-gift-cards' ), 'icon' => '💰' ],
            ],
        ];

        /**
         * Champs proposés dans l'éditeur, par type (« text », « image »).
         *
         * @since 1.3.1
         *
         * @param array $fields [ type => [ [ 'key', 'label', 'icon' ], … ] ]
         */
        return (array) apply_filters( 'ksgc_available_fields', $fields );
    }

    // ── Pages ─────────────────────────────────────────────────────────────────

    public static function page_templates(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-templates.php';
    }

    public static function page_editor(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-editor.php';
    }

    public static function page_associations(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-associations.php';
    }

    public static function page_settings(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-settings.php';
    }

    public static function page_upgrade(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-upgrade.php';
    }

    public static function page_cards(): void {
        require_once KSGC_PLUGIN_DIR . 'admin/views/page-cards.php';
    }

    /**
     * Crée le coupon WooCommerce d'une carte depuis l'écran « Cartes cadeaux »
     * (cartes générées avant l'activation de l'option, ou avant la 1.3.0).
     */
    public static function handle_create_coupon(): void {
        check_admin_referer( 'ksgc_create_coupon' );
        $card_id = absint( $_GET['card'] ?? 0 );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Accès refusé.', 'kafestudio-pdf-gift-cards' ) );
        }

        $card   = KSGC_Database::get_generated( $card_id );
        $result = 'failed';
        if ( $card && ! (int) $card->coupon_id && $card->status !== 'cancelled' ) {
            $result = KSGC_Coupons::create_for_card( $card_id ) ? 'created' : 'failed';
        }

        wp_safe_redirect(
            add_query_arg(
                [ 'page' => 'ksgc-cards', 'ksgc_coupon' => $result ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    // ── Métabox commande ──────────────────────────────────────────────────────

    public static function register_order_metabox(): void {
        $screens = [ 'shop_order', wc_get_page_screen_id( 'shop-order' ) ];
        foreach ( $screens as $screen ) {
            add_meta_box(
                'ksgc_order_metabox',
                '🎁 ' . __( 'Cartes cadeaux PDF', 'kafestudio-pdf-gift-cards' ),
                [ __CLASS__, 'render_order_metabox' ],
                $screen,
                'side',
                'default'
            );
        }
    }

    public static function render_order_metabox( $post_or_order ): void {
        $order_id = is_a( $post_or_order, 'WC_Order' )
            ? $post_or_order->get_id()
            : $post_or_order->ID;

        $generated_pdfs = KSGC_Database::get_generated_for_order( (int) $order_id );

        if ( empty( $generated_pdfs ) ) {
            echo '<p style="color:#888;">' . esc_html__( 'Aucune carte cadeau générée.', 'kafestudio-pdf-gift-cards' ) . '</p>';
        } else {
            foreach ( $generated_pdfs as $pdf ) {
                echo '<div style="margin-bottom:10px;padding:8px;background:#f6f7f7;border-radius:3px;">';
                echo '<strong>' . esc_html( $pdf->template_name ?: 'Carte cadeau' ) . '</strong><br>';
                echo '<small>Voucher : <code>' . esc_html( $pdf->voucher_code ) . '</code></small><br>';
                echo '<small>' . esc_html( date_i18n( 'd/m/Y H:i', strtotime( $pdf->generated_at ) ) ) . '</small><br>';
                if ( (int) $pdf->coupon_id ) {
                    $state = KSGC_Coupons::state( $pdf );
                    echo '<small>' . esc_html__( 'Coupon WooCommerce :', 'kafestudio-pdf-gift-cards' ) . ' ' . esc_html( $state['label'] ) . '</small><br>';
                }
                if ( $pdf->pdf_path !== '' ) {
                    echo '<a href="' . esc_url( ksgc_download_url( (int) $pdf->id ) ) . '" target="_blank" class="button button-small" style="margin-top:6px;">📄 PDF</a>';
                }
                echo '</div>';
            }
        }

        echo '<hr style="margin:12px 0;">';
        echo '<button type="button"
                class="button ksgc-regen-btn"
                data-order-id="' . esc_attr( $order_id ) . '"
                style="width:100%;">
                🔄 ' . esc_html__( 'Régénérer &amp; Renvoyer', 'kafestudio-pdf-gift-cards' ) . '
              </button>';
        echo '<span class="ksgc-regen-status" style="display:block;margin-top:6px;font-size:12px;"></span>';
    }

    /**
     * Avertit l'administrateur quand les tables du plugin n'ont pas pu être créées :
     * sans elles, aucun template ne peut être enregistré.
     */
    public static function render_db_error_notice(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $error = get_option( 'ksgc_db_error' );
        if ( empty( $error ) || empty( $error['tables'] ) ) {
            return;
        }

        // L'option peut être obsolète (tables recréées entre-temps) : on revérifie.
        if ( empty( KSGC_Activator::missing_tables() ) ) {
            delete_option( 'ksgc_db_error' );
            return;
        }

        echo '<div class="notice notice-error"><p><strong>PDF Gift Cards</strong> — ';
        echo esc_html__( 'Les tables du plugin n\'ont pas pu être créées. La sauvegarde des templates est impossible tant que ce problème persiste.', 'kafestudio-pdf-gift-cards' );
        echo '</p><p><code>' . esc_html( implode( ', ', (array) $error['tables'] ) ) . '</code>';
        if ( ! empty( $error['error'] ) ) {
            echo '<br><code>' . esc_html( $error['error'] ) . '</code>';
        }
        echo '</p></div>';
    }

    // ── AJAX Handlers ─────────────────────────────────────────────────────────

    private static function verify_nonce(): void {
        if ( ! check_ajax_referer( 'ksgc_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Nonce invalide.' ], 403 );
        }
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Permissions insuffisantes.' ], 403 );
        }
    }

    public static function ajax_save_template(): void {
        self::verify_nonce();

        $id             = absint( $_POST['id'] ?? 0 );
        $name           = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $pdf_file_id    = absint( $_POST['pdf_file_id'] ?? 0 );
        $expiry_months  = absint( $_POST['expiry_months'] ?? 12 );
        $expiry_mode    = sanitize_key( $_POST['expiry_mode'] ?? 'months' );
        $expiry_years   = absint( $_POST['expiry_years'] ?? 3 );
        $trigger_status = sanitize_key( $_POST['trigger_status'] ?? 'processing' );

        // Une valeur inattendue retomberait sur « fin d'année » dans le générateur,
        // qui teste l'égalité stricte : on la ramène explicitement au mode par défaut.
        if ( ! in_array( $expiry_mode, [ 'months', 'end_of_year' ], true ) ) {
            $expiry_mode = 'months';
        }
        $expiry_years = max( 1, min( 5, $expiry_years ) );
        $field_mappings = wp_unslash( $_POST['field_mappings'] ?? '{}' );

        // La vérification est ici : masquer le bouton ne suffit pas, l'éditeur reste
        // joignable par son adresse. Modifier un template existant reste possible,
        // même au-delà de la limite.
        if ( ! $id && ! self::can_add_template() ) {
            wp_send_json_error( [ 'message' => __( 'La version gratuite est limitée à un seul template. Passez en Pro pour en créer davantage.', 'kafestudio-pdf-gift-cards' ) ] );
        }

        // Valider le JSON
        $decoded = json_decode( $field_mappings, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $field_mappings = '{}';
        } else {
            $field_mappings = wp_json_encode( $decoded );
        }

        if ( empty( $name ) ) {
            wp_send_json_error( [ 'message' => 'Le nom du template est requis.' ] );
        }

        $data = [
            'name'           => $name,
            'pdf_file_id'    => $pdf_file_id,
            'expiry_months'  => $expiry_months,
            'expiry_mode'    => $expiry_mode,
            'expiry_years'   => $expiry_years,
            'trigger_status' => $trigger_status,
            'field_mappings' => $field_mappings,
        ];

        if ( $id ) $data['id'] = $id;

        $result = KSGC_Database::save_template( $data );

        if ( $result ) {
            wp_send_json_success( [ 'id' => $result, 'message' => 'Template enregistré.' ] );
        }

        // Échec SQL : remonter la cause réelle plutôt qu'un message générique.
        // last_error est relevé tout de suite — missing_tables() le réinitialiserait.
        global $wpdb;
        $last_error = $wpdb->last_error;
        $message    = __( 'Erreur lors de la sauvegarde.', 'kafestudio-pdf-gift-cards' );

        if ( ! empty( KSGC_Activator::missing_tables() ) ) {
            $message = __( 'Les tables du plugin sont absentes de la base de données. Désactivez puis réactivez le plugin pour les recréer.', 'kafestudio-pdf-gift-cards' );
        } elseif ( $last_error ) {
            /* translators: %s: MySQL error message */
            $message = sprintf( __( 'Erreur lors de la sauvegarde : %s', 'kafestudio-pdf-gift-cards' ), $last_error );
        }

        wp_send_json_error( [ 'message' => $message ] );
    }

    public static function ajax_delete_template(): void {
        self::verify_nonce();

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) wp_send_json_error( [ 'message' => 'ID invalide.' ] );

        $result = KSGC_Database::delete_template( $id );
        $result ? wp_send_json_success() : wp_send_json_error( [ 'message' => 'Suppression échouée.' ] );
    }

    public static function ajax_save_associations(): void {
        self::verify_nonce();

        $raw = $_POST['associations'] ?? [];
        if ( ! is_array( $raw ) ) wp_send_json_error( [ 'message' => 'Données invalides.' ] );

        $associations = [];
        foreach ( $raw as $product_id => $template_id ) {
            $associations[ absint( $product_id ) ] = absint( $template_id );
        }

        KSGC_Database::save_associations( $associations );
        wp_send_json_success( [ 'message' => 'Associations enregistrées.' ] );
    }

    public static function ajax_save_settings(): void {
        self::verify_nonce();

        $settings = [
            'delete_after_days' => absint( $_POST['delete_after_days'] ?? 365 ),
            'beneficiary_label' => KSGC_WooCommerce::label_to_store( 'beneficiary_label', sanitize_text_field( wp_unslash( $_POST['beneficiary_label'] ?? '' ) ) ),
            'message_label'     => KSGC_WooCommerce::label_to_store( 'message_label', sanitize_text_field( wp_unslash( $_POST['message_label'] ?? '' ) ) ),
            'message_max_chars' => absint( $_POST['message_max_chars'] ?? 150 ),
            'delivery_date_enabled' => ! empty( $_POST['delivery_date_enabled'] ),
            'delivery_date_label'   => KSGC_WooCommerce::label_to_store( 'delivery_date_label', sanitize_text_field( wp_unslash( $_POST['delivery_date_label'] ?? '' ) ) ),
            'expiry_from_delivery'  => ! empty( $_POST['expiry_from_delivery'] ),
            'voucher_prefix'        => KSGC_Voucher::sanitize_prefix( sanitize_text_field( wp_unslash( $_POST['voucher_prefix'] ?? '' ) ) ),
            'create_coupons'        => ! empty( $_POST['create_coupons'] ),
        ];

        // Les réglages absents de cet écran sont conservés.
        $stored = get_option( 'ksgc_settings', [] );
        update_option( 'ksgc_settings', array_merge( is_array( $stored ) ? $stored : [], $settings ) );
        wp_send_json_success( [ 'message' => 'Réglages enregistrés.' ] );
    }

    public static function ajax_regenerate_pdf(): void {
        self::verify_nonce();

        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) wp_send_json_error( [ 'message' => 'ID de commande invalide.' ] );

        $order = wc_get_order( $order_id );
        if ( ! $order ) wp_send_json_error( [ 'message' => 'Commande introuvable.' ] );

        if ( ! KSGC_Cards::order_is_paid( $order ) ) {
            wp_send_json_error( [ 'message' => __( 'This order is not paid, or was cancelled or refunded: no card can be issued.', 'kafestudio-pdf-gift-cards' ) ] );
        }

        $generated = [];
        $errors    = [];

        foreach ( $order->get_items() as $item_id => $item ) {
            $product    = $item->get_product();
            if ( ! $product ) continue;

            $product_id  = $product->get_parent_id() ?: $product->get_id();
            $template_id = KSGC_Database::get_association( $product_id );
            if ( ! $template_id ) continue;

            // Chaque carte valable est refaite sur place : son coupon éventuel prend
            // le nouveau code et garde son historique. En cas d'échec, l'ancienne
            // carte reste intacte. Les unités sans carte reçoivent la leur.
            $cards   = KSGC_Database::get_generated_for_order_item( (int) $item_id );
            $results = [];
            foreach ( $cards as $card ) {
                if ( $card->status === 'cancelled' ) continue;
                $results[] = KSGC_Generator::generate( $order_id, (int) $item_id, 1, $card );
            }
            foreach ( KSGC_Cards::missing_units( $cards, KSGC_Cards::due_for_item( $order, $item ) ) as $unit ) {
                $results[] = KSGC_Generator::generate( $order_id, (int) $item_id, $unit );
            }

            foreach ( $results as $result ) {
                if ( is_wp_error( $result ) ) {
                    $errors[] = $result->get_error_message();
                } else {
                    $generated[] = $result;
                }
            }
        }

        if ( ! empty( $errors ) ) {
            wp_send_json_error( [ 'message' => implode( ' | ', array_unique( $errors ) ) ] );
        }

        // Renvoyer l'email correspondant au statut réel de la commande :
        // renvoyer « Commande en cours » sur une commande terminée était incohérent
        // pour le client, et sans effet si cet email est désactivé.
        if ( ! empty( $generated ) ) {
            $mailer = WC()->mailer();
            $key    = $order->has_status( 'completed' )
                ? 'WC_Email_Customer_Completed_Order'
                : 'WC_Email_Customer_Processing_Order';

            $email = $mailer->emails[ $key ] ?? null;
            if ( $email ) $email->trigger( $order_id );
        }

        wp_send_json_success( [
            'message' => sprintf( '%d PDF(s) régénéré(s) et email renvoyé.', count( $generated ) ),
        ] );
    }

    public static function ajax_get_pdf_preview(): void {
        self::verify_nonce();
        $attachment_id = absint( $_POST['attachment_id'] ?? 0 );
        if ( ! $attachment_id ) wp_send_json_error();
        $url = wp_get_attachment_url( $attachment_id );
        if ( ! $url ) wp_send_json_error();
        wp_send_json_success( [ 'url' => $url ] );
    }

    /**
     * Arguments de wc_get_products() pour les produits qu'on peut associer à un template.
     *
     * Tous les types de produits (simples, variables, réservations…) et tous les statuts
     * d'un produit pas encore supprimé : un produit peut être préparé en brouillon ou en
     * privé avant sa mise en ligne. Les variations ne sont pas listées : l'association se
     * fait sur le produit parent.
     *
     * Par pages de 200, pour rester léger sur un gros catalogue.
     *
     * Filtres :
     * - `ksgc_association_product_statuses` : statuts listés ;
     * - `ksgc_association_product_types` : types listés (tableau vide = tous les types).
     */
    public static function association_product_query(): array {
        $statuses = (array) apply_filters(
            'ksgc_association_product_statuses',
            [ 'publish', 'future', 'draft', 'pending', 'private' ]
        );
        $types = (array) apply_filters( 'ksgc_association_product_types', [] );

        $args = [
            'limit'   => 200,
            'status'  => $statuses,
            'orderby' => 'title',
            'order'   => 'ASC',
        ];
        if ( $types ) {
            $args['type'] = $types;
        }
        return $args;
    }

    /**
     * Retourne la liste des produits associables (pour la modal d'aperçu).
     */
    public static function ajax_get_products(): void {
        self::verify_nonce();

        $search = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );

        $args = self::association_product_query();
        $args['limit'] = 60;
        if ( $search ) $args['s'] = $search;

        $products = wc_get_products( $args );
        $result   = [];

        foreach ( $products as $product ) {
            $thumb_id  = $product->get_image_id();
            $thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, [ 80, 80 ] ) : '';
            $result[]  = [
                'id'    => $product->get_id(),
                'name'  => $product->get_name(),
                'price' => wp_strip_all_tags( wc_price( $product->get_price() ) ),
                'thumb' => $thumb_url ?: '',
            ];
        }

        wp_send_json_success( $result );
    }

    /**
     * Génère un PDF de prévisualisation et retourne son URL.
     */
    public static function ajax_generate_preview(): void {
        self::verify_nonce();

        $template_id    = absint( $_POST['template_id']    ?? 0 );
        $product_id     = absint( $_POST['product_id']     ?? 0 );
        $field_mappings = wp_unslash( $_POST['field_mappings'] ?? '' );

        if ( ! $template_id || ! $product_id ) {
            wp_send_json_error( [ 'message' => 'template_id et product_id sont requis.' ] );
        }

        $override = null;
        if ( $field_mappings ) {
            $decoded = json_decode( $field_mappings, true );
            if ( json_last_error() === JSON_ERROR_NONE ) $override = $decoded;
        }

        $result = KSGC_Generator::preview( $template_id, $product_id, $override );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        // On encode en base64 : le JS crée un Blob URL côté navigateur,
        // ce qui évite tout problème d'accès HTTP aux fichiers temporaires.
        wp_send_json_success( [ 'pdf_base64' => base64_encode( $result ) ] );
    }
}

