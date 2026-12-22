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
        // Prix saisis hors taxes : la remise doit valoir la carte, taxes comprises.
        add_filter( 'woocommerce_coupon_get_items_to_apply', [ __CLASS__, 'prepare_net_amount' ], 10, 3 );
        add_filter( 'woocommerce_coupon_get_amount',         [ __CLASS__, 'filter_amount' ], 10, 2 );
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
     * La carte n'est plus payée : son coupon va à la corbeille (restaurable).
     */
    public static function cancel_card( object $card ): void {
        if ( ! empty( $card->coupon_id ) && get_post_status( (int) $card->coupon_id ) === 'publish' ) {
            wp_trash_post( (int) $card->coupon_id );
        }
        KSGC_Database::update_generated( (int) $card->id, [ 'status' => 'cancelled' ] );
    }

    /**
     * La commande est reprise : la carte annulée redevient valable, avec le
     * même code et le même coupon.
     */
    public static function restore_card( object $card ): void {
        KSGC_Database::update_generated( (int) $card->id, [ 'status' => 'generated' ] );

        $coupon_id = (int) ( $card->coupon_id ?? 0 );
        if ( ! $coupon_id ) return;

        $status = get_post_status( $coupon_id );
        if ( $status === 'trash' ) {
            wp_untrash_post( $coupon_id );
            $coupon = new WC_Coupon( $coupon_id );
            $coupon->set_status( 'publish' );
            $coupon->save();
        } elseif ( ! $status ) {
            self::create_for_card( (int) $card->id );
        }
    }

    // ── Prix saisis hors taxes ────────────────────────────────────────────────

    /** Montant hors taxes à déduire, par coupon en cours d'application. */
    private static ?WeakMap $net_amounts = null;

    /**
     * Quand les prix sont saisis hors taxes, WooCommerce déduit une remise fixe
     * du prix hors taxes : une carte de 60 € retirait 72 € TTC à 20 %. On calcule
     * ici le montant hors taxes qui correspond à la valeur de la carte.
     *
     * Le montant enregistré dans le coupon ne change pas.
     *
     * @param object[]     $items     Articles auxquels la remise s'applique (prix en centimes).
     * @param WC_Coupon    $coupon    Coupon appliqué.
     * @param WC_Discounts $discounts Calcul en cours.
     */
    public static function prepare_net_amount( $items, $coupon, $discounts ) {
        if ( ! is_array( $items ) || ! $coupon instanceof WC_Coupon || ! $coupon->get_meta( self::META_CARD ) ) {
            return $items;
        }

        self::$net_amounts ??= new WeakMap();
        unset( self::$net_amounts[ $coupon ] );

        $object     = $discounts->get_object();
        $is_order   = $object instanceof WC_Order;
        $tax_inside = $is_order ? $object->get_prices_include_tax() : wc_prices_include_tax();
        $customer   = $is_order ? null : ( WC()->customer ?? null );
        if ( ! wc_tax_enabled() || $tax_inside || ( $customer && $customer->get_is_vat_exempt() ) || $coupon->get_discount_type() !== 'fixed_cart' ) {
            return $items;
        }

        $lines = [];
        foreach ( $items as $item ) {
            $lines[] = [
                'price' => (int) round( $discounts->get_discounted_price_in_cents( $item ) ),
                'qty'   => (int) $item->quantity,
                'rate'  => self::tax_factor( $item, $is_order ),
            ];
        }

        $gross = wc_add_number_precision( (float) $coupon->get_amount() );
        self::$net_amounts[ $coupon ] = wc_remove_number_precision( self::net_amount( (int) round( $gross ), $lines ) );

        return $items;
    }

    public static function filter_amount( $amount, $coupon ) {
        return self::$net_amounts[ $coupon ] ?? $amount;
    }

    /** Prix TTC / prix HT de l'article (1.2 pour une taxe de 20 %). */
    private static function tax_factor( object $item, bool $is_order ): float {
        if ( $is_order ) {
            $net = (float) $item->object->get_subtotal();
            return $net > 0 ? 1 + (float) $item->object->get_subtotal_tax() / $net : 1.0;
        }
        if ( ! $item->product || ! $item->product->is_taxable() ) {
            return 1.0;
        }
        $rates = $item->tax_rates ?? WC_Tax::get_rates( $item->product->get_tax_class(), WC()->customer );
        return 1 + array_sum( WC_Tax::calc_tax( 100, $rates, false ) ) / 100;
    }

    /**
     * Plus grande remise hors taxes dont la valeur TTC ne dépasse pas celle de
     * la carte. Tout est en centimes.
     *
     * @param int   $gross Valeur de la carte, taxes comprises.
     * @param array $lines [ [ 'price' => total HT de la ligne, 'qty' => int, 'rate' => 1.2 ], … ]
     */
    public static function net_amount( int $gross, array $lines ): int {
        $low  = 0;
        $high = (int) array_sum( array_column( $lines, 'price' ) );
        if ( self::gross_discount( $high, $lines ) <= $gross + 0.5 ) {
            return $gross; // La carte couvre tout le panier.
        }

        while ( $high - $low > 1 ) {
            $middle = intdiv( $low + $high, 2 );
            if ( self::gross_discount( $middle, $lines ) <= $gross + 0.5 ) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }
        return $low;
    }

    /**
     * Valeur TTC d'une remise fixe HT, répartie comme le fait WooCommerce : la
     * même somme par unité, puis le reste sur les lignes pas encore à zéro.
     */
    private static function gross_discount( int $net, array $lines ): float {
        $gross = 0.0;
        $left  = $net;
        $lines = array_filter( $lines, static fn( $l ) => $l['price'] > 0 && $l['qty'] > 0 );

        while ( $left > 0 && $lines ) {
            $per_unit = max( 1, intdiv( $left, (int) array_sum( array_column( $lines, 'qty' ) ) ) );
            foreach ( $lines as $key => $line ) {
                $part   = min( $line['price'], $per_unit * $line['qty'], $left );
                $left  -= $part;
                $gross += $part * $line['rate'];
                $lines[ $key ]['price'] -= $part;
                if ( $lines[ $key ]['price'] <= 0 ) unset( $lines[ $key ] );
            }
        }
        return $gross;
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
        /**
         * État d'une carte affiché au commerçant et pris en compte lors d'un
         * remboursement ou d'un effacement de données.
         *
         * @since 1.4.0
         *
         * @param array  $state [ 'state' => string, 'label' => string, 'order_id' => int ]
         * @param object $card  Ligne de la carte.
         */
        return (array) apply_filters( 'ksgc_card_state', self::coupon_state( $card ), $card );
    }

    /** État déduit du seul coupon WooCommerce. */
    public static function coupon_state( object $card ): array {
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
