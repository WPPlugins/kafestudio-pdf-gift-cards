<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Woocommerce {

    public static function init(): void {
        // Champs front-office (page produit et checkout)
        add_action( 'woocommerce_before_add_to_cart_button',        [ __CLASS__, 'render_gift_fields' ] );
        add_filter( 'woocommerce_add_to_cart_validation',           [ __CLASS__, 'validate_gift_fields' ], 10, 6 );
        add_filter( 'woocommerce_add_cart_item_data',               [ __CLASS__, 'add_cart_item_data' ], 10, 2 );
        add_filter( 'woocommerce_get_item_data',                    [ __CLASS__, 'display_cart_item_data' ], 10, 2 );
        add_filter( 'woocommerce_order_again_cart_item_data',       [ __CLASS__, 'order_again_item_data' ], 10, 2 );

        // Le bénéficiaire se saisit sur la fiche produit : les boutons « Ajouter
        // au panier » des listes y mènent au lieu d'ajouter une carte vide.
        add_filter( 'woocommerce_product_supports',         [ __CLASS__, 'disable_ajax_add_to_cart' ], 10, 3 );
        add_filter( 'woocommerce_product_add_to_cart_url',  [ __CLASS__, 'loop_button_url' ], 10, 2 );
        add_filter( 'woocommerce_product_add_to_cart_text', [ __CLASS__, 'loop_button_text' ], 10, 2 );

        add_action( 'woocommerce_checkout_create_order_line_item',  [ __CLASS__, 'save_order_item_meta' ], 10, 4 );
        add_filter( 'woocommerce_order_item_display_meta_key',      [ __CLASS__, 'display_meta_key' ], 10, 2 );
        add_filter( 'woocommerce_order_item_display_meta_value',    [ __CLASS__, 'display_meta_value' ], 10, 2 );

        // Déclenchement de la génération PDF.
        // Priorité 5 : WooCommerce envoie ses emails transactionnels sur ces mêmes
        // hooks en priorité 10. Générer après (20) produisait un email sans pièce
        // jointe, le PDF n'existant pas encore au moment de l'envoi.
        add_action( 'woocommerce_order_status_processing',  [ __CLASS__, 'maybe_generate_pdfs' ], 5 );
        add_action( 'woocommerce_order_status_completed',   [ __CLASS__, 'maybe_generate_pdfs' ], 5 );

        // Attacher le PDF à l'email
        add_filter( 'woocommerce_email_attachments', [ __CLASS__, 'attach_pdfs_to_email' ], 10, 3 );

        // Afficher les PDFs dans "Mon compte > Commandes"
        add_action( 'woocommerce_order_details_after_order_table', [ __CLASS__, 'display_gift_pdfs_on_order' ] );

        // Cron de nettoyage RGPD
        add_action( 'ksgc_cleanup_expired_pdfs', [ __CLASS__, 'cleanup_expired_pdfs' ] );
        if ( ! wp_next_scheduled( 'ksgc_cleanup_expired_pdfs' ) ) {
            wp_schedule_event( time(), 'daily', 'ksgc_cleanup_expired_pdfs' );
        }
    }

    // ── Champs front-office ───────────────────────────────────────────────────

    /**
     * Affiche les champs "bénéficiaire" et "message" sur la page produit
     * uniquement si le produit est associé à un template.
     */
    /**
     * Libellé d'un champ cadeau de la fiche produit : celui saisi dans les
     * réglages, sinon le libellé par défaut, traduit dans la langue du site.
     *
     * Jusqu'à la 1.2.0, l'activation enregistrait les libellés par défaut en
     * français : un site anglais affichait « Prénom du bénéficiaire ». Un
     * libellé égal à ces chaînes d'origine est donc traité comme non modifié.
     *
     * @param string $key beneficiary_label, message_label ou delivery_date_label.
     */
    public static function field_label( string $key ): string {
        $defaults = self::default_labels();
        if ( ! isset( $defaults[ $key ] ) ) {
            return '';
        }

        $settings = get_option( 'ksgc_settings', [] );
        $stored   = trim( (string) ( $settings[ $key ] ?? '' ) );

        if ( $stored === '' || $stored === $defaults[ $key ][0] ) {
            return $defaults[ $key ][1];
        }

        return $stored;
    }

    /**
     * Libellés par défaut : [ chaîne source française, chaîne traduite ].
     *
     * @return array<string, string[]>
     */
    public static function default_labels(): array {
        return [
            'beneficiary_label'   => [ 'Prénom du bénéficiaire', __( 'Prénom du bénéficiaire', 'kafestudio-pdf-gift-cards' ) ],
            'message_label'       => [ 'Message personnalisé', __( 'Message personnalisé', 'kafestudio-pdf-gift-cards' ) ],
            'delivery_date_label' => [ 'Date de remise du cadeau', __( 'Date de remise du cadeau', 'kafestudio-pdf-gift-cards' ) ],
        ];
    }

    /**
     * Valeur à enregistrer pour un libellé saisi dans les réglages : vide s'il
     * est égal au libellé par défaut (dans n'importe quelle langue livrée ou
     * dans celle de l'administrateur), pour qu'il suive la langue du site.
     */
    public static function label_to_store( string $key, string $value ): string {
        $value    = trim( $value );
        $defaults = self::default_labels();
        if ( ! isset( $defaults[ $key ] ) || in_array( $value, $defaults[ $key ], true ) ) {
            return '';
        }

        return $value;
    }

    public static function render_gift_fields(): void {
        global $product;

        if ( ! $product || ! self::is_gift_card( $product ) ) return;

        $settings = get_option( 'ksgc_settings', [] );
        $bene_lbl = self::field_label( 'beneficiary_label' );
        $msg_lbl  = self::field_label( 'message_label' );
        $max_char = absint( $settings['message_max_chars'] ?? 150 );

        // Pas de nonce : l'ajout au panier est public, comme dans WooCommerce, et
        // un nonce périmé dans une page en cache faisait perdre les champs.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        ?>
        <div class="ksgc-gift-fields" style="margin: 16px 0; padding: 16px; background: #fdf6f0; border: 1px solid #f0d5b8; border-radius: 6px;">
            <h4 style="margin: 0 0 12px; color: #7a4a2a;">🎁 <?php esc_html_e( 'Personnaliser la carte cadeau', 'kafestudio-pdf-gift-cards' ); ?></h4>
            <?php
            /**
             * Champs supplémentaires en tête du formulaire de la carte.
             *
             * @since 1.4.0
             *
             * @param WC_Product $product Produit affiché.
             */
            do_action( 'ksgc_gift_fields_start', $product );
            ?>

            <p class="form-row form-row-wide">
                <label for="ksgc_beneficiary">
                    <?php echo esc_html( $bene_lbl ); ?> <abbr class="required" title="requis">*</abbr>
                </label>
                <input type="text"
                       id="ksgc_beneficiary"
                       name="ksgc_beneficiary"
                       class="input-text"
                       placeholder="<?php esc_attr_e( 'Ex : Sophie', 'kafestudio-pdf-gift-cards' ); ?>"
                       value="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_POST['ksgc_beneficiary'] ?? '' ) ) ); ?>"
                       required>
            </p>

            <p class="form-row form-row-wide">
                <label for="ksgc_message">
                    <?php echo esc_html( $msg_lbl ); ?>
                    <span style="font-weight:400; color:#888;"> (<?php esc_html_e( 'optionnel', 'kafestudio-pdf-gift-cards' ); ?>)</span>
                </label>
                <textarea id="ksgc_message"
                          name="ksgc_message"
                          class="input-text"
                          rows="3"
                          maxlength="<?php echo esc_attr( $max_char ); ?>"
                          placeholder="<?php esc_attr_e( 'Votre message personnalisé...', 'kafestudio-pdf-gift-cards' ); ?>"
                ><?php echo esc_textarea( sanitize_textarea_field( wp_unslash( $_POST['ksgc_message'] ?? '' ) ) ); ?></textarea>
                <span class="ksgc-char-counter" data-max="<?php echo esc_attr( $max_char ); ?>">
                    0 / <?php echo esc_html( $max_char ); ?> <?php esc_html_e( 'caractères', 'kafestudio-pdf-gift-cards' ); ?>
                </span>
            </p>

            <?php if ( ! empty( $settings['delivery_date_enabled'] ) ) : ?>
                <?php [ $min, $max ] = self::delivery_date_bounds(); ?>
                <p class="form-row form-row-wide">
                    <label for="ksgc_delivery_date">
                        <?php echo esc_html( self::field_label( 'delivery_date_label' ) ); ?>
                        <span style="font-weight:400; color:#888;"> (<?php esc_html_e( 'optionnel', 'kafestudio-pdf-gift-cards' ); ?>)</span>
                    </label>
                    <input type="date"
                           id="ksgc_delivery_date"
                           name="ksgc_delivery_date"
                           class="input-text"
                           min="<?php echo esc_attr( $min ); ?>"
                           max="<?php echo esc_attr( $max ); ?>"
                           value="<?php echo esc_attr( self::sanitize_delivery_date( wp_unslash( $_POST['ksgc_delivery_date'] ?? '' ) ) ); ?>">
                </p>
            <?php endif; ?>
            <?php
            /**
             * Champs supplémentaires à la fin du formulaire de la carte.
             *
             * @since 1.4.0
             *
             * @param WC_Product $product Produit affiché.
             */
            do_action( 'ksgc_gift_fields_end', $product );
            ?>
        </div>
        <?php
        // phpcs:enable
    }

    // ── Boutons des listes de produits ────────────────────────────────────────

    /** Le produit (ou le parent de la variation) porte-t-il un template ? */
    public static function is_gift_card( WC_Product $product ): bool {
        return (bool) KSGC_Database::get_association( $product->get_parent_id() ?: $product->get_id() );
    }

    public static function disable_ajax_add_to_cart( $supported, $feature, $product ) {
        return $supported && 'ajax_add_to_cart' === $feature && self::is_gift_card( $product ) ? false : $supported;
    }

    public static function loop_button_url( $url, $product ) {
        return $product->is_purchasable() && self::is_gift_card( $product ) ? $product->get_permalink() : $url;
    }

    public static function loop_button_text( $text, $product ) {
        return $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() && self::is_gift_card( $product )
            ? __( 'Personnaliser la carte cadeau', 'kafestudio-pdf-gift-cards' )
            : $text;
    }

    /**
     * Bornes de la date de remise (AAAA-MM-JJ, fuseau du site) : d'aujourd'hui
     * à un an par défaut.
     *
     * @return string[] [ min, max ]
     */
    public static function delivery_date_bounds(): array {
        $today = new DateTimeImmutable( 'today', wp_timezone() );

        /**
         * Nombre de jours maximum entre aujourd'hui et la date de remise.
         *
         * @since 1.1.8
         *
         * @param int $days 365 par défaut.
         */
        $days = max( 0, (int) apply_filters( 'ksgc_delivery_date_max_days', 365 ) );

        return [ $today->format( 'Y-m-d' ), $today->modify( '+' . $days . ' days' )->format( 'Y-m-d' ) ];
    }

    /**
     * Garde une date AAAA-MM-JJ valide, sinon une chaîne vide.
     */
    public static function sanitize_delivery_date( $value ): string {
        $value = sanitize_text_field( (string) $value );
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
            return '';
        }
        return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
    }

    /**
     * Empêche l'ajout au panier si le prénom du bénéficiaire est absent.
     *
     * wc_add_notice() depuis woocommerce_add_cart_item_data affichait bien
     * l'erreur mais n'interrompait pas l'ajout : la commande partait sans
     * destinataire et la carte était générée avec un champ vide.
     *
     * Vaut pour tout ajout demandé par un visiteur, formulaire produit ou non :
     * sans bénéficiaire, WooCommerce affiche le message et renvoie à la fiche.
     * Un nouvel achat depuis une ancienne commande reprend son bénéficiaire
     * (order_again_item_data) et passe tel quel.
     */
    public static function validate_gift_fields( $passed, $product_id, $quantity = 1, $variation_id = 0, $variations = [], $cart_item_data = [] ) {
        // Un ajout par identifiant de variation donne celui de la variation.
        $parent_id = 'product_variation' === get_post_type( (int) $product_id ) ? wp_get_post_parent_id( (int) $product_id ) : 0;
        if ( ! KSGC_Database::get_association( $parent_id ?: (int) $product_id ) ) return $passed;

        if ( ! empty( $cart_item_data['_pcd_beneficiary'] ) ) return $passed;

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- ajout au panier public, voir render_gift_fields().
        $beneficiary = sanitize_text_field( wp_unslash( $_POST['ksgc_beneficiary'] ?? '' ) );

        if ( trim( $beneficiary ) === '' ) {
            $settings = get_option( 'ksgc_settings', [] );
            $label    = self::field_label( 'beneficiary_label' );

            /* translators: %s: name of the recipient field */
            wc_add_notice( sprintf( __( 'Merci de renseigner « %s » pour votre carte cadeau.', 'kafestudio-pdf-gift-cards' ), $label ), 'error' );
            return false;
        }

        $settings = get_option( 'ksgc_settings', [] );
        $raw_date = sanitize_text_field( wp_unslash( $_POST['ksgc_delivery_date'] ?? '' ) );
        if ( ! empty( $settings['delivery_date_enabled'] ) && $raw_date !== '' ) {
            $date             = self::sanitize_delivery_date( $raw_date );
            [ $min, $max ]    = self::delivery_date_bounds();
            if ( $date === '' || $date < $min || $date > $max ) {
                $label = self::field_label( 'delivery_date_label' );
                /* translators: %s: name of the delivery date field */
                wc_add_notice( sprintf( __( 'La « %s » choisie n’est pas valide.', 'kafestudio-pdf-gift-cards' ), $label ), 'error' );
                return false;
            }
        }
        // phpcs:enable

        return $passed;
    }

    /**
     * « Commander à nouveau » : reprend le bénéficiaire et le message, pas la
     * date de remise, qui est passée.
     */
    public static function order_again_item_data( $cart_item_data, $item ): array {
        $cart_item_data = (array) $cart_item_data;
        foreach ( [ '_pcd_beneficiary', '_pcd_message' ] as $key ) {
            $value = (string) $item->get_meta( $key );
            if ( $value !== '' ) $cart_item_data[ $key ] = $value;
        }
        return $cart_item_data;
    }

    /**
     * Ajoute les données du cadeau dans le panier.
     */
    public static function add_cart_item_data( array $cart_item_data, int $product_id ): array {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- ajout au panier public, voir render_gift_fields().
        if ( ! isset( $_POST['ksgc_beneficiary'] ) ) return $cart_item_data;

        $template_id = KSGC_Database::get_association( $product_id );
        if ( ! $template_id ) return $cart_item_data;

        $settings = get_option( 'ksgc_settings', [] );
        $max_char = absint( $settings['message_max_chars'] ?? 150 );

        $beneficiary = sanitize_text_field( wp_unslash( $_POST['ksgc_beneficiary'] ) );
        $message     = sanitize_textarea_field( wp_unslash( $_POST['ksgc_message'] ?? '' ) );
        $message     = mb_substr( $message, 0, $max_char );

        // La validation bloquante est faite dans validate_gift_fields() :
        // ce filtre-ci ne peut pas empêcher l'ajout au panier.

        $cart_item_data['_pcd_beneficiary'] = $beneficiary;
        $cart_item_data['_pcd_message']     = $message;

        if ( ! empty( $settings['delivery_date_enabled'] ) ) {
            $date = self::sanitize_delivery_date( wp_unslash( $_POST['ksgc_delivery_date'] ?? '' ) );
            if ( $date !== '' ) {
                $cart_item_data['_pcd_delivery_date'] = $date;
            }
        }
        // phpcs:enable

        return $cart_item_data;
    }

    /**
     * Affiche les données du cadeau dans le panier/récap.
     */
    public static function display_cart_item_data( array $item_data, array $cart_item ): array {
        if ( ! empty( $cart_item['_pcd_beneficiary'] ) ) {
            $settings = get_option( 'ksgc_settings', [] );
            $item_data[] = [
                'key'   => self::field_label( 'beneficiary_label' ),
                'value' => esc_html( $cart_item['_pcd_beneficiary'] ),
            ];
        }
        if ( ! empty( $cart_item['_pcd_message'] ) ) {
            $item_data[] = [
                'key'   => __( 'Message', 'kafestudio-pdf-gift-cards' ),
                'value' => esc_html( $cart_item['_pcd_message'] ),
            ];
        }
        if ( ! empty( $cart_item['_pcd_delivery_date'] ) ) {
            $settings = $settings ?? get_option( 'ksgc_settings', [] );
            $date     = DateTimeImmutable::createFromFormat( '!Y-m-d', $cart_item['_pcd_delivery_date'], wp_timezone() );
            if ( $date ) {
                $item_data[] = [
                    'key'   => self::field_label( 'delivery_date_label' ),
                    'value' => esc_html( wp_date( get_option( 'date_format' ), $date->getTimestamp() ) ),
                ];
            }
        }
        return $item_data;
    }

    /**
     * Sauvegarde les métadonnées dans la ligne de commande.
     */
    public static function save_order_item_meta(
        WC_Order_Item_Product $item,
        string $cart_item_key,
        array $values,
        WC_Order $order
    ): void {
        if ( ! empty( $values['_pcd_beneficiary'] ) ) {
            $item->add_meta_data( '_pcd_beneficiary', $values['_pcd_beneficiary'], true );
        }
        if ( ! empty( $values['_pcd_message'] ) ) {
            $item->add_meta_data( '_pcd_message', $values['_pcd_message'], true );
        }
        if ( ! empty( $values['_pcd_delivery_date'] ) ) {
            $item->add_meta_data( '_pcd_delivery_date', $values['_pcd_delivery_date'], true );
        }
    }

    /**
     * Libellés lisibles des données du cadeau sur la commande (au lieu de
     * « pcd_delivery_date »).
     */
    public static function display_meta_key( $display_key, $meta ) {
        $key = is_object( $meta ) ? ( $meta->key ?? '' ) : '';
        if ( ! in_array( $key, [ '_pcd_beneficiary', '_pcd_message', '_pcd_delivery_date' ], true ) ) {
            return $display_key;
        }

        switch ( $key ) {
            case '_pcd_beneficiary':
                return self::field_label( 'beneficiary_label' );
            case '_pcd_message':
                return __( 'Message', 'kafestudio-pdf-gift-cards' );
            default:
                return self::field_label( 'delivery_date_label' );
        }
    }

    /**
     * Date de remise au format du site sur la commande.
     */
    public static function display_meta_value( $display_value, $meta ) {
        if ( ! is_object( $meta ) || ( $meta->key ?? '' ) !== '_pcd_delivery_date' ) {
            return $display_value;
        }

        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $meta->value, wp_timezone() );
        return $date ? esc_html( wp_date( get_option( 'date_format' ), $date->getTimestamp() ) ) : $display_value;
    }

    // ── Génération PDF ────────────────────────────────────────────────────────

    /**
     * Déclenché lors du changement de statut de la commande.
     * Génère une carte par unité payée, pour les lignes avec template associé.
     *
     * L'index unique sur l'unité empêche deux requêtes simultanées d'émettre
     * deux cartes pour la même unité (voir KSGC_Generator::generate()).
     */
    public static function maybe_generate_pdfs( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order || ! KSGC_Cards::order_is_paid( $order ) ) return;

        foreach ( $order->get_items() as $item_id => $item ) {
            $product    = $item->get_product();
            if ( ! $product ) continue;

            $product_id  = $product->get_parent_id() ?: $product->get_id();
            $template_id = KSGC_Database::get_association( $product_id );
            if ( ! $template_id ) continue;

            $template = KSGC_Database::get_template( $template_id );
            if ( ! $template ) continue;

            // Vérifier que le statut de déclenchement correspond
            $trigger = $template->trigger_status ?: 'processing';
            if ( ! KSGC_Cards::trigger_reached( $order->get_status(), $trigger ) ) continue;

            $missing = KSGC_Cards::missing_units(
                KSGC_Database::get_generated_for_order_item( (int) $item_id ),
                KSGC_Cards::due_for_item( $order, $item )
            );

            foreach ( $missing as $unit ) {
                $result = KSGC_Generator::generate( $order_id, (int) $item_id, $unit );
                if ( ! is_wp_error( $result ) ) continue;

                $order->add_order_note(
                    '⚠️ PDF Cadeau — Erreur : ' . $result->get_error_message()
                );
                // Notifier l'admin
                wp_mail(
                    get_option( 'admin_email' ),
                    '[' . get_bloginfo( 'name' ) . '] Erreur génération PDF cadeau — commande #' . $order_id,
                    $result->get_error_message()
                );
                break; // Même cause pour les unités suivantes de la ligne.
            }
        }
    }

    // ── Email ─────────────────────────────────────────────────────────────────

    /**
     * Attache les PDFs générés à l'email de confirmation WooCommerce.
     */
    public static function attach_pdfs_to_email( array $attachments, string $email_id, $order ): array {
        if ( ! $order instanceof WC_Order ) return $attachments;

        // Uniquement pour l'email de nouvelle commande client ou commande terminée
        $allowed_emails = [ 'customer_processing_order', 'customer_completed_order' ];
        if ( ! in_array( $email_id, $allowed_emails, true ) ) return $attachments;

        $generated_pdfs = KSGC_Database::get_generated_for_order( $order->get_id() );

        foreach ( $generated_pdfs as $pdf ) {
            if ( $pdf->status !== 'cancelled' && $pdf->pdf_path !== '' && file_exists( $pdf->pdf_path ) ) {
                $attachments[] = $pdf->pdf_path;
            }
        }

        return $attachments;
    }

    // ── Mon compte ────────────────────────────────────────────────────────────

    /**
     * Affiche les liens de téléchargement des PDFs sur la page de commande.
     */
    public static function display_gift_pdfs_on_order( WC_Order $order ): void {
        $generated_pdfs = array_filter(
            KSGC_Database::get_generated_for_order( $order->get_id() ),
            static fn( $pdf ) => $pdf->status !== 'cancelled'
        );
        if ( empty( $generated_pdfs ) ) return;
        ?>
        <section class="ksgc-gift-section" style="margin-top: 24px;">
            <h2 style="font-size: 16px; margin-bottom: 12px;">🎁 <?php esc_html_e( 'Vos cartes cadeaux', 'kafestudio-pdf-gift-cards' ); ?></h2>
            <table class="woocommerce-table shop_table" style="width:100%;">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Carte cadeau', 'kafestudio-pdf-gift-cards' ); ?></th>
                        <th><?php esc_html_e( 'Code voucher', 'kafestudio-pdf-gift-cards' ); ?></th>
                        <th><?php esc_html_e( 'Générée le', 'kafestudio-pdf-gift-cards' ); ?></th>
                        <th><?php esc_html_e( 'Télécharger', 'kafestudio-pdf-gift-cards' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $generated_pdfs as $pdf ) : ?>
                    <tr>
                        <td><?php echo esc_html( $pdf->template_name ?: 'Carte cadeau' ); ?></td>
                        <td><code><?php echo esc_html( $pdf->voucher_code ); ?></code></td>
                        <td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', strtotime( $pdf->generated_at ) ) ); ?></td>
                        <td>
                            <?php if ( $pdf->pdf_path !== '' ) : ?>
                                <a href="<?php echo esc_url( ksgc_download_url( (int) $pdf->id ) ); ?>"
                                   target="_blank"
                                   class="button">
                                    📄 <?php esc_html_e( 'Télécharger le PDF', 'kafestudio-pdf-gift-cards' ); ?>
                                </a>
                            <?php else : ?>
                                <?php esc_html_e( 'PDF supprimé après la durée de conservation (RGPD)', 'kafestudio-pdf-gift-cards' ); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    // ── RGPD Nettoyage ────────────────────────────────────────────────────────

    public static function cleanup_expired_pdfs(): void {
        $settings = get_option( 'ksgc_settings', [] );
        $days     = absint( $settings['delete_after_days'] ?? 365 );
        if ( $days > 0 ) {
            KSGC_Database::delete_expired( $days );
        }
    }
}
