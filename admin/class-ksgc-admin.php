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

        // MÃ©tabox sur la fiche commande
        add_action( 'add_meta_boxes', [ __CLASS__, 'register_order_metabox' ] );

        // Upsell banner (Lite uniquement)
        if ( ! KSGC_License::is_pro() ) {
            add_action( 'admin_notices', [ __CLASS__, 'render_upsell_banner' ] );
        }
    }

    // â”€â”€ Menus â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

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
            __( 'Ã‰diteur', 'kafestudio-pdf-gift-cards' ),
            __( 'Ã‰diteur', 'kafestudio-pdf-gift-cards' ),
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
            __( 'RÃ©glages', 'kafestudio-pdf-gift-cards' ),
            __( 'RÃ©glages', 'kafestudio-pdf-gift-cards' ),
            'manage_woocommerce',
            'ksgc-settings',
            [ __CLASS__, 'page_settings' ]
        );
    }

    // â”€â”€ Assets â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public static function enqueue_assets( string $hook ): void {
        $ksgc_pages = [ 'toplevel_page_ksgc-templates', 'pdf-cadeaux_page_ksgc-editor', 'pdf-cadeaux_page_ksgc-associations', 'pdf-cadeaux_page_ksgc-settings' ];

        if ( ! in_array( $hook, $ksgc_pages, true ) && strpos( $hook, 'ksgc' ) === false ) return;

        // CSS Admin
        wp_enqueue_style(
            'ksgc-admin',
            KSGC_PLUGIN_URL . 'admin/css/ksgc-admin.css',
            [],
            KSGC_VERSION
        );

        // JS Admin gÃ©nÃ©ral
        wp_enqueue_script(
            'ksgc-admin',
            KSGC_PLUGIN_URL . 'admin/js/ksgc-admin.js',
            [ 'jquery' ],
            KSGC_VERSION,
            true
        );

        // Ã‰diteur D&D â€” uniquement sur la page Ã©diteur
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page slug for script enqueue
        $current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( strpos( $hook, 'ksgc-editor' ) !== false || $current_page === 'ksgc-editor' ) {
            // PDF.js (bundled locally â€” no CDN)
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

            // Fabric.js (bundled locally â€” no CDN)
            wp_enqueue_script(
                'fabricjs',
                KSGC_PLUGIN_URL . 'admin/js/lib/fabric.min.js',
                [],
                '5.3.0',
                true
            );

            // Ã‰diteur
            wp_enqueue_script(
                'ksgc-editor',
                KSGC_PLUGIN_URL . 'admin/js/ksgc-editor.js',
                [ 'jquery', 'pdfjs', 'fabricjs' ],
                KSGC_VERSION,
                true
            );

            // Injecter les donnÃ©es du template dans window.KSGC_EDITOR
            if ( ! empty( $GLOBALS['ksgc_editor_inline_data'] ) ) {
                wp_add_inline_script(
                    'ksgc-editor',
                    'window.KSGC_EDITOR = ' . wp_json_encode( $GLOBALS['ksgc_editor_inline_data'] ) . ';',
                    'before'
                );
            }

            // MÃ©diathÃ¨que WP
            wp_enqueue_media();
        }

        // DonnÃ©es JS
        wp_localize_script( 'ksgc-admin', 'KSGC', [
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'ksgc_nonce' ),
            'plugin_url'  => KSGC_PLUGIN_URL,
            'i18n'        => [
                'saving'          => __( 'Enregistrement...', 'kafestudio-pdf-gift-cards' ),
                'saved'           => __( 'EnregistrÃ© !', 'kafestudio-pdf-gift-cards' ),
                'error'           => __( 'Erreur. Veuillez rÃ©essayer.', 'kafestudio-pdf-gift-cards' ),
                'confirm_delete'  => __( 'Supprimer ce template ? Cette action est irrÃ©versible.', 'kafestudio-pdf-gift-cards' ),
                'drop_hint'       => __( 'DÃ©posez le champ ici', 'kafestudio-pdf-gift-cards' ),
                'select_field'    => __( 'SÃ©lectionnez un champ', 'kafestudio-pdf-gift-cards' ),
                'select_template' => __( 'SÃ©lectionnez un template.', 'kafestudio-pdf-gift-cards' ),
                'badge_active'    => __( 'âœ“ Actif', 'kafestudio-pdf-gift-cards' ),
                'badge_standard'  => __( 'â€” Standard', 'kafestudio-pdf-gift-cards' ),
                'generating'      => __( 'â³ GÃ©nÃ©ration...', 'kafestudio-pdf-gift-cards' ),
                'regen_btn'           => __( 'ðŸ”„ RÃ©gÃ©nÃ©rer & Renvoyer', 'kafestudio-pdf-gift-cards' ),
                'saved_reloading'     => __( 'EnregistrÃ© ! Rechargement...', 'kafestudio-pdf-gift-cards' ),
                // Ã‰diteur
                'field_already_placed'  => __( 'Ce champ est dÃ©jÃ  placÃ© sur cette page.', 'kafestudio-pdf-gift-cards' ),
                'no_pdf_loaded'         => __( "Aucun PDF chargÃ©. Uploadez d'abord un PDF template.", 'kafestudio-pdf-gift-cards' ),
                'save_before_preview'   => __( "Enregistrez d'abord le template avant de lancer un aperÃ§u.", 'kafestudio-pdf-gift-cards' ),
                'no_fields_to_clear'    => __( "Cette page n'a aucun champ Ã  effacer.", 'kafestudio-pdf-gift-cards' ),
                /* translators: %d: page number */
                'confirm_clear_page'    => __( 'Supprimer tous les champs de la page %d ?', 'kafestudio-pdf-gift-cards' ),
                'template_name_required'=> __( 'Veuillez saisir un nom pour le template.', 'kafestudio-pdf-gift-cards' ),
                'media_title'           => __( 'SÃ©lectionner le PDF template', 'kafestudio-pdf-gift-cards' ),
                'media_button'          => __( 'Utiliser ce PDF', 'kafestudio-pdf-gift-cards' ),
                'pdf_open_error'        => __( "Erreur lors de l'ouverture du PDF.", 'kafestudio-pdf-gift-cards' ),
                'generation_error'      => __( 'Erreur lors de la gÃ©nÃ©ration.', 'kafestudio-pdf-gift-cards' ),
            ],
            'is_pro'           => KSGC_License::is_pro(),
            'upgrade_url'      => KSGC_License::upgrade_url(),
            'current_language' => get_option( 'ksgc_settings', [] )['plugin_language'] ?? '',
            'fields'           => self::get_available_fields(),
        ] );
    }

    /**
     * Liste des champs injectables disponibles.
     */
    public static function get_available_fields(): array {
        return [
            'text' => [
                [ 'key' => 'product_name',     'label' => __( 'Nom du produit',       'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ“' ],
                [ 'key' => 'client_name',      'label' => __( 'Nom du client',        'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ‘¤' ],
                [ 'key' => 'beneficiary_name', 'label' => __( 'Nom du bÃ©nÃ©ficiaire',  'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸŽ' ],
                [ 'key' => 'custom_message',   'label' => __( 'Message personnalisÃ©', 'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ’¬' ],
                [ 'key' => 'purchase_date',    'label' => __( "Date d'achat",         'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ“…' ],
                [ 'key' => 'expiry_date',      'label' => __( "Date d'expiration",    'kafestudio-pdf-gift-cards' ), 'icon' => 'â³' ],
                [ 'key' => 'order_number',     'label' => __( 'NÂ° de commande',       'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ”¢' ],
                [ 'key' => 'voucher_code',     'label' => __( 'Code voucher',         'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ”‘' ],
                [ 'key' => 'price',            'label' => __( 'Prix',                 'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ’°' ],
            ],
            'image' => [
                [ 'key' => 'product_image',    'label' => __( 'Image du produit',     'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ–¼' ],
                [ 'key' => 'site_logo',        'label' => __( 'Logo du site',         'kafestudio-pdf-gift-cards' ), 'icon' => 'ðŸ·' ],
                [ 'key' => 'qr_code',          'label' => __( 'QR Code',              'kafestudio-pdf-gift-cards' ), 'icon' => 'â—¼' ],
            ],
        ];
    }

    // â”€â”€ Pages â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    // â”€â”€ Upsell banner (Lite only) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public static function render_upsell_banner(): void {
        // Afficher uniquement sur les pages du plugin
        $screen = get_current_screen();
        if ( ! $screen || strpos( $screen->id, 'ksgc' ) === false ) {
            return;
        }

        $upgrade_url = KSGC_License::upgrade_url();
        ?>
        <div class="ksgc-upsell-banner">
            <div class="ksgc-upsell-inner">
                <span class="ksgc-upsell-icon" aria-hidden="true">â­</span>
                <div class="ksgc-upsell-text">
                    <strong><?php esc_html_e( 'Unlock Pro features', 'kafestudio-pdf-gift-cards' ); ?></strong>
                    <span><?php esc_html_e( 'Image fields, dedicated email, multi-page PDF, validity period, language selector & more.', 'kafestudio-pdf-gift-cards' ); ?></span>
                </div>
                <a href="<?php echo esc_url( $upgrade_url ); ?>" class="ksgc-upsell-btn" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Get Pro â€” 14-day free trial â†’', 'kafestudio-pdf-gift-cards' ); ?>
                </a>
            </div>
        </div>
        <?php
    }

    // â”€â”€ Pages â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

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

    // â”€â”€ MÃ©tabox commande â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    public static function register_order_metabox(): void {
        $screens = [ 'shop_order', wc_get_page_screen_id( 'shop-order' ) ];
        foreach ( $screens as $screen ) {
            add_meta_box(
                'ksgc_order_metabox',
                'ðŸŽ ' . __( 'Cartes cadeaux PDF', 'kafestudio-pdf-gift-cards' ),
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
            echo '<p style="color:#888;">' . esc_html__( 'Aucune carte cadeau gÃ©nÃ©rÃ©e.', 'kafestudio-pdf-gift-cards' ) . '</p>';
        } else {
            foreach ( $generated_pdfs as $pdf ) {
                echo '<div style="margin-bottom:10px;padding:8px;background:#f6f7f7;border-radius:3px;">';
                echo '<strong>' . esc_html( $pdf->template_name ?: 'Carte cadeau' ) . '</strong><br>';
                echo '<small>Voucher : <code>' . esc_html( $pdf->voucher_code ) . '</code></small><br>';
                echo '<small>' . esc_html( date_i18n( 'd/m/Y H:i', strtotime( $pdf->generated_at ) ) ) . '</small><br>';
                echo '<a href="' . esc_url( ksgc_download_url( (int) $pdf->id ) ) . '" target="_blank" class="button button-small" style="margin-top:6px;">ðŸ“„ PDF</a>';
                echo '</div>';
            }
        }

        echo '<hr style="margin:12px 0;">';
        echo '<button type="button"
                class="button ksgc-regen-btn"
                data-order-id="' . esc_attr( $order_id ) . '"
                style="width:100%;">
                ðŸ”„ ' . esc_html__( 'RÃ©gÃ©nÃ©rer &amp; Renvoyer', 'kafestudio-pdf-gift-cards' ) . '
              </button>';
        echo '<span class="ksgc-regen-status" style="display:block;margin-top:6px;font-size:12px;"></span>';
    }

    // â”€â”€ AJAX Handlers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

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
        $name           = sanitize_text_field( $_POST['name'] ?? '' );
        $pdf_file_id    = absint( $_POST['pdf_file_id'] ?? 0 );
        $expiry_months  = absint( $_POST['expiry_months'] ?? 12 );
        $trigger_status = sanitize_key( $_POST['trigger_status'] ?? 'processing' );
        $field_mappings = wp_unslash( $_POST['field_mappings'] ?? '{}' );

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
            'trigger_status' => $trigger_status,
            'field_mappings' => $field_mappings,
        ];

        if ( $id ) $data['id'] = $id;

        $result = KSGC_Database::save_template( $data );

        if ( $result ) {
            wp_send_json_success( [ 'id' => $result, 'message' => 'Template enregistrÃ©.' ] );
        } else {
            wp_send_json_error( [ 'message' => 'Erreur lors de la sauvegarde.' ] );
        }
    }

    public static function ajax_delete_template(): void {
        self::verify_nonce();

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) wp_send_json_error( [ 'message' => 'ID invalide.' ] );

        $result = KSGC_Database::delete_template( $id );
        $result ? wp_send_json_success() : wp_send_json_error( [ 'message' => 'Suppression Ã©chouÃ©e.' ] );
    }

    public static function ajax_save_associations(): void {
        self::verify_nonce();

        $raw = $_POST['associations'] ?? [];
        if ( ! is_array( $raw ) ) wp_send_json_error( [ 'message' => 'DonnÃ©es invalides.' ] );

        $associations = [];
        foreach ( $raw as $product_id => $template_id ) {
            $associations[ absint( $product_id ) ] = absint( $template_id );
        }

        KSGC_Database::save_associations( $associations );
        wp_send_json_success( [ 'message' => 'Associations enregistrÃ©es.' ] );
    }

    public static function ajax_save_settings(): void {
        self::verify_nonce();

        $settings = [
            'delete_after_days' => absint( $_POST['delete_after_days'] ?? 365 ),
            'separate_email'    => (bool) ( $_POST['separate_email'] ?? false ),
            'beneficiary_label' => sanitize_text_field( $_POST['beneficiary_label'] ?? 'PrÃ©nom du bÃ©nÃ©ficiaire' ),
            'message_label'     => sanitize_text_field( $_POST['message_label'] ?? 'Message personnalisÃ©' ),
            'message_max_chars' => absint( $_POST['message_max_chars'] ?? 150 ),
            'plugin_language'   => ( function( $v ) {
                $allowed = [ '', 'en_US', 'fr_FR', 'de_DE', 'es_ES', 'nl_NL' ];
                return in_array( $v, $allowed, true ) ? $v : 'en_US';
            } )( sanitize_text_field( $_POST['plugin_language'] ?? '' ) ),
        ];

        update_option( 'ksgc_settings', $settings );
        wp_send_json_success( [ 'message' => 'RÃ©glages enregistrÃ©s.' ] );
    }

    public static function ajax_regenerate_pdf(): void {
        self::verify_nonce();

        $order_id = absint( $_POST['order_id'] ?? 0 );
        if ( ! $order_id ) wp_send_json_error( [ 'message' => 'ID de commande invalide.' ] );

        $order = wc_get_order( $order_id );
        if ( ! $order ) wp_send_json_error( [ 'message' => 'Commande introuvable.' ] );

        $generated = [];
        $errors    = [];

        foreach ( $order->get_items() as $item_id => $item ) {
            $product    = $item->get_product();
            if ( ! $product ) continue;

            $product_id  = $product->get_parent_id() ?: $product->get_id();
            $template_id = KSGC_Database::get_association( $product_id );
            if ( ! $template_id ) continue;

            // Supprimer l'ancien PDF
            $existing = KSGC_Database::get_generated_for_order_item( (int) $item_id );
            if ( $existing ) {
                wp_delete_file( $existing->pdf_path );
                KSGC_Database::delete_generated( (int) $existing->id );
            }

            $result = KSGC_Generator::generate( $order_id, (int) $item_id );

            if ( is_wp_error( $result ) ) {
                $errors[] = $result->get_error_message();
            } else {
                $generated[] = $result;
            }
        }

        if ( ! empty( $errors ) ) {
            wp_send_json_error( [ 'message' => implode( ' | ', $errors ) ] );
        }

        // Renvoyer l'email
        if ( ! empty( $generated ) ) {
            $mailer = WC()->mailer();
            $email  = $mailer->emails['WC_Email_Customer_Processing_Order'] ?? null;
            if ( $email ) $email->trigger( $order_id );
        }

        wp_send_json_success( [
            'message' => sprintf( '%d PDF(s) rÃ©gÃ©nÃ©rÃ©(s) et email renvoyÃ©.', count( $generated ) ),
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
     * Retourne la liste des produits publiÃ©s (pour la modal d'aperÃ§u).
     */
    public static function ajax_get_products(): void {
        self::verify_nonce();

        $search = sanitize_text_field( $_POST['search'] ?? '' );

        $args = [
            'status'  => 'publish',
            'limit'   => 60,
            'orderby' => 'title',
            'order'   => 'ASC',
        ];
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
     * GÃ©nÃ¨re un PDF de prÃ©visualisation et retourne son URL.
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

        // On encode en base64 : le JS crÃ©e un Blob URL cÃ´tÃ© navigateur,
        // ce qui Ã©vite tout problÃ¨me d'accÃ¨s HTTP aux fichiers temporaires.
        wp_send_json_success( [ 'pdf_base64' => base64_encode( $result ) ] );
    }
}

