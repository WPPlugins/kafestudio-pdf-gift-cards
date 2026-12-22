<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Public {

    public static function init(): void {
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
    }

    public static function enqueue_assets(): void {
        $is_gift_card = is_product() && KSGC_Database::get_association( (int) get_queried_object_id() );
        if ( ! $is_gift_card && ! is_checkout() ) return;

        wp_enqueue_style(
            'ksgc-public',
            KSGC_PLUGIN_URL . 'public/css/ksgc-public.css',
            [ 'woocommerce-general' ],
            KSGC_VERSION
        );

        wp_enqueue_script(
            'ksgc-checkout',
            KSGC_PLUGIN_URL . 'public/js/ksgc-checkout.js',
            [ 'jquery' ],
            KSGC_VERSION,
            true
        );
    }
}
