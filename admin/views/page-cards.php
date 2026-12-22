<?php defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- recherche et pagination en lecture seule.
$ksgc_search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$ksgc_paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
$ksgc_notice   = isset( $_GET['ksgc_coupon'] ) ? sanitize_key( wp_unslash( $_GET['ksgc_coupon'] ) ) : '';
// phpcs:enable
$ksgc_per_page = 20;
$ksgc_total    = KSGC_Database::count_cards( $ksgc_search );
$ksgc_cards    = KSGC_Database::get_cards( $ksgc_search, $ksgc_per_page, ( $ksgc_paged - 1 ) * $ksgc_per_page );
$ksgc_pages    = (int) ceil( $ksgc_total / $ksgc_per_page );
$ksgc_date_fmt = get_option( 'date_format' );
?>
<div class="wrap ksgc-wrap">
    <h1 class="wp-heading-inline">🎁 <?php esc_html_e( 'Cartes cadeaux', 'kafestudio-pdf-gift-cards' ); ?></h1>
    <hr class="wp-header-end">

    <?php if ( $ksgc_notice === 'created' ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Coupon WooCommerce créé.', 'kafestudio-pdf-gift-cards' ); ?></p></div>
    <?php elseif ( $ksgc_notice === 'failed' ) : ?>
        <div class="notice notice-error is-dismissible"><p><?php esc_html_e( "Le coupon n'a pas pu être créé : la commande ou la valeur de la carte est introuvable.", 'kafestudio-pdf-gift-cards' ); ?></p></div>
    <?php endif; ?>

    <?php KSGC_Review::render(); ?>

    <p class="description">
        <?php esc_html_e( 'Toutes les cartes émises, les plus récentes en premier. Quand une carte a un coupon WooCommerce, son état indique si elle a déjà servi en ligne.', 'kafestudio-pdf-gift-cards' ); ?>
        <?php if ( ! KSGC_Coupons::enabled() ) : ?>
            <?php
            printf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=ksgc-settings' ) ),
                esc_html__( 'Activer les coupons WooCommerce dans les réglages', 'kafestudio-pdf-gift-cards' )
            );
            ?>
        <?php endif; ?>
    </p>

    <?php
    /**
     * Sous le titre de l'écran « Cartes cadeaux ».
     *
     * @since 1.4.0
     */
    do_action( 'ksgc_cards_screen_top' );
    ?>

    <form method="get">
        <input type="hidden" name="page" value="ksgc-cards">
        <p class="search-box">
            <label class="screen-reader-text" for="ksgc-card-search"><?php esc_html_e( 'Rechercher un code ou une commande', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="search" id="ksgc-card-search" name="s" value="<?php echo esc_attr( $ksgc_search ); ?>" placeholder="<?php esc_attr_e( 'Code ou n° de commande', 'kafestudio-pdf-gift-cards' ); ?>">
            <input type="submit" class="button" value="<?php esc_attr_e( 'Rechercher', 'kafestudio-pdf-gift-cards' ); ?>">
        </p>
    </form>

    <div class="ksgc-cards-scroll">
    <table class="widefat striped ksgc-cards-table">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Code', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Commande', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Produit', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Bénéficiaire', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Valeur', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Achetée le', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Expire le', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Utilisation', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'PDF', 'kafestudio-pdf-gift-cards' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if ( empty( $ksgc_cards ) ) : ?>
            <tr>
                <td colspan="9">
                    <?php
                    echo $ksgc_search !== ''
                        ? esc_html__( 'Aucune carte ne correspond à cette recherche.', 'kafestudio-pdf-gift-cards' )
                        : esc_html__( "Aucune carte n'a encore été émise.", 'kafestudio-pdf-gift-cards' );
                    ?>
                </td>
            </tr>
        <?php endif; ?>

        <?php foreach ( $ksgc_cards as $ksgc_card ) : ?>
            <?php
            $ksgc_card  = KSGC_Coupons::complete_card_data( $ksgc_card );
            $ksgc_order = wc_get_order( (int) $ksgc_card->order_id );
            $ksgc_item  = $ksgc_order ? $ksgc_order->get_item( (int) $ksgc_card->order_item_id ) : null;
            $ksgc_state = $ksgc_card->status === 'cancelled' && ! (int) $ksgc_card->coupon_id
                ? [ 'state' => 'cancelled', 'label' => __( 'Commande annulée', 'kafestudio-pdf-gift-cards' ), 'order_id' => 0 ]
                : KSGC_Coupons::state( $ksgc_card );
            ?>
            <tr>
                <td><code><?php echo esc_html( $ksgc_card->voucher_code ); ?></code></td>
                <td>
                    <?php if ( $ksgc_order ) : ?>
                        <a href="<?php echo esc_url( $ksgc_order->get_edit_order_url() ); ?>">#<?php echo esc_html( $ksgc_order->get_order_number() ); ?></a><br>
                        <small><?php echo esc_html( trim( $ksgc_order->get_billing_first_name() . ' ' . $ksgc_order->get_billing_last_name() ) ); ?></small>
                    <?php else : ?>
                        #<?php echo esc_html( $ksgc_card->order_id ); ?>
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( $ksgc_item ? $ksgc_item->get_name() : '—' ); ?></td>
                <td><?php echo esc_html( $ksgc_item ? ( (string) $ksgc_item->get_meta( '_pcd_beneficiary' ) ?: '—' ) : '—' ); ?></td>
                <td>
                    <?php
                    echo $ksgc_card->amount !== null
                        ? wp_kses_post( wc_price( (float) $ksgc_card->amount, [ 'currency' => $ksgc_card->currency ] ) )
                        : '—';
                    ?>
                </td>
                <td><?php echo esc_html( $ksgc_order && $ksgc_order->get_date_created() ? $ksgc_order->get_date_created()->date_i18n( $ksgc_date_fmt ) : '—' ); ?></td>
                <td>
                    <?php
                    echo esc_html(
                        $ksgc_card->expires_at
                            ? wp_date( $ksgc_date_fmt, strtotime( $ksgc_card->expires_at . ' 12:00:00' ) )
                            : '—'
                    );
                    ?>
                </td>
                <td>
                    <span class="ksgc-card-state ksgc-card-state--<?php echo esc_attr( $ksgc_state['state'] ); ?>"><?php echo esc_html( $ksgc_state['label'] ); ?></span>
                    <?php if ( $ksgc_state['order_id'] ) : ?>
                        <?php $ksgc_redeem = wc_get_order( $ksgc_state['order_id'] ); ?>
                        <?php if ( $ksgc_redeem ) : ?>
                            <br><small>
                                <?php esc_html_e( 'Commande', 'kafestudio-pdf-gift-cards' ); ?>
                                <a href="<?php echo esc_url( $ksgc_redeem->get_edit_order_url() ); ?>">#<?php echo esc_html( $ksgc_redeem->get_order_number() ); ?></a>
                            </small>
                        <?php endif; ?>
                    <?php elseif ( $ksgc_state['state'] === 'none' ) : ?>
                        <br><a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ksgc_create_coupon&card=' . (int) $ksgc_card->id ), 'ksgc_create_coupon' ) ); ?>">
                            <?php esc_html_e( 'Créer le coupon', 'kafestudio-pdf-gift-cards' ); ?>
                        </a>
                    <?php endif; ?>
                    <?php
                    /**
                     * Colonne « Utilisation » d'une carte.
                     *
                     * @since 1.4.0
                     *
                     * @param object $card  Ligne de la carte.
                     * @param array  $state État affiché.
                     */
                    do_action( 'ksgc_card_row', $ksgc_card, $ksgc_state );
                    ?>
                </td>
                <td>
                    <?php if ( $ksgc_card->pdf_path !== '' ) : ?>
                        <a href="<?php echo esc_url( ksgc_download_url( (int) $ksgc_card->id ) ); ?>" target="_blank">📄</a>
                    <?php else : ?>
                        <span title="<?php esc_attr_e( 'PDF supprimé après la durée de conservation (RGPD)', 'kafestudio-pdf-gift-cards' ); ?>">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ( $ksgc_pages > 1 ) : ?>
        <div class="tablenav"><div class="tablenav-pages">
            <?php
            echo wp_kses_post(
                paginate_links( [
                    'base'    => add_query_arg( 'paged', '%#%' ),
                    'format'  => '',
                    'current' => $ksgc_paged,
                    'total'   => $ksgc_pages,
                ] )
            );
            ?>
        </div></div>
    <?php endif; ?>
</div>
