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
     * All users can create unlimited templates.
     */
    public static function can_add_template(): bool {
        return true;
    }

    /**
     * Are image fields (logo, product photo, QR code) available?
     * Available to all users.
     */
    public static function can_use_image_fields(): bool {
        return true;
    }

    /**
     * Is the plugin language selector available?
     * Available to all users.
     */
    public static function can_change_language(): bool {
        return true;
    }

    /**
     * URL of the upgrade / pricing page.
     */
    public static function upgrade_url(): string {
        if ( function_exists( 'ksgc_fs' ) && ksgc_fs() !== null ) {
            return ksgc_fs()->get_upgrade_url();
        }
        return 'https://kafestudio.fr';
    }
}
