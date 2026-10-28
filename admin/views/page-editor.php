<?php
defined( 'ABSPATH' ) || exit;

$template_id = absint( $_GET['id'] ?? 0 );
$template    = $template_id ? KSGC_Database::get_template( $template_id ) : null;

$name           = $template ? $template->name           : '';
$pdf_file_id    = $template ? (int) $template->pdf_file_id   : 0;
$expiry_months  = $template ? (int) $template->expiry_months  : 12;
$expiry_mode    = $template ? ( $template->expiry_mode ?? 'months' ) : 'months';
$expiry_years   = $template ? (int) ( $template->expiry_years ?? 3 ) : 3;
$trigger_status = $template ? $template->trigger_status       : 'processing';
$field_mappings = $template ? $template->field_mappings       : '{}';
$pdf_url        = $pdf_file_id ? wp_get_attachment_url( $pdf_file_id ) : '';

$fields = KSGC_Admin::get_available_fields();
?>
<div class="wrap ksgc-wrap ksgc-editor-wrap">

    <div class="ksgc-editor-topbar">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ksgc-templates' ) ); ?>" class="ksgc-back-link">
            ← <?php esc_html_e( 'Templates', 'kafestudio-pdf-gift-cards' ); ?>
        </a>
        <div class="ksgc-editor-title-row">
            <input type="text"
                   id="ksgc-template-name"
                   class="ksgc-title-input"
                   value="<?php echo esc_attr( $name ); ?>"
                   placeholder="<?php esc_attr_e( 'Nom du template...', 'kafestudio-pdf-gift-cards' ); ?>">
            <select id="ksgc-expiry-mode" class="ksgc-select-inline">
                <option value="months" <?php selected( $expiry_mode, 'months' ); ?>
                        title="<?php esc_attr_e( "La validité court à partir de la date d'achat.", 'kafestudio-pdf-gift-cards' ); ?>">
                    <?php esc_html_e( "Validité : à partir de la date d'achat", 'kafestudio-pdf-gift-cards' ); ?>
                </option>
                <option value="end_of_year" <?php selected( $expiry_mode, 'end_of_year' ); ?>
                        title="<?php esc_attr_e( "La carte expire le 31 décembre. Requis là où la validité légale court depuis la fin de l'année d'achat, comme en Allemagne (§ 199 BGB).", 'kafestudio-pdf-gift-cards' ); ?>">
                    <?php esc_html_e( 'Validité : jusqu\'au 31 décembre', 'kafestudio-pdf-gift-cards' ); ?>
                </option>
            </select>
            <select id="ksgc-expiry-months" class="ksgc-select-inline"
                    <?php echo $expiry_mode === 'end_of_year' ? 'style="display:none;"' : ''; ?>>
                <?php foreach ( [ 3, 6, 12, 18, 24, 36, 48, 60 ] as $m ) : ?>
                    <option value="<?php echo absint( $m ); ?>" <?php selected( $expiry_months, $m ); ?>>
                        <?php echo absint( $m ); ?> <?php esc_html_e( 'mois de validité', 'kafestudio-pdf-gift-cards' ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select id="ksgc-expiry-years" class="ksgc-select-inline"
                    <?php echo $expiry_mode === 'end_of_year' ? '' : 'style="display:none;"'; ?>>
                <?php foreach ( [ 1, 2, 3, 4, 5 ] as $y ) : ?>
                    <option value="<?php echo absint( $y ); ?>" <?php selected( $expiry_years, $y ); ?>>
                        <?php
                        printf(
                            /* translators: %d: number of full years after the year of purchase */
                            esc_html( _n( 'de l\'année d\'achat + %d an', 'de l\'année d\'achat + %d ans', $y, 'kafestudio-pdf-gift-cards' ) ),
                            absint( $y )
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select id="ksgc-trigger-status" class="ksgc-select-inline">
                <option value="processing" <?php selected( $trigger_status, 'processing' ); ?>
                        title="<?php esc_attr_e( 'La carte est générée dès le paiement, et également si la commande passe directement en « Terminée » (virement, chèque).', 'kafestudio-pdf-gift-cards' ); ?>">
                    <?php esc_html_e( 'Déclencher à : En cours de traitement (recommandé — couvre aussi les commandes terminées)', 'kafestudio-pdf-gift-cards' ); ?>
                </option>
                <option value="completed" <?php selected( $trigger_status, 'completed' ); ?>
                        title="<?php esc_attr_e( 'La carte n\'est générée qu\'au passage en « Terminée ». L\'email « En cours de traitement » partira sans la carte.', 'kafestudio-pdf-gift-cards' ); ?>">
                    <?php esc_html_e( 'Déclencher à : Commande terminée uniquement', 'kafestudio-pdf-gift-cards' ); ?>
                </option>
            </select>
        </div>
        <div class="ksgc-editor-actions">
            <input type="hidden" id="ksgc-template-id" value="<?php echo esc_attr( $template_id ); ?>">
            <button type="button" id="ksgc-preview-btn" class="button"><?php esc_html_e( '🔍 Aperçu PDF', 'kafestudio-pdf-gift-cards' ); ?></button>
            <button type="button" id="ksgc-save-btn" class="button button-primary">
                💾 <?php esc_html_e( 'Enregistrer', 'kafestudio-pdf-gift-cards' ); ?>
            </button>
            <span id="ksgc-save-status" class="ksgc-save-status"></span>
        </div>
    </div>

    <div class="ksgc-editor-layout">

        <!-- ── SIDEBAR : Champs disponibles ── -->
        <div class="ksgc-fields-sidebar">
            <div class="ksgc-sidebar-head"><?php esc_html_e( 'Champs disponibles', 'kafestudio-pdf-gift-cards' ); ?></div>

            <div class="ksgc-fields-list">
                <?php if ( empty( $pdf_url ) ) : ?>
                    <div class="ksgc-sidebar-notice">
                        📎 <?php esc_html_e( "Uploadez d'abord un PDF pour activer le glisser-déposer.", 'kafestudio-pdf-gift-cards' ); ?>
                    </div>
                <?php endif; ?>

                <div class="ksgc-fields-group-label"><?php esc_html_e( 'Texte', 'kafestudio-pdf-gift-cards' ); ?></div>
                <?php foreach ( $fields['text'] as $f ) : ?>
                    <div class="ksgc-field-chip"
                         draggable="true"
                         data-key="<?php echo esc_attr( $f['key'] ); ?>"
                         data-type="text"
                         data-label="<?php echo esc_attr( $f['label'] ); ?>"
                         data-icon="<?php echo esc_attr( $f['icon'] ); ?>">
                        <span class="ksgc-chip-icon"><?php echo esc_html( $f['icon'] ); ?></span>
                        <span><?php echo esc_html( $f['label'] ); ?></span>
                    </div>
                <?php endforeach; ?>

                <div class="ksgc-fields-group-label"><?php esc_html_e( 'Images', 'kafestudio-pdf-gift-cards' ); ?></div>
                <?php
                $can_use_images = KSGC_License::can_use_image_fields();
                foreach ( $fields['image'] as $f ) :
                    if ( $can_use_images ) :
                        ?>
                        <div class="ksgc-field-chip"
                             draggable="true"
                             data-key="<?php echo esc_attr( $f['key'] ); ?>"
                             data-type="image"
                             data-label="<?php echo esc_attr( $f['label'] ); ?>"
                             data-icon="<?php echo esc_attr( $f['icon'] ); ?>">
                            <span class="ksgc-chip-icon"><?php echo esc_html( $f['icon'] ); ?></span>
                            <span><?php echo esc_html( $f['label'] ); ?></span>
                        </div>
                        <?php
                    else :
                        // Volontairement SANS la classe ksgc-field-chip : l'éditeur remet
                        // draggable="true" sur tous les .ksgc-field-chip après un
                        // changement de page, ce qui rouvrirait le champ verrouillé.
                        ?>
                        <a class="ksgc-chip-locked"
                           href="<?php echo esc_url( KSGC_License::upgrade_url() ); ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           title="<?php esc_attr_e( 'Disponible en version Pro', 'kafestudio-pdf-gift-cards' ); ?>">
                            <span class="ksgc-chip-icon"><?php echo esc_html( $f['icon'] ); ?></span>
                            <span><?php echo esc_html( $f['label'] ); ?></span>
                            <span class="ksgc-chip-lock" aria-hidden="true">🔒</span>
                        </a>
                        <?php
                    endif;
                endforeach;
                ?>
                <?php if ( ! $can_use_images ) : ?>
                    <p class="ksgc-chip-locked-note">
                        <?php esc_html_e( 'Disponible en version Pro', 'kafestudio-pdf-gift-cards' ); ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Upload PDF -->
            <div class="ksgc-upload-section">
                <div class="ksgc-fields-group-label"><?php esc_html_e( 'PDF Template', 'kafestudio-pdf-gift-cards' ); ?></div>
                <input type="hidden" id="ksgc-pdf-file-id" value="<?php echo esc_attr( $pdf_file_id ); ?>">
                <button type="button" id="ksgc-upload-btn" class="button button-secondary" style="width:100%;">
                    📎 <?php echo $pdf_url ? esc_html__( 'Changer le PDF', 'kafestudio-pdf-gift-cards' ) : esc_html__( 'Uploader un PDF', 'kafestudio-pdf-gift-cards' ); ?>
                </button>
                <?php if ( $pdf_url ) : ?>
                    <div class="ksgc-current-pdf">
                        <a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank">
                            📄 <?php echo esc_html( basename( get_attached_file( $pdf_file_id ) ) ); ?>
                        </a>
                    </div>
                <?php endif; ?>
                <div class="ksgc-pdf-page-nav" id="ksgc-page-nav" style="<?php echo $pdf_url ? '' : 'display:none;'; ?>">
                    <button type="button" id="ksgc-prev-page" class="button button-small">◀</button>
                    <span id="ksgc-page-indicator">
                        <?php esc_html_e( 'Page', 'kafestudio-pdf-gift-cards' ); ?>
                        <span id="ksgc-cur-page">1</span> / <span id="ksgc-total-pages">1</span>
                        <span id="ksgc-page-fields-dot" title="Cette page contient des champs" style="display:none;color:#d63638;font-size:10px;margin-left:3px;">●</span>
                    </span>
                    <button type="button" id="ksgc-next-page" class="button button-small">▶</button>
                    <button type="button" id="ksgc-clear-page-btn" class="button button-small ksgc-btn-danger" title="<?php esc_attr_e( 'Effacer tous les champs de cette page', 'kafestudio-pdf-gift-cards' ); ?>">🗑</button>
                </div>
                <div id="ksgc-pages-warning" style="display:none;font-size:11px;color:#d63638;margin-top:5px;line-height:1.4;"></div>
            </div>
        </div>

        <!-- ── CANVAS : Aperçu PDF ── -->
        <div class="ksgc-canvas-wrap">
            <div class="ksgc-canvas-toolbar">
                <span class="ksgc-canvas-hint">
                    <?php esc_html_e( 'Glissez un champ · Cliquez pour sélectionner · Tirez les coins pour redimensionner', 'kafestudio-pdf-gift-cards' ); ?>
                </span>
                <div class="ksgc-zoom-controls">
                    <button type="button" id="ksgc-zoom-out" class="button button-small">−</button>
                    <span id="ksgc-zoom-label">100%</span>
                    <button type="button" id="ksgc-zoom-in" class="button button-small">+</button>
                    <button type="button" id="ksgc-zoom-reset" class="button button-small" title="Reset">↺</button>
                </div>
            </div>
            <div class="ksgc-canvas-container">
                <?php if ( empty( $pdf_url ) ) : ?>
                    <div class="ksgc-canvas-placeholder" id="ksgc-canvas-placeholder">
                        <div>
                            <p style="font-size:48px;margin:0;">📄</p>
                            <p><?php esc_html_e( "Uploadez un PDF pour commencer à placer des champs.", 'kafestudio-pdf-gift-cards' ); ?></p>
                            <button type="button" id="ksgc-upload-btn-center" class="button button-primary">
                                📎 <?php esc_html_e( 'Uploader un PDF', 'kafestudio-pdf-gift-cards' ); ?>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
                <div id="ksgc-canvas-drop-zone" class="ksgc-drop-zone" <?php echo empty( $pdf_url ) ? 'style="display:none;"' : ''; ?>>
                    <canvas id="ksgc-fabric-canvas"></canvas>
                    <div class="ksgc-drop-hint" id="ksgc-drop-hint"><?php esc_html_e( 'Déposez le champ ici', 'kafestudio-pdf-gift-cards' ); ?></div>
                </div>
            </div>
        </div>

        <!-- ── PANEL DROIT : Propriétés ── -->
        <div class="ksgc-props-panel">
            <div class="ksgc-sidebar-head"><?php esc_html_e( 'Propriétés', 'kafestudio-pdf-gift-cards' ); ?></div>
            <div class="ksgc-props-content" id="ksgc-props-content">
                <div class="ksgc-props-empty">
                    <?php esc_html_e( 'Cliquez sur un champ pour modifier ses propriétés.', 'kafestudio-pdf-gift-cards' ); ?>
                </div>
            </div>
        </div>

    </div><!-- /ksgc-editor-layout -->

</div>

<!-- ── Template propriétés : Texte ── -->
<script type="text/html" id="tmpl-ksgc-text-props">
    <div class="ksgc-prop-field-header">
        <span class="ksgc-prop-icon">{{icon}}</span>
        <strong>{{label}}</strong>
        <span class="ksgc-prop-type"><?php esc_html_e( 'Texte', 'kafestudio-pdf-gift-cards' ); ?></span>
    </div>
    <div class="ksgc-prop-row">
        <label><?php esc_html_e( 'Police', 'kafestudio-pdf-gift-cards' ); ?></label>
        <select data-prop="font">
            <option value="helvetica">Helvetica</option>
            <option value="times">Times New Roman</option>
            <option value="courier">Courier</option>
        </select>
    </div>
    <div class="ksgc-prop-row ksgc-prop-row-inline">
        <div>
            <label><?php esc_html_e( 'Taille', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="number" data-prop="size" min="6" max="72" value="12">
        </div>
        <div>
            <label><?php esc_html_e( 'Style', 'kafestudio-pdf-gift-cards' ); ?></label>
            <div class="ksgc-toggle-row">
                <button type="button" class="ksgc-toggle-btn" data-prop="bold" title="Gras"><strong>B</strong></button>
                <button type="button" class="ksgc-toggle-btn" data-prop="italic" title="Italique"><em>I</em></button>
            </div>
        </div>
    </div>
    <div class="ksgc-prop-row">
        <label><?php esc_html_e( 'Couleur', 'kafestudio-pdf-gift-cards' ); ?></label>
        <input type="color" data-prop="color" value="#1d2327">
    </div>
    <div class="ksgc-prop-row">
        <label><?php esc_html_e( 'Alignement', 'kafestudio-pdf-gift-cards' ); ?></label>
        <div class="ksgc-align-btns">
            <button type="button" class="ksgc-align-btn" data-prop="align" data-val="L">◀</button>
            <button type="button" class="ksgc-align-btn active" data-prop="align" data-val="C">≡</button>
            <button type="button" class="ksgc-align-btn" data-prop="align" data-val="R">▶</button>
        </div>
    </div>
    <div class="ksgc-prop-row">
        <label><?php esc_html_e( 'Valeur par défaut (si vide)', 'kafestudio-pdf-gift-cards' ); ?></label>
        <input type="text" data-prop="default_value" placeholder="—">
    </div>
    <hr>
    <div class="ksgc-prop-row ksgc-prop-row-inline">
        <div>
            <label><?php esc_html_e( 'Largeur (%)', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="number" data-prop="width_pct" min="1" max="100" value="35">
        </div>
        <div>
            <label><?php esc_html_e( 'Hauteur (%)', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="number" data-prop="height_pct" min="1" max="100" value="5">
        </div>
    </div>
    <hr>
    <button type="button" class="button ksgc-delete-field-btn">🗑 <?php esc_html_e( 'Supprimer ce champ', 'kafestudio-pdf-gift-cards' ); ?></button>
</script>

<!-- ── Template propriétés : Image ── -->
<script type="text/html" id="tmpl-ksgc-image-props">
    <div class="ksgc-prop-field-header">
        <span class="ksgc-prop-icon">{{icon}}</span>
        <strong>{{label}}</strong>
        <span class="ksgc-prop-type"><?php esc_html_e( 'Image', 'kafestudio-pdf-gift-cards' ); ?></span>
    </div>
    <div class="ksgc-prop-row ksgc-prop-row-inline">
        <div>
            <label><?php esc_html_e( 'Largeur (%)', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="number" data-prop="width_pct" min="1" max="100" value="30">
        </div>
        <div>
            <label><?php esc_html_e( 'Hauteur (%)', 'kafestudio-pdf-gift-cards' ); ?></label>
            <input type="number" data-prop="height_pct" min="1" max="100" value="15">
        </div>
    </div>
    <p class="description" style="font-size:11px;color:#646970;margin-top:4px;">
        <?php esc_html_e( 'Vous pouvez aussi tirer les coins sur le canvas pour redimensionner.', 'kafestudio-pdf-gift-cards' ); ?>
    </p>
    <hr>
    <button type="button" class="button ksgc-delete-field-btn">🗑 <?php esc_html_e( 'Supprimer ce champ', 'kafestudio-pdf-gift-cards' ); ?></button>
</script>

<!-- ── Modal Aperçu PDF ── -->
<div id="ksgc-preview-modal" class="ksgc-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="ksgc-modal-title">
    <div class="ksgc-modal-overlay"></div>
    <div class="ksgc-modal-box">
        <div class="ksgc-modal-header">
            <h3 id="ksgc-modal-title">🔍 <?php esc_html_e( 'Aperçu PDF — Sélectionner un produit', 'kafestudio-pdf-gift-cards' ); ?></h3>
            <button type="button" class="ksgc-modal-close" aria-label="<?php esc_attr_e( 'Fermer', 'kafestudio-pdf-gift-cards' ); ?>">✕</button>
        </div>
        <div class="ksgc-modal-body">
            <p class="ksgc-modal-hint"><?php esc_html_e( "Choisissez un produit — ses données réelles remplaceront les champs dans l'aperçu.", 'kafestudio-pdf-gift-cards' ); ?></p>
            <input type="text" id="ksgc-product-search" placeholder="<?php esc_attr_e( 'Rechercher un produit...', 'kafestudio-pdf-gift-cards' ); ?>" class="regular-text">
            <div id="ksgc-product-list" class="ksgc-product-list">
                <p class="ksgc-loading"><?php esc_html_e( 'Chargement...', 'kafestudio-pdf-gift-cards' ); ?></p>
            </div>
        </div>
        <div class="ksgc-modal-footer">
            <div class="ksgc-preview-result" id="ksgc-preview-result" style="display:none;">
                <a href="#" id="ksgc-preview-link" target="_blank" class="button button-secondary">
                    📄 <?php esc_html_e( 'Ouvrir le PDF dans un nouvel onglet', 'kafestudio-pdf-gift-cards' ); ?>
                </a>
            </div>
            <button type="button" id="ksgc-gen-preview-btn" class="button button-primary" disabled>
                🔍 <?php esc_html_e( "Générer l'aperçu", 'kafestudio-pdf-gift-cards' ); ?>
            </button>
            <span id="ksgc-preview-status" class="ksgc-save-status"></span>
        </div>
    </div>
</div>

<?php
// Injecter les données du template dans window.KSGC_EDITOR avant l'impression des scripts footer.
// wp_add_inline_script() doit être appelé depuis la vue (rendue AVANT wp_print_footer_scripts).
wp_add_inline_script(
    'ksgc-editor',
    'window.KSGC_EDITOR = ' . wp_json_encode( [
        'templateId'    => (int) $template_id,
        'pdfUrl'        => $pdf_url,
        'pdfFileId'     => (int) $pdf_file_id,
        'fieldMappings' => json_decode( $field_mappings, true ) ?: new stdClass(),
    ] ) . ';',
    'before'
);
?>
