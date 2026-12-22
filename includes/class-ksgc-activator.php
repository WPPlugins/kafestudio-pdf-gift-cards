<?php
defined( 'ABSPATH' ) || exit;

class KSGC_Activator {

    const DB_VERSION = '1.5';

    public static function activate(): void {
        self::install_schema();
        self::set_default_options();
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        // Sans cela, la tâche de purge reste planifiée après la désactivation et
        // WP-Cron la déclenche dans le vide à chaque échéance.
        wp_clear_scheduled_hook( 'ksgc_cleanup_expired_pdfs' );
        flush_rewrite_rules();
    }

    /**
     * @return string[] Erreurs SQL rencontrées (vide si tout s'est bien passé).
     */
    private static function create_tables(): array {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        // NOTE : ne JAMAIS mettre de DEFAULT sur une colonne TEXT/LONGTEXT.
        // MySQL rejette la table entière (erreur 1101) — seul MariaDB 10.2.1+ l'accepte.
        // NOTE : unit_key (« ligne-unité ») vaut NULL pour les cartes d'avant la
        // 1.3.1 : plusieurs NULL sont permis dans un index unique, l'ajout de
        // l'index ne peut donc pas échouer sur des données existantes.
        // NOTE : dbDelta() exige "CREATE TABLE" sans "IF NOT EXISTS" (il extrait le nom
        // de la table par regex) et deux espaces après PRIMARY KEY.
        $sql_templates = "CREATE TABLE {$wpdb->prefix}ksgc_templates (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            pdf_file_id bigint(20) unsigned NOT NULL DEFAULT 0,
            expiry_months int(11) NOT NULL DEFAULT 12,
            expiry_mode varchar(20) NOT NULL DEFAULT 'months',
            expiry_years int(11) NOT NULL DEFAULT 3,
            trigger_status varchar(50) NOT NULL DEFAULT 'processing',
            field_mappings longtext NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY pdf_file_id (pdf_file_id)
        ) $charset;";

        $sql_associations = "CREATE TABLE {$wpdb->prefix}ksgc_associations (
            product_id bigint(20) unsigned NOT NULL,
            template_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (product_id),
            KEY template_id (template_id)
        ) $charset;";

        $sql_generated = "CREATE TABLE {$wpdb->prefix}ksgc_generated (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            order_item_id bigint(20) unsigned NOT NULL,
            template_id bigint(20) unsigned NOT NULL,
            voucher_code varchar(32) NOT NULL,
            pdf_path varchar(1000) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'generated',
            amount decimal(19,4) DEFAULT NULL,
            currency varchar(3) NOT NULL DEFAULT '',
            expires_at date DEFAULT NULL,
            coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
            unit_key varchar(40) DEFAULT NULL,
            generated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY order_item_id (order_item_id),
            KEY coupon_id (coupon_id),
            KEY generated_at (generated_at),
            UNIQUE KEY unit_key (unit_key),
            UNIQUE KEY voucher_code (voucher_code)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // On relève l'erreur après chaque dbDelta() : une requête suivante qui
        // réussit remettrait $wpdb->last_error à vide.
        $errors = [];
        foreach ( [ $sql_templates, $sql_associations, $sql_generated ] as $sql ) {
            $wpdb->last_error = '';
            dbDelta( $sql );
            if ( $wpdb->last_error ) {
                $errors[] = $wpdb->last_error;
            }
        }

        return $errors;
    }

    /**
     * Liste des tables du plugin.
     */
    public static function table_names(): array {
        global $wpdb;
        return [
            $wpdb->prefix . 'ksgc_templates',
            $wpdb->prefix . 'ksgc_associations',
            $wpdb->prefix . 'ksgc_generated',
        ];
    }

    /**
     * Retourne les tables du plugin absentes de la base.
     */
    public static function missing_tables(): array {
        global $wpdb;

        $missing = [];
        foreach ( self::table_names() as $table ) {
            $found = $wpdb->get_var(
                $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) )
            );
            if ( $found !== $table ) {
                $missing[] = $table;
            }
        }
        return $missing;
    }

    private static function has_unit_column(): bool {
        global $wpdb;
        return (bool) $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->prefix}ksgc_generated LIKE 'unit_key'" );
    }

    private static function set_default_options(): void {
        $defaults = [
            'delete_after_days'  => 365,
            'beneficiary_label'  => '',
            'message_label'      => '',
            'message_max_chars'  => 150,
            'voucher_prefix'     => KSGC_Voucher::DEFAULT_PREFIX,
            'create_coupons'     => false,
        ];

        if ( ! get_option( 'ksgc_settings' ) ) {
            update_option( 'ksgc_settings', $defaults );
        }
    }

    /**
     * Crée/met à jour les tables et n'enregistre la version du schéma QUE si les
     * tables existent réellement ensuite. Sinon on garde l'ancienne version pour
     * qu'une nouvelle tentative ait lieu, et on mémorise l'erreur SQL pour le support.
     */
    private static function install_schema(): bool {
        $errors  = self::create_tables();
        $missing = self::missing_tables();

        // Sans la colonne unit_key, aucune carte ne pourrait être enregistrée :
        // on réessaiera au lieu de marquer le schéma à jour.
        if ( empty( $missing ) && ! self::has_unit_column() ) {
            $missing = [ $GLOBALS['wpdb']->prefix . 'ksgc_generated.unit_key' ];
        }

        if ( empty( $missing ) ) {
            update_option( 'ksgc_db_version', self::DB_VERSION );
            delete_option( 'ksgc_db_error' );
            return true;
        }

        update_option( 'ksgc_db_error', [
            'tables' => $missing,
            'error'  => implode( ' | ', $errors ),
            'time'   => current_time( 'mysql' ),
        ] );
        return false;
    }

    /**
     * Réglages ajoutés après coup, pour les sites déjà installés.
     *
     * 1.3.0 : les codes commençaient toujours par « BSPA- ». Le préfixe devient
     * un réglage ; un site existant garde « BSPA » pour que ses nouvelles cartes
     * ressemblent aux précédentes.
     */
    private static function migrate_settings( string $installed ): void {
        $settings = get_option( 'ksgc_settings' );
        if ( ! is_array( $settings ) || $installed === '' ) {
            return;
        }

        if ( version_compare( $installed, '1.4', '<' ) && ! isset( $settings['voucher_prefix'] ) ) {
            $settings['voucher_prefix'] = 'BSPA';
            update_option( 'ksgc_settings', $settings );
        }
    }

    /**
     * Vérifie et migre la BDD si nécessaire (appelé sur plugins_loaded).
     */
    public static function maybe_upgrade(): void {
        $installed = get_option( 'ksgc_db_version' );
        if ( $installed === self::DB_VERSION ) {
            return;
        }

        self::migrate_settings( (string) $installed );

        // Tant que la création échoue, on ne réessaie qu'une fois toutes les 5 min
        // pour ne pas marteler la base à chaque requête.
        if ( get_transient( 'ksgc_db_upgrade_lock' ) ) {
            return;
        }
        set_transient( 'ksgc_db_upgrade_lock', 1, 5 * MINUTE_IN_SECONDS );

        if ( self::install_schema() ) {
            delete_transient( 'ksgc_db_upgrade_lock' );
        }
    }
}
