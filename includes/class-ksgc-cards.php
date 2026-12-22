<?php
defined( 'ABSPATH' ) || exit;

/**
 * Règles d'émission et d'annulation des cartes : une carte par unité payée.
 *
 * Les décisions sont des fonctions pures (testées dans tests/run.php) ; seules
 * sync_order() et ses fonctions d'appui lisent WooCommerce.
 */
class KSGC_Cards {

    /** Statuts où la commande n'est pas payée, ou ne l'est plus. */
    const UNPAID_STATUSES = [ 'pending', 'on-hold', 'failed', 'cancelled', 'refunded', 'checkout-draft', 'draft', 'auto-draft', 'trash' ];

    /** Statuts qui retirent leur valeur aux cartes déjà émises. */
    const VOID_STATUSES = [ 'cancelled', 'refunded', 'failed' ];

    public static function init(): void {
        foreach ( [ 'cancelled', 'refunded', 'failed' ] as $status ) {
            add_action( 'woocommerce_order_status_' . $status, [ __CLASS__, 'sync_order' ] );
        }
        // Avant la génération (priorité 5) : une commande annulée puis reprise
        // retrouve ses cartes au lieu d'en recevoir d'autres.
        foreach ( [ 'processing', 'completed' ] as $status ) {
            add_action( 'woocommerce_order_status_' . $status, [ __CLASS__, 'sync_order' ], 4 );
        }
        add_action( 'woocommerce_order_partially_refunded', [ __CLASS__, 'on_partial_refund' ], 10, 2 );
        add_action( 'woocommerce_refund_deleted', [ __CLASS__, 'on_refund_deleted' ], 10, 2 );
    }

    // ── Décisions ─────────────────────────────────────────────────────────────

    /**
     * Le statut atteint par la commande satisfait-il le déclencheur du template ?
     *
     * « Terminée » vaut également pour un déclencheur « En cours de traitement » :
     * les paiements hors ligne (virement, chèque) passent de « En attente » à
     * « Terminée » sans jamais passer par « En cours », et le PDF n'était alors
     * jamais généré.
     */
    public static function trigger_reached( string $status, string $trigger ): bool {
        if ( $status === $trigger ) return true;

        return $trigger === 'processing' && $status === 'completed';
    }

    /**
     * La commande est-elle payée, pour ce qu'on en sait ?
     *
     * WooCommerce passe une commande « paiement à la livraison » directement en
     * « En cours » alors que rien n'a été encaissé : pour ces moyens de
     * paiement, seule « Terminée » fait foi.
     *
     * @param string[] $pay_later Identifiants des moyens de paiement encaissés plus tard.
     */
    public static function is_paid_for( string $status, string $method, array $pay_later ): bool {
        if ( in_array( $status, self::UNPAID_STATUSES, true ) ) return false;

        return $status === 'completed' || ! in_array( $method, $pay_later, true );
    }

    /**
     * Nombre de cartes que doit porter une ligne : une par unité non remboursée.
     *
     * Une ligne remboursée en entier par son montant, sans quantité, ne doit
     * plus aucune carte.
     */
    public static function units_due( int $quantity, int $refunded_quantity, float $line_total, float $refunded_total ): int {
        if ( $line_total > 0 && $refunded_total > 0 && $refunded_total >= $line_total - 0.005 ) {
            return 0;
        }
        return max( 0, $quantity - $refunded_quantity );
    }

    /**
     * Numéros des unités de la ligne qui attendent encore leur carte.
     *
     * Une carte sans unit_key date d'avant la 1.3.1, quand une ligne n'en
     * recevait qu'une : la ligne est considérée comme servie, aucune carte
     * n'est ajoutée après coup.
     *
     * @param object[] $cards Cartes existantes de la ligne.
     * @return int[]
     */
    public static function missing_units( array $cards, int $due ): array {
        $taken  = [];
        $active = 0;
        foreach ( $cards as $card ) {
            $unit = self::unit_of( $card );
            if ( ! $unit ) return [];
            $taken[ $unit ] = true;
            if ( $card->status !== 'cancelled' ) $active++;
        }

        $missing = [];
        for ( $unit = 1; count( $missing ) < $due - $active; $unit++ ) {
            if ( ! isset( $taken[ $unit ] ) ) $missing[] = $unit;
        }
        return $missing;
    }

    /**
     * Cartes à annuler ou à rétablir pour que la ligne porte $due cartes valables.
     *
     * Les cartes pas encore utilisées sont annulées en premier.
     *
     * @param object[] $cards Cartes de la ligne.
     * @param int[]    $used  Identifiants des cartes déjà utilisées.
     * @return array{cancel: object[], restore: object[]}
     */
    public static function reconcile( array $cards, int $due, array $used = [] ): array {
        usort( $cards, static fn( $a, $b ) => (int) $a->id <=> (int) $b->id );
        $active    = array_values( array_filter( $cards, static fn( $c ) => $c->status !== 'cancelled' ) );
        $cancelled = array_values( array_filter( $cards, static fn( $c ) => $c->status === 'cancelled' ) );

        $excess = count( $active ) - $due;
        if ( $excess > 0 ) {
            $is_used = static fn( $c ) => in_array( (int) $c->id, $used, true );
            $order   = array_merge(
                array_reverse( array_values( array_filter( $active, static fn( $c ) => ! $is_used( $c ) ) ) ),
                array_reverse( array_values( array_filter( $active, $is_used ) ) )
            );
            return [ 'cancel' => array_slice( $order, 0, $excess ), 'restore' => [] ];
        }

        return [ 'cancel' => [], 'restore' => array_slice( $cancelled, 0, -$excess ) ];
    }

    /** Identifiant unique d'une unité : une seule carte peut le porter. */
    public static function unit_key( int $order_item_id, int $unit ): string {
        return $order_item_id . '-' . $unit;
    }

    /** Numéro d'unité d'une carte, 0 pour une carte d'avant la 1.3.1. */
    public static function unit_of( object $card ): int {
        $key = (string) ( $card->unit_key ?? '' );
        return $key === '' ? 0 : (int) substr( $key, (int) strrpos( $key, '-' ) + 1 );
    }

    /**
     * La carte peut-elle encore servir ? (dernier jour de validité inclus)
     */
    public static function is_live( object $card, string $today ): bool {
        if ( $card->status === 'cancelled' ) return false;

        return empty( $card->expires_at ) || $card->expires_at >= $today;
    }

    // ── Commandes ─────────────────────────────────────────────────────────────

    /**
     * La commande donne-t-elle droit à ses cartes maintenant ?
     */
    public static function order_is_paid( WC_Order $order ): bool {
        /**
         * Moyens de paiement dont l'argent arrive après le passage en « En cours » :
         * la carte est émise quand la commande est « Terminée ».
         *
         * @since 1.3.1
         *
         * @param string[] $methods Identifiants des moyens de paiement.
         * @param WC_Order $order   Commande.
         */
        $pay_later = (array) apply_filters( 'ksgc_pay_later_methods', [ 'cod' ], $order );

        return self::is_paid_for( $order->get_status(), (string) $order->get_payment_method(), $pay_later );
    }

    public static function due_for_item( WC_Order $order, WC_Order_Item_Product $item ): int {
        return self::units_due(
            max( 1, (int) $item->get_quantity() ),
            abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) ),
            (float) $item->get_total(),
            (float) $order->get_total_refunded_for_item( $item->get_id() )
        );
    }

    /**
     * Aligne les cartes déjà émises sur l'état de la commande : annulées si elle
     * est annulée, échouée ou remboursée (en tout ou en partie), rétablies si
     * elle est reprise.
     */
    public static function sync_order( $order_id ): void {
        $order = wc_get_order( (int) $order_id );
        if ( ! $order instanceof WC_Order ) return;

        $by_item = [];
        foreach ( KSGC_Database::get_generated_for_order( $order->get_id() ) as $card ) {
            $by_item[ (int) $card->order_item_id ][] = $card;
        }

        $void = in_array( $order->get_status(), self::VOID_STATUSES, true );
        $paid = self::order_is_paid( $order );

        foreach ( $by_item as $item_id => $cards ) {
            $item = $order->get_item( $item_id );
            if ( ! $void && ! $item instanceof WC_Order_Item_Product ) continue;

            $used = [];
            foreach ( $cards as $card ) {
                if ( in_array( KSGC_Coupons::state( $card )['state'], [ 'used', 'partial' ], true ) ) $used[] = (int) $card->id;
            }

            $changes = self::reconcile( $cards, $void ? 0 : self::due_for_item( $order, $item ), $used );

            foreach ( $changes['cancel'] as $card ) {
                KSGC_Coupons::cancel_card( $card );
                $order->add_order_note(
                    sprintf(
                        /* translators: %s: gift card code */
                        __( 'Gift card %s cancelled: this item is no longer paid.', 'kafestudio-pdf-gift-cards' ),
                        $card->voucher_code
                    )
                );
            }

            if ( ! $paid ) continue;
            foreach ( $changes['restore'] as $card ) {
                KSGC_Coupons::restore_card( $card );
            }
        }
    }

    /**
     * Remboursement partiel. Sans ligne indiquée, rien ne dit quelle carte est
     * concernée : on le signale au commerçant au lieu de deviner.
     */
    public static function on_partial_refund( $order_id, $refund_id ): void {
        self::sync_order( $order_id );

        $refund = wc_get_order( (int) $refund_id );
        $order  = wc_get_order( (int) $order_id );
        if ( ! $refund || ! $order || $refund->get_items() ) return;

        foreach ( KSGC_Database::get_generated_for_order( (int) $order_id ) as $card ) {
            if ( $card->status === 'cancelled' ) continue;
            $order->add_order_note( __( 'This refund does not say which item it is for: the gift cards of this order remain valid. To cancel a card, refund its order line.', 'kafestudio-pdf-gift-cards' ) );
            return;
        }
    }

    public static function on_refund_deleted( $refund_id, $order_id ): void {
        self::sync_order( $order_id );
    }
}
