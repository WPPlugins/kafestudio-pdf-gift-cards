<?php
defined( 'ABSPATH' ) || exit;

/**
 * Moteur de génération PDF.
 * Utilise FPDI (pour importer le template PDF existant) + tFPDF (pour écrire par-dessus),
 * via KSGC_Pdf.
 */
class KSGC_Generator {

    /**
     * Point d'entrée principal.
     *
     * @param int         $order_id      ID de la commande WooCommerce
     * @param int         $order_item_id ID de la ligne de commande
     * @param int         $unit          Unité de la ligne (1 pour la première carte)
     * @param object|null $replace       Carte à régénérer : elle garde sa ligne en base
     *                                   (donc son lien) et son coupon prend le nouveau code.
     *                                   Rien n'est modifié tant que le nouveau PDF n'existe pas.
     * @return int|WP_Error              ID du PDF généré ou WP_Error
     */
    public static function generate( int $order_id, int $order_item_id, int $unit = 1, ?object $replace = null ): int|WP_Error {

        // ── 1. Charger les dépendances (lazy — une seule fois) ────────────────
        $loaded = self::load_engine();
        if ( is_wp_error( $loaded ) ) {
            return $loaded;
        }

        // ── 2. Récupérer la commande et la ligne ──────────────────────────────
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new WP_Error( 'order_not_found', "Commande #$order_id introuvable." );
        }

        $item = null;
        foreach ( $order->get_items() as $item_id => $order_item ) {
            if ( (int) $item_id === $order_item_id ) {
                $item = $order_item;
                break;
            }
        }

        if ( ! $item ) {
            return new WP_Error( 'item_not_found', "Ligne de commande #$order_item_id introuvable." );
        }

        $product    = $item->get_product();
        $product_id = $product ? ( $product->get_parent_id() ?: $product->get_id() ) : 0;

        // ── 3. Récupérer le template associé ─────────────────────────────────
        $template_id = KSGC_Database::get_association( $product_id );
        if ( ! $template_id ) {
            return new WP_Error( 'no_template', "Aucun template associé au produit #$product_id." );
        }

        $template = KSGC_Database::get_template( $template_id );
        if ( ! $template ) {
            return new WP_Error( 'template_not_found', "Template #$template_id introuvable." );
        }

        // ── 4. Chemin du PDF source ───────────────────────────────────────────
        $pdf_path = get_attached_file( (int) $template->pdf_file_id );
        if ( ! $pdf_path || ! file_exists( $pdf_path ) ) {
            return new WP_Error( 'pdf_missing', "Le fichier PDF du template est introuvable." );
        }

        // ── 5. Résoudre les valeurs des champs ────────────────────────────────
        $voucher_code = KSGC_Voucher::generate();
        $expiry       = self::card_expiry( $order, $item, $template );
        $values       = self::resolve_field_values( $order, $item, $template, $voucher_code, $expiry );

        // ── 6. Générer le PDF ─────────────────────────────────────────────────
        $mappings = json_decode( $template->field_mappings, true ) ?: [];
        $output   = self::build_pdf( $pdf_path, $mappings, $values );

        if ( is_wp_error( $output ) ) {
            return $output;
        }

        // ── 7. Sauvegarder le fichier ─────────────────────────────────────────
        $upload_dir = ksgc_upload_dir() . DIRECTORY_SEPARATOR . $order_id;
        wp_mkdir_p( $upload_dir );

        $token    = bin2hex( random_bytes( 12 ) ); // 24-char random token — not guessable
        $filename = sanitize_file_name( "gift-card-{$token}.pdf" );
        $pdf_file = $upload_dir . DIRECTORY_SEPARATOR . $filename;

        if ( file_put_contents( $pdf_file, $output ) === false ) {
            return new WP_Error( 'write_failed', "Impossible d'écrire le fichier PDF." );
        }

        // ── 8. Enregistrer en BDD ─────────────────────────────────────────────
        $data = [
            'template_id'   => $template_id,
            'voucher_code'  => $voucher_code,
            'pdf_path'      => $pdf_file,
            'amount'        => self::item_amount( $item ),
            'currency'      => $order->get_currency(),
            'expires_at'    => $expiry ? wp_date( 'Y-m-d', $expiry->getTimestamp() ) : null,
        ];

        if ( $replace ) {
            $generated_id = (int) $replace->id;
            if ( ! KSGC_Database::update_generated( $generated_id, $data + [ 'generated_at' => current_time( 'mysql' ) ] ) ) {
                wp_delete_file( $pdf_file );
                return new WP_Error( 'db_failed', "Erreur lors de l'enregistrement en base de données." );
            }
            if ( $replace->pdf_path !== '' ) {
                wp_delete_file( $replace->pdf_path );
            }
        } else {
            $unit_key     = KSGC_Cards::unit_key( $order_item_id, $unit );
            $generated_id = KSGC_Database::save_generated( $data + [
                'order_id'      => $order_id,
                'order_item_id' => $order_item_id,
                'status'        => 'generated',
                'unit_key'      => $unit_key,
            ] );

            if ( ! $generated_id ) {
                wp_delete_file( $pdf_file );
                foreach ( KSGC_Database::get_generated_for_order_item( $order_item_id ) as $card ) {
                    if ( ( $card->unit_key ?? '' ) === $unit_key ) {
                        // Une requête simultanée (webhook et retour du client) vient de l'émettre.
                        return (int) $card->id;
                    }
                }
                return new WP_Error( 'db_failed', "Erreur lors de l'enregistrement en base de données." );
            }
        }

        // Le coupon doit exister avant l'envoi de l'email de commande, qui
        // part juste après (priorité 10).
        $previous_coupon_id = (int) ( $replace->coupon_id ?? 0 );
        if ( $previous_coupon_id || KSGC_Coupons::enabled() ) {
            KSGC_Coupons::create_for_card( $generated_id, $previous_coupon_id );
        }

        // Log dans les notes de commande
        $order->add_order_note(
            sprintf(
                '🎁 Carte cadeau PDF générée (ligne #%d) — Voucher : <code>%s</code>',
                $order_item_id,
                $voucher_code
            )
        );

        /**
         * Une carte vient d'être émise ou régénérée, son PDF et son coupon existent.
         *
         * @since 1.4.0
         *
         * @param int                   $generated_id Ligne de la carte.
         * @param WC_Order              $order        Commande.
         * @param WC_Order_Item_Product $item         Article de commande.
         * @param bool                  $is_new       false pour une carte régénérée.
         */
        do_action( 'ksgc_card_generated', $generated_id, $order, $item, ! $replace );

        return $generated_id;
    }

    /**
     * Génère un PDF de prévisualisation avec des données fictives basées sur un produit réel.
     *
     * @param int        $template_id
     * @param int        $product_id
     * @param array|null $field_mappings_override  Mappings courants (état éditeur non-sauvegardé)
     * @return string|WP_Error  URL publique du fichier temporaire
     */
    public static function preview( int $template_id, int $product_id, ?array $field_mappings_override = null ): string|WP_Error {

        // ── 1. Dépendances ────────────────────────────────────────────────────
        $loaded = self::load_engine();
        if ( is_wp_error( $loaded ) ) {
            return $loaded;
        }

        // ── 2. Template ───────────────────────────────────────────────────────
        $template = KSGC_Database::get_template( $template_id );
        if ( ! $template ) return new WP_Error( 'template_not_found', "Template #$template_id introuvable." );

        // ── 3. PDF source ─────────────────────────────────────────────────────
        $pdf_path = get_attached_file( (int) $template->pdf_file_id );
        if ( ! $pdf_path || ! file_exists( $pdf_path ) ) {
            return new WP_Error( 'pdf_missing', 'Fichier PDF du template introuvable.' );
        }

        // ── 4. Produit ────────────────────────────────────────────────────────
        $product = wc_get_product( $product_id );
        if ( ! $product ) return new WP_Error( 'product_not_found', "Produit #$product_id introuvable." );

        // ── 5. Valeurs fictives ───────────────────────────────────────────────
        $current_user  = wp_get_current_user();
        $today  = new WC_DateTime();
        $expiry = self::expiry_date( $template, $today );

        $price_raw = $product->get_price();
        $price_fmt = ( $price_raw !== '' )
            ? html_entity_decode( wp_strip_all_tags( wc_price( $price_raw ) ), ENT_QUOTES, 'UTF-8' )
            : '—';

        $product_image_path = '';
        $img_id = $product->get_image_id();
        if ( $img_id ) $product_image_path = get_attached_file( $img_id ) ?: '';

        $logo_path = '';
        $logo_id   = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) $logo_path = get_attached_file( $logo_id ) ?: '';

        $values = [
            'product_name'     => $product->get_name(),
            'client_name'      => $current_user->display_name ?: 'Jean Dupont',
            'beneficiary_name' => 'Marie Martin',
            'custom_message'   => 'Bon anniversaire ! Profitez de ce soin avec plaisir.',
            'purchase_date'    => $today->date_i18n( get_option( 'date_format' ) ),
            'delivery_date'    => $today->date_i18n( get_option( 'date_format' ) ),
            'expiry_date'      => $expiry ? $expiry->date_i18n( get_option( 'date_format' ) ) : '',
            'order_number'     => '#APERÇU-001',
            'voucher_code'     => 'BSPA-PREV-0000',
            'price'            => $price_fmt,
            'product_image'    => $product_image_path,
            'site_logo'        => $logo_path,
            'qr_code'          => '',
        ];

        // ── 6. Mappings (éditeur en cours ou sauvegardé) ──────────────────────
        $mappings = $field_mappings_override ?? ( json_decode( $template->field_mappings, true ) ?: [] );

        // ── 7. Générer le PDF ─────────────────────────────────────────────────
        $output = self::build_pdf( $pdf_path, $mappings, $values );
        if ( is_wp_error( $output ) ) return $output;

        // ── 8. Retourner le contenu binaire directement ──────────────────────
        // Le contrôleur AJAX encode en base64 ; le JS crée un Blob côté client.
        // On évite ainsi tout problème d'accès HTTP aux fichiers temporaires.
        return $output;
    }

    /**
     * Charge les bibliothèques PDF de vendor/ (une seule fois, à la demande).
     *
     * @return true|WP_Error
     */
    public static function load_engine(): bool|WP_Error {
        if ( ! class_exists( 'setasign\Fpdi\Tfpdf\Fpdi', false ) ) {
            $autoload = KSGC_PLUGIN_DIR . 'vendor/autoload.php';
            if ( ! file_exists( $autoload ) ) {
                return new WP_Error( 'fpdi_missing', 'Vendor manquant : ' . $autoload . ' introuvable.' );
            }
            require_once $autoload;
        }

        if ( ! class_exists( 'setasign\Fpdi\Tfpdf\Fpdi', false ) || ! class_exists( 'TTFontFile', false ) ) {
            return new WP_Error( 'fpdi_missing', "FPDI / tFPDF n'ont pas pu être chargés depuis vendor/autoload.php." );
        }

        return true;
    }

    /**
     * Résout les valeurs de chaque champ à partir des données de commande.
     */
    private static function resolve_field_values(
        WC_Order $order,
        WC_Order_Item_Product $item,
        object $template,
        string $voucher_code,
        ?DateTimeInterface $expiry
    ): array {

        $product      = $item->get_product();

        // Dates
        $date_format  = get_option( 'date_format' );
        $order_date   = $order->get_date_created();
        $purchase_fmt = $order_date ? $order_date->date_i18n( $date_format ) : '';
        $delivery     = self::delivery_date( $item );
        $expiry_date  = $expiry ? self::format_date( $expiry, $date_format ) : '';

        // Image produit
        $product_image_path = '';
        if ( $product ) {
            $img_id = $product->get_image_id();
            if ( $img_id ) {
                $product_image_path = get_attached_file( $img_id ) ?: '';
            }
        }

        // Logo du site
        $logo_path = '';
        $logo_id   = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) {
            $logo_path = get_attached_file( $logo_id ) ?: '';
        }

        $values = [
            'product_name'      => $product ? $product->get_name() : '',
            'client_name'       => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'beneficiary_name'  => $item->get_meta( '_pcd_beneficiary' ) ?: '',
            'custom_message'    => $item->get_meta( '_pcd_message' ) ?: '',
            'purchase_date'     => $purchase_fmt,
            'delivery_date'     => $delivery ? self::format_date( $delivery, $date_format ) : '',
            'expiry_date'       => $expiry_date,
            'order_number'      => $order->get_order_number(),
            'voucher_code'      => $voucher_code,
            'price'             => self::format_item_price( $order, $item ),
            'product_image'     => $product_image_path,
            'site_logo'         => $logo_path,
            'qr_code'           => '', // généré dynamiquement dans build_pdf()
        ];

        /**
         * Filtre les valeurs écrites sur la carte, article par article.
         *
         * Les clés sont celles des champs de l'éditeur (product_name, expiry_date…).
         * Les champs texte attendent une chaîne déjà mise en forme. Changer
         * voucher_code ne change que le code imprimé (et le QR code) : le code
         * enregistré en base et dans la note de commande reste celui d'origine.
         *
         * @since 1.1.8
         *
         * @param array                 $values   Valeurs des champs.
         * @param WC_Order              $order    Commande.
         * @param WC_Order_Item_Product $item     Article de commande.
         * @param object                $template Template associé au produit.
         */
        $filtered = apply_filters( 'ksgc_field_values', $values, $order, $item, $template );

        return is_array( $filtered ) ? $filtered : $values;
    }

    /**
     * Date d'expiration de la carte d'un article : réglage du template, à partir
     * de la date de remise ou de la date d'achat, puis filtres. null = sans
     * expiration.
     */
    public static function card_expiry( WC_Order $order, WC_Order_Item_Product $item, object $template ): ?DateTimeInterface {
        $settings   = get_option( 'ksgc_settings', [] );
        $order_date = $order->get_date_created();
        $delivery   = self::delivery_date( $item );

        // Point de départ de la validité : la date de remise choisie par
        // l'acheteur si le réglage le prévoit, sinon la date d'achat.
        $start = $order_date;
        if ( $delivery && ( $settings['expiry_from_delivery'] ?? true ) ) {
            $start = $delivery;
        }

        /**
         * Filtre la date à partir de laquelle la validité de la carte est calculée.
         *
         * @since 1.1.8
         *
         * @param DateTimeInterface|null $start    Date de départ (date de remise ou date d'achat).
         * @param WC_Order               $order    Commande.
         * @param WC_Order_Item_Product  $item     Article de commande.
         * @param object                 $template Template associé au produit.
         */
        $start  = apply_filters( 'ksgc_expiry_start_date', $start, $order, $item, $template );
        $expiry = $start instanceof DateTimeInterface ? self::expiry_date( $template, $start ) : null;

        /**
         * Filtre la date d'expiration affichée sur la carte, article par article.
         * Depuis la 1.3.0, c'est aussi la date d'expiration du coupon WooCommerce.
         *
         * Renvoyer null pour ne pas afficher de date d'expiration.
         *
         * @since 1.1.8
         *
         * @param DateTimeInterface|null $expiry   Date calculée selon le réglage du template.
         * @param WC_Order               $order    Commande.
         * @param WC_Order_Item_Product  $item     Article de commande.
         * @param object                 $template Template associé au produit.
         */
        $expiry = apply_filters( 'ksgc_expiry_date', $expiry, $order, $item, $template );

        return $expiry instanceof DateTimeInterface ? $expiry : null;
    }

    /**
     * Date de remise choisie par l'acheteur pour cet article (méta _pcd_delivery_date,
     * au format AAAA-MM-JJ), à minuit dans le fuseau du site. null si absente ou invalide.
     */
    public static function delivery_date( WC_Order_Item_Product $item ): ?WC_DateTime {
        $raw = (string) $item->get_meta( '_pcd_delivery_date' );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
            return null;
        }

        [ $y, $m, $d ] = array_map( 'intval', explode( '-', $raw ) );
        if ( ! checkdate( $m, $d, $y ) ) {
            return null;
        }

        $date = new WC_DateTime( $raw . ' 00:00:00', wp_timezone() );
        $date->setTimezone( wp_timezone() );
        return $date;
    }

    /**
     * Date dans le format du site et la langue courante, quel que soit le type
     * renvoyé par un filtre (DateTime, DateTimeImmutable ou WC_DateTime).
     * Le jour imprimé est celui du fuseau porté par la date elle-même.
     */
    private static function format_date( DateTimeInterface $date, string $format ): string {
        return (string) wp_date( $format, $date->getTimestamp(), $date->getTimezone() );
    }

    /**
     * Montant affiché sur la carte : prix unitaire, taxes comprises.
     *
     * get_total() renvoie le total de la ligne hors taxes et multiplié par la
     * quantité : une carte à 50 € commandée en double affichait « 100,00 € »,
     * et un montant hors taxes là où le bénéficiaire attend la valeur réelle.
     * Voir item_amount() pour les codes de réduction.
     */
    private static function format_item_price( WC_Order $order, WC_Order_Item_Product $item ): string {
        return wc_price( self::item_amount( $item ), [ 'currency' => $order->get_currency() ] );
    }

    /**
     * Valeur d'une carte : prix unitaire, taxes comprises, avant les codes de
     * réduction de la commande. Une carte de 50 € achetée avec un code de
     * réduction, ou payée avec une autre carte, vaut toujours 50 €.
     */
    public static function item_amount( WC_Order_Item_Product $item ): float {
        $qty   = max( 1, (int) $item->get_quantity() );
        $total = (float) $item->get_subtotal() + (float) $item->get_subtotal_tax();

        return round( $total / $qty, wc_get_price_decimals() );
    }

    /**
     * Construit le PDF final en superposant les champs sur le template.
     *
     * @param string $source_pdf   Chemin du PDF template
     * @param array  $mappings     field_mappings décodé : ['page' => [field1, field2, ...]]
     * @param array  $values       Valeurs résolues
     * @return string|WP_Error     Contenu binaire du PDF
     */
    private static function build_pdf( string $source_pdf, array $mappings, array $values ): string|WP_Error {
        try {
            $pdf = new KSGC_Pdf();

            // Désactiver le saut de page automatique de FPDF.
            // Par défaut FPDF crée une nouvelle page si Cell() dépasse le seuil de
            // marge basse (~2 cm). Des champs placés bas sur la page déclenchaient
            // ainsi des pages blanches supplémentaires dans le PDF généré.
            $pdf->SetAutoPageBreak( false );

            $page_count = $pdf->setSourceFile( $source_pdf );

            for ( $page_no = 1; $page_no <= $page_count; $page_no++ ) {
                $tpl  = $pdf->importPage( $page_no );
                $size = $pdf->getTemplateSize( $tpl );

                $orientation = ( $size['width'] > $size['height'] ) ? 'L' : 'P';
                $pdf->AddPage( $orientation, [ $size['width'], $size['height'] ] );
                $pdf->useTemplate( $tpl );

                // Champs mappés sur cette page
                $page_fields = $mappings[ (string) $page_no ] ?? [];

                foreach ( $page_fields as $field ) {
                    $key  = $field['field_key'] ?? '';
                    $type = $field['type'] ?? 'text';

                    // Coordonnées absolues (les positions sont stockées en relatif 0-1)
                    $x = ( $field['left'] ?? 0 ) * $size['width'];
                    $y = ( $field['top']  ?? 0 ) * $size['height'];
                    $w = ( $field['width'] ?? 0.4 ) * $size['width'];

                    if ( $type === 'text' ) {
                        $value = $values[ $key ] ?? ( $field['default_value'] ?? '' );
                        if ( $value === '' ) continue;

                        // Nettoyer les balises HTML (ex: wc_price retourne du HTML)
                        if ( in_array( $key, [ 'price' ], true ) ) {
                            $value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
                        }

                        $font_name  = strtolower( (string) ( $field['font'] ?? 'helvetica' ) );
                        $font_size  = absint( $field['size']  ?? 12 );
                        $color      = self::hex_to_rgb( $field['color'] ?? '#000000' );
                        $align      = strtoupper( $field['align'] ?? 'L' );
                        $bold       = ! empty( $field['bold'] ) ? 'B' : '';
                        $italic     = ! empty( $field['italic'] ) ? 'I' : '';

                        $font_map = [ 'helvetica' => 'Helvetica', 'times' => 'Times', 'courier' => 'Courier' ];
                        if ( ! isset( $font_map[ $font_name ] ) ) {
                            $font_name = 'helvetica';
                        }
                        $value = self::normalize_text( (string) $value );

                        // Polices de base : encodage WinAnsi (CP1252). Un texte qui en
                        // sort (ő, ł, č, grec, cyrillique…) passe par la police TrueType
                        // correspondante ; sinon ces lettres sortaient en « ? ».
                        $unicode = self::needs_unicode_font( $value ) ? self::unicode_font( $pdf, $font_name, $bold . $italic ) : null;
                        if ( $unicode ) {
                            $pdf->SetFont( $unicode, $bold . $italic, $font_size );
                            $value_enc = $value;
                        } else {
                            $pdf->SetFont( $font_map[ $font_name ], $bold . $italic, $font_size );
                            $value_enc = self::to_pdf_encoding( $value );
                        }

                        $pdf->SetTextColor( $color[0], $color[1], $color[2] );
                        $pdf->SetXY( $x, $y );

                        // MultiCell et non Cell : Cell rend une ligne unique et laisse
                        // déborder le texte hors du champ. Les messages personnalisés
                        // sortaient ainsi de la carte. MultiCell respecte la largeur
                        // définie dans l'éditeur et honore les retours à la ligne saisis.
                        // Largeur nulle = jusqu'à la marge droite : on borne au template.
                        $cell_w = $w > 0 ? $w : ( $size['width'] - $x );
                        // Un champ dessiné à cheval sur le bord droit ferait écrire
                        // hors de la carte ; sous ~5 mm, FPDF rend un caractère par
                        // ligne. On borne des deux côtés.
                        $cell_w = min( $cell_w, max( 0, $size['width'] - $x ) );
                        $cell_w = max( $cell_w, 5 );
                        $pdf->MultiCell( $cell_w, $font_size * 0.4, $value_enc, 0, $align );

                    } elseif ( $type === 'image' ) {

                        $h = ( $field['height'] ?? $field['width'] ?? 0.2 ) * $size['height'];

                        if ( $key === 'qr_code' ) {
                            /**
                             * Contenu du QR code imprimé sur la carte : son code par défaut.
                             *
                             * @since 1.4.0
                             *
                             * @param string $content Code de la carte.
                             */
                            $code = (string) apply_filters( 'ksgc_qr_content', (string) ( $values['voucher_code'] ?? '' ) );
                            $png  = self::generate_qr( $code );
                            if ( $png !== '' ) {
                                $pdf->png_from_string( $png, md5( $code ), $x, $y, $w, $h );
                            }
                            continue;
                        }

                        $img_path = $values[ $key ] ?? '';
                        if ( $img_path && file_exists( $img_path ) ) {
                            $pdf->Image( $img_path, $x, $y, $w, $h );
                        }
                    }
                }
            }

            return $pdf->Output( '', 'S' ); // Retourne le contenu binaire

        } catch ( \Throwable $e ) {
            return new WP_Error( 'pdf_generation_failed', self::humanize_pdf_error( $e ) );
        }
    }

    /**
     * Génère un QR code et retourne le contenu binaire du PNG ('' en cas d'échec).
     * Utilise chillerlan/php-qrcode (vendor/chillerlan/php-qrcode) ; aucun
     * fichier n'est écrit.
     */
    private static function generate_qr( string $content ): string {
        if ( empty( $content ) ) return '';

        if ( ! class_exists( 'chillerlan\\QRCode\\QRCode' ) ) {
            return '';
        }

        try {
            $options = new \chillerlan\QRCode\QROptions( [
                'outputType' => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel'   => \chillerlan\QRCode\QRCode::ECC_M,
                'scale'      => 4,
                'imageBase64'=> false,
            ] );

            $png = ( new \chillerlan\QRCode\QRCode( $options ) )->render( $content );

            return is_string( $png ) && str_starts_with( $png, "\x89PNG" ) ? $png : '';
        } catch ( \Throwable $e ) {
            return '';
        }
    }

    /**
     * Convertit une chaîne UTF-8 vers l'encodage attendu par les polices
     * standard de FPDF, qui utilisent WinAnsiEncoding (CP1252).
     *
     * ISO-8859-1 ne contient ni le symbole €, ni œ, ni les apostrophes et
     * tirets typographiques : sur une carte cadeau, le prix ressortait en
     * « 50,00 ? » et un message contenant « Cœur » en « C?ur ».
     */
    private static function to_pdf_encoding( string $value ): string {
        $converted = @mb_convert_encoding( $value, 'Windows-1252', 'UTF-8' );

        return is_string( $converted ) ? $converted : $value;
    }

    /**
     * UTF-8 valide et composé (NFC) : « o » suivi d'un double accent aigu
     * combinant devient « ő », que la police sait afficher.
     */
    private static function normalize_text( string $value ): string {
        $value = mb_scrub( $value, 'UTF-8' );

        if ( class_exists( 'Normalizer' ) ) {
            $normalized = Normalizer::normalize( $value, Normalizer::FORM_C );
            if ( is_string( $normalized ) ) {
                $value = $normalized;
            }
        }

        return $value;
    }

    /**
     * Le texte contient-il un caractère absent de CP1252, donc des polices de base ?
     *
     * Un texte qui tient en CP1252 garde la police de base : les cartes déjà
     * en service ne changent pas d'un pixel.
     */
    private static function needs_unicode_font( string $value ): bool {
        /**
         * Force la police TrueType pour tous les textes, même ceux que les
         * polices de base savent écrire. Utile avec une police personnalisée
         * (filtre ksgc_unicode_fonts) pour garder la même police partout.
         *
         * @since 1.2.0
         *
         * @param bool $always Faux par défaut.
         */
        if ( apply_filters( 'ksgc_always_unicode_font', false ) ) {
            return true;
        }

        $converted = @mb_convert_encoding( $value, 'Windows-1252', 'UTF-8' );

        return ! is_string( $converted ) || mb_convert_encoding( $converted, 'UTF-8', 'Windows-1252' ) !== $value;
    }

    /**
     * Déclare dans le document la police TrueType qui remplace une police de
     * base et renvoie son nom de famille, ou null si elle est indisponible
     * (le texte repart alors en police de base).
     *
     * Par défaut : Liberation Sans, Serif et Mono (SIL Open Font License 1.1),
     * dont les chasses sont celles d'Helvetica, Times et Courier : un nom
     * hongrois occupe la même largeur et garde la mise en page du modèle.
     */
    private static function unicode_font( KSGC_Pdf $pdf, string $font, string $style ): ?string {
        static $fonts = null;

        if ( $fonts === null ) {
            $dir      = KSGC_PLUGIN_DIR . 'fonts/liberation/';
            $families = [ 'helvetica' => 'LiberationSans', 'times' => 'LiberationSerif', 'courier' => 'LiberationMono' ];
            $defaults = [];
            foreach ( $families as $key => $file ) {
                $defaults[ $key ] = [
                    ''   => $dir . $file . '-Regular.ttf',
                    'B'  => $dir . $file . '-Bold.ttf',
                    'I'  => $dir . $file . '-Italic.ttf',
                    'BI' => $dir . $file . '-BoldItalic.ttf',
                ];
            }

            /**
             * Filtre les polices TrueType utilisées pour les textes que les
             * polices de base ne savent pas écrire (ő, ł, č, ș, grec, cyrillique…).
             *
             * Tableau [ police de l'éditeur => [ style => chemin absolu d'un .ttf ] ] ;
             * polices de l'éditeur : helvetica, times, courier ; styles : '' (normal),
             * 'B', 'I', 'BI'. Un style absent retombe sur le style normal. Seules
             * les polices à contours TrueType (.ttf) sont acceptées.
             *
             * @since 1.2.0
             *
             * @param array $defaults Polices Liberation livrées avec le plugin.
             */
            $fonts = apply_filters( 'ksgc_unicode_fonts', $defaults );
            $fonts = is_array( $fonts ) ? $fonts : $defaults;
        }

        $file = $fonts[ $font ][ $style ] ?? $fonts[ $font ][''] ?? '';
        if ( ! is_string( $file ) || $file === '' || ! is_readable( $file ) ) {
            return null;
        }

        $family = 'ksgc-' . $font;
        try {
            $pdf->AddFont( $family, $style, $file, true );
        } catch ( \Throwable $e ) {
            return null;
        }

        return $family;
    }

    /**
     * Traduit les erreurs FPDI les plus fréquentes en message actionnable.
     * Le parser gratuit de FPDI ne lit pas les PDF 1.5+ à flux compressés,
     * ce que produisent certains outils de création.
     */
    private static function humanize_pdf_error( \Throwable $e ): string {
        $message = $e->getMessage();

        if ( stripos( $message, 'compression' ) !== false || stripos( $message, 'cross-reference' ) !== false ) {
            return __( "Ce PDF utilise une compression que le plugin ne sait pas lire (PDF 1.5 ou supérieur). Ré-enregistrez votre fichier au format PDF 1.4 depuis votre logiciel de création, puis téléversez-le à nouveau.", 'kafestudio-pdf-gift-cards' )
                . ' [' . $message . ']';
        }

        if ( stripos( $message, 'encrypt' ) !== false || stripos( $message, 'password' ) !== false ) {
            return __( "Ce PDF est protégé par un mot de passe. Téléversez une version non protégée.", 'kafestudio-pdf-gift-cards' )
                . ' [' . $message . ']';
        }

        return $message;
    }

    /**
     * Convertit #RRGGBB en [R, G, B].
     */
    /**
     * Date d'expiration d'une carte, selon le mode choisi sur le template.
     *
     * Le mode « fin d'année » existe pour les pays où la validité légale court
     * depuis la fin de l'année d'achat et non depuis la date d'achat : en
     * Allemagne, la prescription de trois ans (§ 195 BGB) démarre au 31 décembre
     * de l'année de l'achat (§ 199 BGB). « 36 mois » ferait expirer un bon acheté
     * en octobre deux mois trop tôt.
     *
     * @return DateTimeInterface|null null si le template ne fixe pas d'expiration.
     */
    private static function expiry_date( object $template, DateTimeInterface $from ): ?DateTimeInterface {
        $mode = $template->expiry_mode ?? 'months';

        if ( $mode === 'end_of_year' ) {
            $years = absint( $template->expiry_years ?? 3 );
            // Résultat de chaque appel conservé : un filtre peut fournir une
            // DateTimeImmutable, dont les méthodes renvoient une nouvelle date.
            // setDate() avant setTime() : le 31 décembre à 23h59m59s.
            $end = clone $from;
            $end = $end->setDate( (int) $from->format( 'Y' ) + $years, 12, 31 );
            $end = $end->setTime( 23, 59, 59 );
            return $end;
        }

        $months = absint( $template->expiry_months ?? 12 );
        if ( ! $months ) {
            return null;
        }

        $end = clone $from;
        $end = $end->modify( '+' . $months . ' months' );
        return $end ?: null;
    }

    private static function hex_to_rgb( string $hex ): array {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) === 3 ) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        return [
            hexdec( substr( $hex, 0, 2 ) ),
            hexdec( substr( $hex, 2, 2 ) ),
            hexdec( substr( $hex, 4, 2 ) ),
        ];
    }
}
