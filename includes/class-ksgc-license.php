<?php
/**
 * KSGC_License — Feature gate helper.
 * Centralises all Free vs Pro access checks.
 */
defined( 'ABSPATH' ) || exit;

class KSGC_License {

    /** Maximum number of templates on the Free plan. */
    const FREE_TEMPLATE_LIMIT = 1;

    /**
     * Is the current site running the Pro (paid) version?
     */
    public static function is_pro(): bool {
        if ( function_exists( 'ksgc_fs' ) && ksgc_fs() !== null ) {
            return ksgc_fs()->can_use_premium_code();
        }
        return false;
    }

    /**
     * Can the user create a new template?
     *
     * Free is capped at FREE_TEMPLATE_LIMIT. The check is on creation only:
     * a site that already holds more templates (created while the cap was not
     * enforced) keeps every one of them, and they keep generating cards.
     */
    public static function can_add_template(): bool {
        if ( self::is_pro() ) {
            return true;
        }
        return count( KSGC_Database::get_templates() ) < self::FREE_TEMPLATE_LIMIT;
    }

    /**
     * Are image fields (logo, product photo, QR code) available?
     *
     * Pro only. Gates the editor, not the renderer: image fields already
     * placed on a template keep being drawn on the generated PDF, so no
     * existing gift card silently loses its logo or QR code.
     */
    public static function can_use_image_fields(): bool {
        return self::is_pro();
    }

    /**
     * Can the plugin interface be forced to a language other than WordPress's?
     *
     * Pro only. Free still follows the WordPress locale, so the admin stays
     * translated in all five bundled languages — what is paid for is pinning
     * the plugin to a language that differs from the site's.
     */
    public static function can_change_language(): bool {
        return self::is_pro();
    }

    /** Freemius product / plan used by the hosted checkout (see FS_CONFIG on the website). */
    const FS_PRODUCT_ID = '29638';
    const FS_PLAN_ID    = '48758';

    /**
     * URL of the upgrade / pricing page.
     *
     * With the SDK present (Pro package) the in-dashboard upgrade flow is used.
     * Without it — the WordPress.org build strips freemius/ — fall back to the
     * hosted Freemius checkout, which starts the 14-day trial with no card.
     * This used to point at the agency home page, where there is no way to
     * subscribe at all.
     */
    public static function upgrade_url(): string {
        if ( function_exists( 'ksgc_fs' ) && ksgc_fs() !== null ) {
            return ksgc_fs()->get_upgrade_url();
        }

        return sprintf(
            'https://checkout.freemius.com/mode/page/plugin/%s/plan/%s/?licenses=1&billing_cycle=annual&trial=free',
            self::FS_PRODUCT_ID,
            self::FS_PLAN_ID
        );
    }
}
