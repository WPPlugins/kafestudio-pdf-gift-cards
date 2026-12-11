<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Voucher {

    const DEFAULT_PREFIX = 'GIFT';

    /**
     * Génère un code voucher unique au format PREFIXE-XXXX-XXXX (XXXX-XXXX sans préfixe).
     */
    public static function generate(): string {
        $prefix = self::prefix();
        $prefix = $prefix !== '' ? $prefix . '-' : '';

        do {
            $code = $prefix . strtoupper( self::random_string(4) ) . '-' . strtoupper( self::random_string(4) );
        } while ( self::code_exists( $code ) );

        return $code;
    }

    /**
     * Préfixe des codes : réglage « Préfixe des codes », filtre ksgc_voucher_prefix.
     */
    public static function prefix(): string {
        $settings = get_option( 'ksgc_settings', [] );
        $prefix   = $settings['voucher_prefix'] ?? self::DEFAULT_PREFIX;

        /**
         * Filtre le préfixe des codes de cartes (lettres et chiffres, 10 au plus).
         * Une chaîne vide donne des codes sans préfixe.
         *
         * @since 1.3.0
         *
         * @param string $prefix Préfixe enregistré dans les réglages.
         */
        $prefix = apply_filters( 'ksgc_voucher_prefix', (string) $prefix );

        return self::sanitize_prefix( (string) $prefix );
    }

    public static function sanitize_prefix( string $prefix ): string {
        return substr( (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( $prefix ) ), 0, 10 );
    }

    private static function random_string( int $length ): string {
        $chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sans 0/O/1/I pour éviter confusions
        $result = '';
        for ( $i = 0; $i < $length; $i++ ) {
            $result .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
        }
        return $result;
    }

    private static function code_exists( string $code ): bool {
        global $wpdb;
        $taken = (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}ksgc_generated WHERE voucher_code = %s",
                $code
            )
        );

        // Le code devient aussi un coupon WooCommerce : il ne doit pas en
        // reprendre un qui existe déjà dans la boutique.
        return $taken || ( function_exists( 'wc_get_coupon_id_by_code' ) && wc_get_coupon_id_by_code( $code ) );
    }
}
