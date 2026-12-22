<?php
defined( 'ABSPATH' ) || exit;

$ksgc_checkout = 'https://checkout.freemius.com/mode/page/plugin/29638/plan/48758/?licenses=1&billing_cycle=annual';
?>
<div class="wrap ksgc-wrap ksgc-pro-page">
    <h1><?php esc_html_e( 'Upgrade to Pro', 'kafestudio-pdf-gift-cards' ); ?></h1>
    <hr class="wp-header-end">

    <div class="ksgc-pro-intro">
        <p><?php esc_html_e( 'The Pro version is a separate plugin package for shops that redeem their cards at the counter as well as online.', 'kafestudio-pdf-gift-cards' ); ?></p>
        <p class="ksgc-pro-buttons">
            <a class="button button-primary button-hero" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $ksgc_checkout . '&trial=free' ); ?>">
                <?php esc_html_e( 'Try Pro free for 14 days', 'kafestudio-pdf-gift-cards' ); ?>
            </a>
            <a class="button button-hero" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $ksgc_checkout ); ?>">
                <?php esc_html_e( 'Buy Pro', 'kafestudio-pdf-gift-cards' ); ?>
            </a>
        </p>
        <p class="description"><?php esc_html_e( 'No payment card is needed for the trial. Your templates, cards and settings are kept.', 'kafestudio-pdf-gift-cards' ); ?></p>
    </div>

    <div class="ksgc-pro-feature">
        <img src="<?php echo esc_url( KSGC_PLUGIN_URL . 'admin/img/pro-scan.webp' ); ?>" width="300" height="556" loading="lazy" alt="<?php esc_attr_e( 'Page of a gift card on a phone: remaining balance, amount to deduct and history', 'kafestudio-pdf-gift-cards' ); ?>">
        <div>
            <h2><?php esc_html_e( 'In your shop: scan, deduct, done', 'kafestudio-pdf-gift-cards' ); ?></h2>
            <ul class="ul-disc">
                <li><?php esc_html_e( 'A card can be spent in several goes, at the counter and online: what is left stays on it.', 'kafestudio-pdf-gift-cards' ); ?></li>
                <li><?php esc_html_e( 'Scan the QR code of the card with any phone to see its balance, then deduct an amount.', 'kafestudio-pdf-gift-cards' ); ?></li>
                <li><?php esc_html_e( 'Every use is recorded, with its date and who made it.', 'kafestudio-pdf-gift-cards' ); ?></li>
                <li><?php esc_html_e( 'A “Gift card team” role for your staff, with no access to the administration.', 'kafestudio-pdf-gift-cards' ); ?></li>
            </ul>
        </div>
    </div>

    <div class="ksgc-pro-feature">
        <img src="<?php echo esc_url( KSGC_PLUGIN_URL . 'admin/img/pro-product.webp' ); ?>" width="300" height="827" loading="lazy" alt="<?php esc_attr_e( 'Product page of a gift card: amount, recipient, message and sending date', 'kafestudio-pdf-gift-cards' ); ?>">
        <div>
            <h2><?php esc_html_e( 'On your site: a gift for the right person, on the right day', 'kafestudio-pdf-gift-cards' ); ?></h2>
            <ul class="ul-disc">
                <li><?php esc_html_e( 'The buyer chooses the amount, between the limits you set.', 'kafestudio-pdf-gift-cards' ); ?></li>
                <li><?php esc_html_e( 'The card is emailed to the recipient on the chosen date, a birthday for example.', 'kafestudio-pdf-gift-cards' ); ?></li>
                <li><?php esc_html_e( 'A reminder can leave before a card expires, if something is left on it.', 'kafestudio-pdf-gift-cards' ); ?></li>
            </ul>
        </div>
    </div>

    <div class="ksgc-settings-card">
        <h2><?php esc_html_e( 'Also in Pro', 'kafestudio-pdf-gift-cards' ); ?></h2>
        <ul class="ul-disc">
            <li><?php esc_html_e( 'unlimited templates (the free version has one)', 'kafestudio-pdf-gift-cards' ); ?></li>
            <li><?php esc_html_e( 'image fields in the editor: site logo, product photo and QR code of the card', 'kafestudio-pdf-gift-cards' ); ?></li>
            <li><?php esc_html_e( 'a language for the plugin that differs from the language of the site', 'kafestudio-pdf-gift-cards' ); ?></li>
            <li><?php esc_html_e( 'priority email support', 'kafestudio-pdf-gift-cards' ); ?></li>
        </ul>
    </div>

    <div class="ksgc-settings-card">
        <h2><?php esc_html_e( 'Prices', 'kafestudio-pdf-gift-cards' ); ?></h2>
        <table class="widefat striped ksgc-pro-prices">
            <tbody>
                <tr><th scope="row"><?php esc_html_e( 'One site, per year', 'kafestudio-pdf-gift-cards' ); ?></th><td>$49</td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Three sites, per year', 'kafestudio-pdf-gift-cards' ); ?></th><td>$89</td></tr>
                <tr><th scope="row"><?php esc_html_e( 'Unlimited sites, per year', 'kafestudio-pdf-gift-cards' ); ?></th><td>$149</td></tr>
                <tr><th scope="row"><?php esc_html_e( 'One site, paid once', 'kafestudio-pdf-gift-cards' ); ?></th><td>$99</td></tr>
            </tbody>
        </table>
        <p class="description"><?php esc_html_e( 'Prices before tax. The payment page is hosted by Freemius, our reseller; the price it shows is the one that applies.', 'kafestudio-pdf-gift-cards' ); ?></p>
    </div>
</div>
