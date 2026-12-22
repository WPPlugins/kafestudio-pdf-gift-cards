<?php
defined( 'ABSPATH' ) || exit;

/**
 * Données personnelles : Outils › Exporter / Effacer les données personnelles.
 *
 * Le PDF, le prénom du bénéficiaire et le message d'une carte encore valable
 * sont gardés : l'acheteur a payé cette carte et doit pouvoir s'en servir.
 */
class KSGC_Privacy {

    const ORDERS_PER_PAGE = 20;

    public static function init(): void {
        add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporter' ] );
        add_filter( 'wp_privacy_personal_data_erasers',   [ __CLASS__, 'register_eraser' ] );
    }

    public static function register_exporter( array $exporters ): array {
        $exporters['ksgc-gift-cards'] = [
            'exporter_friendly_name' => __( 'Gift cards', 'kafestudio-pdf-gift-cards' ),
            'callback'               => [ __CLASS__, 'export' ],
        ];
        return $exporters;
    }

    public static function register_eraser( array $erasers ): array {
        $erasers['ksgc-gift-cards'] = [
            'eraser_friendly_name' => __( 'Gift cards', 'kafestudio-pdf-gift-cards' ),
            'callback'             => [ __CLASS__, 'erase' ],
        ];
        return $erasers;
    }

    public static function export( string $email, int $page = 1 ): array {
        $orders = self::orders( $email, $page );
        $data   = [];

        foreach ( $orders as $order ) {
            foreach ( KSGC_Database::get_generated_for_order( $order->get_id() ) as $card ) {
                $item   = $order->get_item( (int) $card->order_item_id );
                $fields = [
                    [ 'name' => __( 'Code voucher', 'kafestudio-pdf-gift-cards' ), 'value' => $card->voucher_code ],
                    [ 'name' => __( 'Commande', 'kafestudio-pdf-gift-cards' ), 'value' => $order->get_order_number() ],
                    [ 'name' => __( 'Bénéficiaire', 'kafestudio-pdf-gift-cards' ), 'value' => $item ? (string) $item->get_meta( '_pcd_beneficiary' ) : '' ],
                    [ 'name' => __( 'Message', 'kafestudio-pdf-gift-cards' ), 'value' => $item ? (string) $item->get_meta( '_pcd_message' ) : '' ],
                    [ 'name' => __( 'Expire le', 'kafestudio-pdf-gift-cards' ), 'value' => (string) $card->expires_at ],
                ];
                $data[] = [
                    'group_id'    => 'ksgc-gift-cards',
                    'group_label' => __( 'Gift cards', 'kafestudio-pdf-gift-cards' ),
                    'item_id'     => 'ksgc-card-' . (int) $card->id,
                    'data'        => array_values( array_filter( $fields, static fn( $f ) => $f['value'] !== '' ) ),
                ];
            }
        }

        return [ 'data' => $data, 'done' => count( $orders ) < self::ORDERS_PER_PAGE ];
    }

    public static function erase( string $email, int $page = 1 ): array {
        $orders   = self::orders( $email, $page );
        $removed  = false;
        $retained = false;
        $today    = wp_date( 'Y-m-d' );

        foreach ( $orders as $order ) {
            $live = [];
            $done = [];
            foreach ( KSGC_Database::get_generated_for_order( $order->get_id() ) as $card ) {
                $item_id = (int) $card->order_item_id;
                if ( KSGC_Cards::is_live( $card, $today ) && KSGC_Coupons::state( $card )['state'] !== 'used' ) {
                    $live[ $item_id ] = true;
                    $retained         = true;
                    continue;
                }
                $done[ $item_id ] = true;
                if ( $card->pdf_path !== '' ) {
                    wp_delete_file( $card->pdf_path );
                    KSGC_Database::update_generated( (int) $card->id, [ 'pdf_path' => '' ] );
                    $removed = true;
                }
            }

            foreach ( array_keys( array_diff_key( $done, $live ) ) as $item_id ) {
                $item = $order->get_item( $item_id );
                if ( ! $item || ( ! $item->get_meta( '_pcd_beneficiary' ) && ! $item->get_meta( '_pcd_message' ) ) ) continue;
                $item->delete_meta_data( '_pcd_beneficiary' );
                $item->delete_meta_data( '_pcd_message' );
                $item->save();
                $removed = true;
            }
        }

        return [
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => $retained ? [ __( 'Gift cards that can still be used were kept, with their PDF, recipient and message. They can be erased once used, expired or cancelled.', 'kafestudio-pdf-gift-cards' ) ] : [],
            'done'           => count( $orders ) < self::ORDERS_PER_PAGE,
        ];
    }

    /**
     * Commandes passées avec cette adresse.
     *
     * @return WC_Order[]
     */
    private static function orders( string $email, int $page ): array {
        return array_filter(
            wc_get_orders( [
                'billing_email' => $email,
                'type'          => 'shop_order',
                'limit'         => self::ORDERS_PER_PAGE,
                'page'          => max( 1, $page ),
                'orderby'       => 'ID',
                'order'         => 'ASC',
            ] ),
            static fn( $order ) => $order instanceof WC_Order
        );
    }
}
