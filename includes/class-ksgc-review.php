<?php
defined( 'ABSPATH' ) || exit;

/**
 * Demande d'avis : une seule, sur l'écran « Cartes cadeaux », après un vrai usage,
 * refermée pour de bon par la première réponse.
 */
class KSGC_Review {

    const OPTION    = 'ksgc_review_done';
    const MIN_CARDS = 10;
    const MIN_DAYS  = 14;
    const URL       = 'https://wordpress.org/support/plugin/kafestudio-pdf-gift-cards/reviews/#new-post';

    /** Assez de cartes, et la première assez ancienne. */
    public static function is_due( int $cards, ?string $first, int $now ): bool {
        if ( $cards < self::MIN_CARDS || ! $first ) return false;

        $time = strtotime( $first );
        return $time !== false && $now - $time >= self::MIN_DAYS * DAY_IN_SECONDS;
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) || get_option( self::OPTION ) ) return;
        if ( ! self::is_due( KSGC_Database::count_cards( '' ), KSGC_Database::first_card_date(), time() ) ) return;

        $link = static fn( string $answer ): string => wp_nonce_url( admin_url( 'admin-post.php?action=ksgc_review&answer=' . $answer ), 'ksgc_review' );
        ?>
        <div class="notice notice-info inline ksgc-review">
            <p>
                <?php esc_html_e( 'You have already issued more than ten gift cards with this plugin. If it is useful to you, a short review on WordPress.org helps other shops find it.', 'kafestudio-pdf-gift-cards' ); ?>
            </p>
            <p>
                <a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $link( 'go' ) ); ?>"><?php esc_html_e( 'Write a review', 'kafestudio-pdf-gift-cards' ); ?></a>
                <a class="button-link" href="<?php echo esc_url( $link( 'no' ) ); ?>"><?php esc_html_e( 'Do not ask again', 'kafestudio-pdf-gift-cards' ); ?></a>
            </p>
        </div>
        <?php
    }

    public static function handle(): void {
        check_admin_referer( 'ksgc_review' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Accès refusé.', 'kafestudio-pdf-gift-cards' ), 403 );
        }

        update_option( self::OPTION, 1, false );

        if ( sanitize_key( $_GET['answer'] ?? '' ) === 'go' ) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- adresse constante de WordPress.org.
            wp_redirect( self::URL );
            exit;
        }
        wp_safe_redirect( admin_url( 'admin.php?page=ksgc-cards' ) );
        exit;
    }
}
