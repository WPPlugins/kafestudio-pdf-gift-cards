<?php
defined( 'ABSPATH' ) || exit;

/**
 * Coupon WooCommerce associé à chaque carte : le code imprimé sur la carte
 * devient utilisable dans le champ « code promo » du panier.
 *
 * Un coupon par carte : réduction fixe sur le panier égale à la valeur de la
 * carte, un seul usage, expiration le dernier jour de validité de la carte.
 */
class KSGC_Coupons {

    const META_CARD  = '_ksgc_generated_id';
    const META_ORDER = '_ksgc_order_id';

    public static function init(): void {
        add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'cancel_for_order' ] );
        add_action( 'woocommerce_order_status_refunded',  [ __CLASS__, 'cancel_for_order' ] );
    }

    /**
     * La création des coupons est-elle activée dans les réglages ?
     */
    public static function enabled(): bool {
        $settings = get_option( 'ksgc_settings', [] );
        return ! empty( $settings['create_coupons'] );
    }

    /**
     * Crée le coupon d'une carte, ou donne le code de la carte au coupon
     * existant (régénération : la carte change de code, le coupon la suit et
     * garde son historique d'utilisation).
     *
     * @param int $generated_id       Ligne de la table ksgc_generated.
     * @param int $existing_coupon_id Coupon à reprendre, 0 pour en créer un.
     * @return int ID du coupon, 0 en cas d'échec.
     */
    public static function create_for_card( int $generated_id, int $existing_coupon_id = 0 ): int {
        $card = KSGC_Database::get_generated( $generated_id );
        if ( ! $card ) {
            return 0;
        }

        $card  = self::complete_card_data( $card );
        $order = wc_get_order( (int) $card->order_id );
        if ( ! $order || $card->amount === null || (float) $card->amount <= 0 ) {
            return 0;
        }

        $coupon = null;
        if ( $existing_coupon_id ) {
            $existing = new WC_Coupon( $existing_coupon_id );
            if ( $existing->get_id() && get_post_status( $existing->get_id() ) !== 'trash' ) {
                $coupon = $existing;
            }
        }

        $is_new = ! $coupon;
        if ( $is_new ) {
            $coupon = new WC_Coupon();
            $coupon->set_discount_type( 'fixed_cart' );
            $coupon->set_amount( (float) $card->amount );
            $coupon->set_usage_limit( 1 );
            $coupon->set_individual_use( false );
        }

        $coupon->set_code( $card->voucher_code );
        $coupon->set_date_expires( self::expiry_timestamp( $card->expires_at ) );
        $coupon->set_description(
            sprintf(
                /* translators: %s: order number */
                __( 'Carte cadeau — commande n° %s', 'kafestudio-pdf-gift-cards' ),
                $order->get_order_number()
            )
        );
        $coupon->update_meta_data( self::META_CARD, $generated_id );
        $coupon->update_meta_data( self::META_ORDER, (int) $card->order_id );

        /**
         * Agit sur le coupon WooCommerce d'une carte juste avant son
         * enregistrement (restrictions de produits, montant minimum…).
         *
         * @since 1.3.0
         *
         * @param WC_Coupon $coupon Coupon de la carte.
         * @param object    $card   Ligne de la carte (voucher_code, amount, expires_at…).
         * @param WC_Order  $order  Commande qui a acheté la carte.
         * @param bool      $is_new false quand un coupon existant reprend le code d'une carte régénérée.
         */
        do_action( 'ksgc_before_coupon_save', $coupon, $card, $order, $is_new );

        $coupon_id = (int) $coupon->save();
        if ( ! $coupon_id ) {
            return 0;
        }

        KSGC_Database::update_generated( $generated_id, [ 'coupon_id' => $coupon_id ] );

        return $coupon_id;
    }

    /**
     * Commande annulée ou remboursée : ses cartes ne doivent plus servir.
     * Les coupons vont à la corbeille (restaurables).
     */
    public static function cancel_for_order( int $order_id ): void {
        foreach ( KSGC_Database::get_generated_for_order( $order_id ) as $card ) {
            if ( ! empty( $card->coupon_id ) && get_post_status( (int) $card->coupon_id ) === 'publish' ) {
                wp_trash_post( (int) $card->coupon_id );
            }
            KSGC_Database::update_generated( (int) $card->id, [ 'status' => 'cancelled' ] );
        }
    }

    /**
     * Fin de validité : dernier instant du jour d'expiration, dans le fuseau du site.
     */
    private static function expiry_timestamp( ?string $date ): ?int {
        if ( ! $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
            return null;
        }

        $end = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() );
        return $end ? $end->getTimestamp() : null;
    }

    /**
     * Cartes générées avant la 1.3.0 : montant, devise et expiration n'étaient
     * pas enregistrés. On les reconstitue depuis la commande et le template.
     */
    public static function complete_card_data( object $card ): object {
        if ( $card->amount !== null && $card->currency !== '' ) {
            return $card;
        }

        $order = wc_get_order( (int) $card->order_id );
        $item  = $order ? $order->get_item( (int) $card->order_item_id ) : null;
        if ( ! $item instanceof WC_Order_Item_Product ) {
            return $card;
        }

        $data = [
            'amount'   => KSGC_Generator::item_amount( $item ),
            'currency' => $order->get_currency(),
        ];

        $template = KSGC_Database::get_template( (int) $card->template_id );
        if ( $template && empty( $card->expires_at ) ) {
            $expiry             = KSGC_Generator::card_expiry( $order, $item, $template );
            $data['expires_at'] = $expiry ? wp_date( 'Y-m-d', $expiry->getTimestamp() ) : null;
        }

        KSGC_Database::update_generated( (int) $card->id, $data );

        foreach ( $data as $key => $value ) {
            $card->$key = $value;
        }
        return $card;
    }

    /**
     * État du coupon d'une carte, pour l'écran des cartes et la fiche commande.
     *
     * @return array{state: string, label: string, order_id: int}
     *         state : none, active, used, expired, cancelled.
     */
    public static function state( object $card ): array {
        $coupon_id = (int) ( $card->coupon_id ?? 0 );

        if ( ! $coupon_id ) {
            return [ 'state' => 'none', 'label' => __( 'Pas de coupon', 'kafestudio-pdf-gift-cards' ), 'order_id' => 0 ];
        }

        $status = get_post_status( $coupon_id );
        if ( ! $status || $status === 'trash' ) {
            return [ 'state' => 'cancelled', 'label' => __( 'Coupon supprimé', 'kafestudio-pdf-gift-cards' ), 'order_id' => 0 ];
        }

        $coupon = new WC_Coupon( $coupon_id );
        $limit  = (int) $coupon->get_usage_limit();
        if ( $coupon->get_usage_count() > 0 && ( $limit === 0 || $coupon->get_usage_count() >= $limit ) ) {
            return [ 'state' => 'used', 'label' => __( 'Utilisée', 'kafestudio-pdf-gift-cards' ), 'order_id' => self::redeeming_order( $coupon ) ];
        }

        $expires = $coupon->get_date_expires();
        if ( $expires && $expires->getTimestamp() < time() ) {
            return [ 'state' => 'expired', 'label' => __( 'Expirée', 'kafestudio-pdf-gift-cards' ), 'order_id' => 0 ];
        }

        return [ 'state' => 'active', 'label' => __( 'Non utilisée', 'kafestudio-pdf-gift-cards' ), 'order_id' => 0 ];
    }

    /**
     * Dernière commande qui a utilisé le coupon (la table des lignes de commande
     * est la même avec ou sans HPOS). Recherche par code, puis par identifiant
     * du coupon : une carte régénérée après usage a changé de code.
     */
    private static function redeeming_order( WC_Coupon $coupon ): int {
        global $wpdb;
        $order_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT order_id FROM {$wpdb->prefix}woocommerce_order_items
                 WHERE order_item_type = 'coupon' AND LOWER(order_item_name) = LOWER(%s)
                 ORDER BY order_id DESC LIMIT 1",
                $coupon->get_code()
            )
        );
        if ( $order_id ) {
            return $order_id;
        }

        // WooCommerce 8.7+ : coupon_info = [id, code, type, montant] en JSON.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT i.order_id FROM {$wpdb->prefix}woocommerce_order_items i
                 INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id
                 WHERE i.order_item_type = 'coupon' AND m.meta_key = 'coupon_info' AND m.meta_value LIKE %s
                 ORDER BY i.order_id DESC LIMIT 1",
                '[' . $coupon->get_id() . ',%'
            )
        );
    }
}
