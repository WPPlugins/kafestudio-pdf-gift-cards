<?php
defined( 'ABSPATH' ) || exit;

$settings = get_option( 'ksgc_settings', [] );
$s = wp_parse_args( $settings, [
    'delete_after_days' => 365,
    'separate_email'    => false,
    'message_max_chars' => 150,
    'delivery_date_enabled' => false,
    'expiry_from_delivery'  => true,
    'voucher_prefix'        => KSGC_Voucher::DEFAULT_PREFIX,
    'create_coupons'        => false,
    'plugin_language'   => '',
] );
foreach ( [ 'beneficiary_label', 'message_label', 'delivery_date_label' ] as $ksgc_label_key ) {
    $s[ $ksgc_label_key ] = KSGC_WooCommerce::field_label( $ksgc_label_key );
}
?>
<div class="wrap ksgc-wrap">
    <h1>⚙️ <?php esc_html_e( 'Réglages — PDF Gift Card', 'kafestudio-pdf-gift-cards' ); ?></h1>
    <hr class="wp-header-end">

    <div class="ksgc-settings-grid">

        <div class="ksgc-settings-card">
            <h2><?php esc_html_e( 'Champs front-office', 'kafestudio-pdf-gift-cards' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Label "Bénéficiaire"', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="text" id="ksgc-beneficiary-label" value="<?php echo esc_attr( $s['beneficiary_label'] ); ?>" class="regular-text">
                        <p class="description"><?php esc_html_e( "Libellé affiché sur la page produit.", 'kafestudio-pdf-gift-cards' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Label "Message"', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="text" id="ksgc-message-label" value="<?php echo esc_attr( $s['message_label'] ); ?>" class="regular-text">
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Limite du message', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="number" id="ksgc-message-max-chars" value="<?php echo esc_attr( $s['message_max_chars'] ); ?>" min="50" max="500" class="small-text">
                        <span><?php esc_html_e( 'caractères maximum', 'kafestudio-pdf-gift-cards' ); ?></span>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Date de remise', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="ksgc-delivery-date-enabled" <?php checked( $s['delivery_date_enabled'] ); ?>>
                            <?php esc_html_e( "Proposer à l'acheteur de choisir une date de remise du cadeau (facultative).", 'kafestudio-pdf-gift-cards' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( "Le PDF est toujours envoyé à l'acheteur juste après l'achat. La date choisie peut être placée sur la carte avec le champ « Date de remise ».", 'kafestudio-pdf-gift-cards' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Label "Date de remise"', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="text" id="ksgc-delivery-date-label" value="<?php echo esc_attr( $s['delivery_date_label'] ); ?>" class="regular-text">
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( "Calcul de l'expiration", 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="ksgc-expiry-from-delivery" <?php checked( $s['expiry_from_delivery'] ); ?>>
                            <?php esc_html_e( "Calculer la date d'expiration à partir de la date de remise, quand l'acheteur en a choisi une.", 'kafestudio-pdf-gift-cards' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( "Sans date de remise, la validité court à partir de la date d'achat, selon le réglage du template.", 'kafestudio-pdf-gift-cards' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="ksgc-settings-card">
            <h2><?php esc_html_e( 'Codes des cartes', 'kafestudio-pdf-gift-cards' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Préfixe des codes', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="text" id="ksgc-voucher-prefix" value="<?php echo esc_attr( $s['voucher_prefix'] ); ?>" maxlength="10" class="regular-text" style="text-transform:uppercase;">
                        <p class="description">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: example code */
                                    __( 'Lettres et chiffres, 10 au plus. Exemple de code : %s. Laissez vide pour des codes sans préfixe. Les cartes déjà émises gardent leur code.', 'kafestudio-pdf-gift-cards' ),
                                    ( KSGC_Voucher::prefix() !== '' ? KSGC_Voucher::prefix() . '-' : '' ) . 'K7M2-QX9P'
                                )
                            );
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Coupon WooCommerce', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="ksgc-create-coupons" <?php checked( $s['create_coupons'] ); ?>>
                            <?php esc_html_e( 'Créer un coupon WooCommerce pour chaque carte, pour que son code puisse être utilisé dans votre boutique en ligne.', 'kafestudio-pdf-gift-cards' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( "Réduction fixe sur le panier égale à la valeur de la carte, un seul usage, jusqu'à la date d'expiration de la carte. Le montant non dépensé lors de l'achat est perdu. Le coupon va à la corbeille si la commande est annulée ou remboursée.", 'kafestudio-pdf-gift-cards' ); ?></p>
                        <p class="description"><?php esc_html_e( "Si vos cartes s'utilisent aussi en boutique physique, vérifiez dans « Cartes cadeaux » qu'une carte n'a pas déjà servi en ligne avant de l'accepter.", 'kafestudio-pdf-gift-cards' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="ksgc-settings-card">
            <h2><?php esc_html_e( 'Email', 'kafestudio-pdf-gift-cards' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( "Email séparé pour la carte cadeau", 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="ksgc-separate-email" disabled
                                   <?php checked( $s['separate_email'] ); ?>>
                            <?php esc_html_e( "Envoyer un email dédié en plus de l'email de confirmation standard.", 'kafestudio-pdf-gift-cards' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( "Le PDF est joint à l'email WooCommerce standard (« En cours de traitement » ou « Terminée » selon le déclencheur du template).", 'kafestudio-pdf-gift-cards' ); ?></p>
                        <p class="description"><em><?php esc_html_e( "L'email dédié n'est pas encore disponible : cette option est désactivée pour l'instant.", 'kafestudio-pdf-gift-cards' ); ?></em></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="ksgc-settings-card">
            <h2><?php esc_html_e( 'RGPD — Suppression automatique', 'kafestudio-pdf-gift-cards' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Supprimer les PDFs après', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <input type="number" id="ksgc-delete-after-days" value="<?php echo esc_attr( $s['delete_after_days'] ); ?>" min="30" max="3650" class="small-text">
                        <span><?php esc_html_e( 'jours', 'kafestudio-pdf-gift-cards' ); ?></span>
                        <p class="description"><?php esc_html_e( 'Les fichiers PDF générés (contenant des données personnelles) seront supprimés automatiquement après cette durée. Mettez 0 pour désactiver.', 'kafestudio-pdf-gift-cards' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <div class="ksgc-settings-card">
            <h2>🌐 <?php esc_html_e( 'Langue du plugin', 'kafestudio-pdf-gift-cards' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Langue', 'kafestudio-pdf-gift-cards' ); ?></th>
                    <td>
                        <select id="ksgc-plugin-language" style="min-width:220px;"
                                <?php disabled( ! KSGC_License::can_change_language() ); ?>>
                            <option value="" <?php selected( $s['plugin_language'], '' ); ?>>
                                🌐 <?php esc_html_e( 'Automatique — suit la langue de WordPress', 'kafestudio-pdf-gift-cards' ); ?>
                            </option>
                            <option value="fr_FR" <?php selected( $s['plugin_language'], 'fr_FR' ); ?>>🇫🇷 Français</option>
                            <option value="en_US" <?php selected( $s['plugin_language'], 'en_US' ); ?>>🇬🇧 English</option>
                            <option value="de_DE" <?php selected( $s['plugin_language'], 'de_DE' ); ?>>🇩🇪 Deutsch</option>
                            <option value="es_ES" <?php selected( $s['plugin_language'], 'es_ES' ); ?>>🇪🇸 Español</option>
                            <option value="nl_NL" <?php selected( $s['plugin_language'], 'nl_NL' ); ?>>🇳🇱 Nederlands</option>
                        </select>
                        <p class="description">
                            <?php esc_html_e( "Langue utilisée pour l'interface de ce plugin. Si \"Automatique\", la langue de WordPress est utilisée.", 'kafestudio-pdf-gift-cards' ); ?>
                        </p>
                        <?php if ( ! KSGC_License::can_change_language() ) : ?>
                            <p class="description">
                                🔒
                                <?php esc_html_e( 'Le choix de la langue est réservé à la version Pro. La version gratuite suit la langue de WordPress.', 'kafestudio-pdf-gift-cards' ); ?>
                                <a href="<?php echo esc_url( KSGC_License::upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e( 'Voir la version Pro →', 'kafestudio-pdf-gift-cards' ); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </div>


        <?php
        // L'autoloader n'est chargé qu'à la génération d'un PDF : sans ce require,
        // class_exists() renvoie toujours false et le diagnostic signale à tort
        // des librairies manquantes.
        $ksgc_autoload = KSGC_PLUGIN_DIR . 'vendor/autoload.php';
        if ( file_exists( $ksgc_autoload ) ) {
            require_once $ksgc_autoload;
        }
        ?>
        <div class="ksgc-settings-card">
            <h2><?php esc_html_e( 'Informations système', 'kafestudio-pdf-gift-cards' ); ?></h2>
            <table class="widefat striped" style="width:auto;">
                <tbody>
                    <tr>
                        <th>Plugin version</th>
                        <td><?php echo esc_html( KSGC_VERSION ); ?></td>
                    </tr>
                    <tr>
                        <th>FPDI / tFPDF</th>
                        <td>
                            <?php if ( class_exists( 'setasign\Fpdi\Tfpdf\Fpdi' ) && class_exists( 'TTFontFile' ) ) : ?>
                                <span style="color:#00a32a;">✓ Installé</span>
                            <?php else : ?>
                                <span style="color:#d63638;">✗ Manquant</span>
                                — vérifiez que le dossier <code>vendor/</code> est présent
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>QR Code</th>
                        <td>
                            <?php if ( class_exists( 'chillerlan\\QRCode\\QRCode' ) ) : ?>
                                <span style="color:#00a32a;">✓ Installé</span>
                            <?php else : ?>
                                <span style="color:#d63638;">✗ Manquant</span>
                                — vérifiez que le dossier <code>vendor/</code> est présent
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Dossier uploads</th>
                        <td>
                            <?php
                            $dir = ksgc_upload_dir();
                            global $wp_filesystem;
                            WP_Filesystem();
                            echo $wp_filesystem->is_writable( $dir )
                                ? '<span style="color:#00a32a;">✓ Accessible</span> — ' . esc_html( $dir )
                                : '<span style="color:#d63638;">✗ Non accessible</span>';
                            ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

    </div><!-- /ksgc-settings-grid -->

    <p>
        <button type="button" id="ksgc-save-settings" class="button button-primary button-large">
            💾 <?php esc_html_e( 'Enregistrer les réglages', 'kafestudio-pdf-gift-cards' ); ?>
        </button>
        <span id="ksgc-settings-status" class="ksgc-save-status"></span>
    </p>
</div>
