<?php defined( 'ABSPATH' ) || exit;

$templates = KSGC_Database::get_templates();
?>
<div class="wrap ksgc-wrap">
    <h1 class="wp-heading-inline">🎁 <?php esc_html_e( 'PDF Cadeaux — Templates', 'kafestudio-pdf-gift-cards' ); ?></h1>
    <?php if ( KSGC_License::can_add_template() ) : ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-editor' ) ); ?>" class="page-title-action">
        + <?php esc_html_e( 'Nouveau template', 'kafestudio-pdf-gift-cards' ); ?>
    </a>
    <?php else : ?>
    <a href="<?php echo esc_url( KSGC_License::upgrade_url() ); ?>"
       class="page-title-action ksgc-pro-action" target="_blank" rel="noopener noreferrer">
        🔒 <?php esc_html_e( 'Passer en Pro (illimité)', 'kafestudio-pdf-gift-cards' ); ?>
    </a>
    <?php endif; ?>
    <hr class="wp-header-end">

    <?php if ( ! KSGC_License::is_pro() ) : ?>
        <?php $used = count( $templates ); ?>
        <div class="ksgc-plan-notice">
            <span class="ksgc-plan-badge"><?php esc_html_e( 'Plan gratuit', 'kafestudio-pdf-gift-cards' ); ?></span>
            <span>
                <?php
                printf(
                    /* translators: 1: templates used, 2: templates allowed on the free plan */
                    esc_html__( '%1$d template sur %2$d utilisé.', 'kafestudio-pdf-gift-cards' ),
                    absint( $used ),
                    absint( KSGC_License::FREE_TEMPLATE_LIMIT )
                );
                ?>
                <?php esc_html_e( 'Les champs image (logo, photo produit, QR code) sont également réservés à la version Pro.', 'kafestudio-pdf-gift-cards' ); ?>
            </span>
            <a href="<?php echo esc_url( KSGC_License::upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e( 'Voir la version Pro →', 'kafestudio-pdf-gift-cards' ); ?>
            </a>
        </div>
    <?php endif; ?>

    <div class="ksgc-notice-info">
        💡 <?php esc_html_e( "Un template définit la mise en page de votre carte cadeau PDF. Associez-le ensuite à vos produits via l'onglet Associations.", 'kafestudio-pdf-gift-cards' ); ?>
    </div>

    <?php if ( empty( $templates ) ) : ?>
        <div class="ksgc-empty-state">
            <span class="dashicons dashicons-media-document" style="font-size:48px;color:#c3c4c7;"></span>
            <p><?php esc_html_e( 'Aucun template pour le moment.', 'kafestudio-pdf-gift-cards' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-editor' ) ); ?>" class="button button-primary button-large">
                <?php esc_html_e( 'Créer mon premier template', 'kafestudio-pdf-gift-cards' ); ?>
            </a>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped ksgc-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Nom du template', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th><?php esc_html_e( 'PDF source', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th><?php esc_html_e( 'Champs mappés', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th><?php esc_html_e( 'Produits associés', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th><?php esc_html_e( 'Validité', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th><?php esc_html_e( 'Créé le', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $templates as $tpl ) :
                $mappings    = json_decode( $tpl->field_mappings, true ) ?: [];
                $field_count = array_sum( array_map( 'count', $mappings ) );
                $pdf_url     = $tpl->pdf_file_id ? wp_get_attachment_url( (int) $tpl->pdf_file_id ) : '';
                $pdf_name    = $tpl->pdf_file_id ? basename( get_attached_file( (int) $tpl->pdf_file_id ) ) : '';
            ?>
                <tr>
                    <td>
                        <strong>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-editor&id=' . $tpl->id ) ); ?>">
                                <?php echo esc_html( $tpl->name ); ?>
                            </a>
                        </strong>
                    </td>
                    <td>
                        <?php if ( $pdf_url ) : ?>
                            <a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" style="color:#2271b1;">
                                📄 <?php echo esc_html( $pdf_name ); ?>
                            </a>
                        <?php else : ?>
                            <span style="color:#d63638;">⚠ <?php esc_html_e( 'Aucun PDF', 'kafestudio-pdf-gift-cards' ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="ksgc-badge ksgc-badge-blue"><?php echo (int) $field_count; ?> <?php esc_html_e( 'champ(s)', 'kafestudio-pdf-gift-cards' ); ?></span>
                    </td>
                    <td>
                        <?php if ( $tpl->product_count > 0 ) : ?>
                            <span class="ksgc-badge ksgc-badge-green"><?php echo (int) $tpl->product_count; ?> <?php esc_html_e( 'produit(s)', 'kafestudio-pdf-gift-cards' ); ?></span>
                        <?php else : ?>
                            <span class="ksgc-badge ksgc-badge-gray"><?php esc_html_e( 'Aucun', 'kafestudio-pdf-gift-cards' ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ( ( $tpl->expiry_mode ?? 'months' ) === 'end_of_year' ) : ?>
                            <?php
                            $years = absint( $tpl->expiry_years ?? 3 );
                            printf(
                                /* translators: %d: number of full years after the year of purchase */
                                esc_html( _n( '31 déc. de l\'année d\'achat + %d an', '31 déc. de l\'année d\'achat + %d ans', $years, 'kafestudio-pdf-gift-cards' ) ),
                                $years
                            );
                            ?>
                        <?php else : ?>
                            <?php echo esc_html( $tpl->expiry_months ); ?> <?php esc_html_e( 'mois', 'kafestudio-pdf-gift-cards' ); ?>
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html( date_i18n( 'd/m/Y', strtotime( $tpl->created_at ) ) ); ?></td>
                    <td class="ksgc-row-actions">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-editor&id=' . $tpl->id ) ); ?>"
                           class="button button-small">✏️ <?php esc_html_e( 'Éditer', 'kafestudio-pdf-gift-cards' ); ?></a>
                        <button type="button"
                                class="button button-small ksgc-delete-template"
                                data-id="<?php echo esc_attr( $tpl->id ); ?>">
                            🗑 <?php esc_html_e( 'Supprimer', 'kafestudio-pdf-gift-cards' ); ?>
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
