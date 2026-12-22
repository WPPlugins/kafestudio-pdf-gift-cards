<?php
defined( 'ABSPATH' ) || exit;

$templates    = KSGC_Database::get_templates();
$associations = KSGC_Database::get_all_associations();

// Récupérer les produits WooCommerce : tous les types (réservations comprises)
// et les produits pas encore en ligne, pour pouvoir les préparer avant publication.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtre et pagination en lecture seule.
$ksgc_cat   = isset( $_GET['cat'] ) ? sanitize_title( wp_unslash( $_GET['cat'] ) ) : '';
$ksgc_paged = max( 1, absint( $_GET['paged'] ?? 1 ) );
// phpcs:enable
$ksgc_query = KSGC_Admin::association_product_query() + [ 'paginate' => true, 'page' => $ksgc_paged ];
if ( $ksgc_cat !== '' ) {
    $ksgc_query['category'] = [ $ksgc_cat ];
}
$ksgc_result = wc_get_products( $ksgc_query );
$products    = $ksgc_result->products;
$ksgc_url    = admin_url( 'admin.php?page=ksgc-associations' );

// Grouper par catégorie
$categories = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => true ] );
?>
<div class="wrap ksgc-wrap">
    <h1 class="wp-heading-inline">🔗 <?php esc_html_e( 'Associations Produits ↔ Templates', 'kafestudio-pdf-gift-cards' ); ?></h1>
    <hr class="wp-header-end">

    <?php if ( empty( $templates ) ) : ?>
        <div class="notice notice-warning"><p>
            <?php esc_html_e( "Aucun template disponible. ", 'kafestudio-pdf-gift-cards' ); ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-editor' ) ); ?>">
                <?php esc_html_e( 'Créer un template', 'kafestudio-pdf-gift-cards' ); ?>
            </a>
        </p></div>
    <?php else : ?>

    <div class="ksgc-bulk-bar">
        <label class="ksgc-bulk-select-all">
            <input type="checkbox" id="ksgc-check-all"> <?php esc_html_e( 'Tout sélectionner', 'kafestudio-pdf-gift-cards' ); ?>
        </label>
        <span class="ksgc-divider">|</span>
        <span><?php esc_html_e( 'Appliquer le template :', 'kafestudio-pdf-gift-cards' ); ?></span>
        <select id="ksgc-bulk-template">
            <option value="">— <?php esc_html_e( 'Choisir un template', 'kafestudio-pdf-gift-cards' ); ?> —</option>
            <?php foreach ( $templates as $tpl ) : ?>
                <option value="<?php echo esc_attr( $tpl->id ); ?>"><?php echo esc_html( $tpl->name ); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button" id="ksgc-bulk-apply" class="button"><?php esc_html_e( 'Appliquer à la sélection', 'kafestudio-pdf-gift-cards' ); ?></button>
        <button type="button" id="ksgc-bulk-deselect" class="button"><?php esc_html_e( '✕ Désélectionner tout', 'kafestudio-pdf-gift-cards' ); ?></button>
        <div class="ksgc-bulk-actions-right">
            <button type="button" id="ksgc-save-associations" class="button button-primary">
                💾 <?php esc_html_e( 'Enregistrer les associations', 'kafestudio-pdf-gift-cards' ); ?>
            </button>
            <span id="ksgc-assoc-status" class="ksgc-save-status"></span>
        </div>
    </div>

    <!-- Filtre catégories -->
    <div class="ksgc-cat-filter">
        <a href="<?php echo esc_url( $ksgc_url ); ?>" class="ksgc-cat-pill <?php echo $ksgc_cat === '' ? 'active' : ''; ?>">
            <?php esc_html_e( 'All products', 'kafestudio-pdf-gift-cards' ); ?>
        </a>
        <?php foreach ( is_array( $categories ) ? $categories : [] as $cat ) : ?>
            <a href="<?php echo esc_url( add_query_arg( 'cat', $cat->slug, $ksgc_url ) ); ?>" class="ksgc-cat-pill <?php echo $ksgc_cat === $cat->slug ? 'active' : ''; ?>">
                <?php echo esc_html( $cat->name ); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <table class="wp-list-table widefat fixed striped ksgc-table" id="ksgc-assoc-table">
        <thead>
            <tr>
                <th style="width:36px;"></th>
                <th style="width:44px;"></th>
                <th><?php esc_html_e( 'Produit', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Catégorie', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Prix', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Template PDF associé', 'kafestudio-pdf-gift-cards' ); ?></th>
                <th><?php esc_html_e( 'Statut', 'kafestudio-pdf-gift-cards' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $products as $product ) :
            $pid         = $product->get_id();
            $assoc_tid   = $associations[ $pid ] ?? 0;
            $cats        = wc_get_product_category_list( $pid );
            $thumb       = $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), [36, 36] ) : '<span style="font-size:24px;">🛍</span>';
        ?>
            <tr class="ksgc-product-row"
                data-product-id="<?php echo esc_attr( $pid ); ?>">
                <td><input type="checkbox" class="ksgc-row-check" data-product-id="<?php echo esc_attr( $pid ); ?>"></td>
                <td class="ksgc-thumb"><?php echo $thumb; // phpcs:ignore ?></td>
                <td>
                    <strong><?php echo esc_html( $product->get_name() ); ?></strong>
                    <?php
                    $ksgc_status = $product->get_status();
                    if ( 'publish' !== $ksgc_status ) :
                        $ksgc_status_obj = get_post_status_object( $ksgc_status );
                        ?>
                        <span class="ksgc-badge ksgc-badge-orange"><?php echo esc_html( $ksgc_status_obj ? $ksgc_status_obj->label : $ksgc_status ); ?></span>
                    <?php endif; ?>
                    <br>
                    <small style="color:#888;"><?php echo esc_html( $product->get_sku() ? 'Ref. ' . $product->get_sku() : '#' . $pid ); ?></small>
                </td>
                <td><?php echo wp_kses_post( $cats ); ?></td>
                <td><?php echo wp_kses_post( $product->get_price_html() ); ?></td>
                <td>
                    <select class="ksgc-template-select" data-product-id="<?php echo esc_attr( $pid ); ?>" data-saved="<?php echo esc_attr( $assoc_tid ); ?>">
                        <option value="0"><?php esc_html_e( '— Aucun —', 'kafestudio-pdf-gift-cards' ); ?></option>
                        <?php foreach ( $templates as $tpl ) : ?>
                            <option value="<?php echo esc_attr( $tpl->id ); ?>" <?php selected( $assoc_tid, $tpl->id ); ?>>
                                <?php echo esc_html( $tpl->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <?php if ( $assoc_tid ) : ?>
                        <span class="ksgc-badge ksgc-badge-green">✓ <?php esc_html_e( 'Actif', 'kafestudio-pdf-gift-cards' ); ?></span>
                    <?php else : ?>
                        <span class="ksgc-badge ksgc-badge-gray">— <?php esc_html_e( 'Standard', 'kafestudio-pdf-gift-cards' ); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ( $ksgc_result->max_num_pages > 1 ) : ?>
        <div class="tablenav"><div class="tablenav-pages">
            <?php
            echo wp_kses_post(
                paginate_links( [
                    'base'    => add_query_arg( 'paged', '%#%', $ksgc_cat === '' ? $ksgc_url : add_query_arg( 'cat', $ksgc_cat, $ksgc_url ) ),
                    'format'  => '',
                    'current' => $ksgc_paged,
                    'total'   => $ksgc_result->max_num_pages,
                ] )
            );
            ?>
        </div></div>
    <?php endif; ?>

    <?php endif; ?>
</div>
