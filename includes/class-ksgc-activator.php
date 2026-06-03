<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Activator {

    const DB_VERSION = '1.0';

    public static function activate(): void {
        self::create_tables();
        self::set_default_options();
        update_option( 'ksgc_db_version', self::DB_VERSION );
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        flush_rewrite_rules();
    }

    private static function create_tables(): void {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        $sql_templates = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ksgc_templates (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            pdf_file_id bigint(20) unsigned NOT NULL DEFAULT 0,
            expiry_months int(11) NOT NULL DEFAULT 12,
            trigger_status varchar(50) NOT NULL DEFAULT 'processing',
            field_mappings longtext NOT NULL DEFAULT '{}',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY pdf_file_id (pdf_file_id)
        ) $charset;";

        $sql_associations = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ksgc_associations (
            product_id bigint(20) unsigned NOT NULL,
            template_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY (product_id),
            KEY template_id (template_id)
        ) $charset;";

        $sql_generated = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}ksgc_generated (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            order_item_id bigint(20) unsigned NOT NULL,
            template_id bigint(20) unsigned NOT NULL,
            voucher_code varchar(32) NOT NULL,
            pdf_path varchar(1000) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'generated',
            generated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY order_item_id (order_item_id),
            UNIQUE KEY voucher_code (voucher_code)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql_templates );
        dbDelta( $sql_associations );
        dbDelta( $sql_generated );
    }

    private static function set_default_options(): void {
        $defaults = [
            'delete_after_days'  => 365,
            'separate_email'     => false,
            'beneficiary_label'  => 'Prénom du bénéficiaire',
            'message_label'      => 'Message personnalisé',
            'message_max_chars'  => 150,
        ];

        if ( ! get_option( 'ksgc_settings' ) ) {
            update_option( 'ksgc_settings', $defaults );
        }
    }

    /**
     * Vérifie et migre la BDD si nécessaire (appelé sur plugins_loaded).
     */
    public static function maybe_upgrade(): void {
        if ( get_option( 'ksgc_db_version' ) !== self::DB_VERSION ) {
            self::create_tables();
            update_option( 'ksgc_db_version', self::DB_VERSION );
        }
    }
}
