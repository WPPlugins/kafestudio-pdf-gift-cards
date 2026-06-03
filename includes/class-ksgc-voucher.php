<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Voucher {

    /**
     * Génère un code voucher unique au format : BSPA-XXXX-XXXX
     */
    public static function generate(): string {
        do {
            $code = 'BSPA-' . strtoupper( self::random_string(4) ) . '-' . strtoupper( self::random_string(4) );
        } while ( self::code_exists( $code ) );

        return $code;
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
        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}ksgc_generated WHERE voucher_code = %s",
                $code
            )
        );
    }
}
