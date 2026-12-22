<?php
defined( 'ABSPATH' ) || exit;

/**
 * Couche d'accès aux données — toutes les requêtes SQL passent ici.
 */
class KSGC_Database {

    // ── Templates ─────────────────────────────────────────────────────────────

    public static function get_templates(): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT t.*, COUNT(a.product_id) AS product_count
             FROM {$wpdb->prefix}ksgc_templates t
             LEFT JOIN {$wpdb->prefix}ksgc_associations a ON a.template_id = t.id
             GROUP BY t.id
             ORDER BY t.created_at DESC"
        );
        return $rows ?: [];
    }

    public static function get_template( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}ksgc_templates WHERE id = %d",
                $id
            )
        ) ?: null;
    }

    public static function save_template( array $data ): int|false {
        global $wpdb;

        $data['updated_at'] = current_time( 'mysql' );

        // La colonne est NOT NULL sans valeur par défaut SQL (MySQL interdit
        // DEFAULT sur LONGTEXT) : on garantit la valeur côté PHP.
        if ( ! isset( $data['field_mappings'] ) || $data['field_mappings'] === '' ) {
            $data['field_mappings'] = '{}';
        }

        if ( ! empty( $data['id'] ) ) {
            $id = absint( $data['id'] );
            unset( $data['id'] );
            $result = $wpdb->update( $wpdb->prefix . 'ksgc_templates', $data, [ 'id' => $id ] );
            return $result !== false ? $id : false;
        }

        $data['created_at'] = current_time( 'mysql' );
        $result = $wpdb->insert( $wpdb->prefix . 'ksgc_templates', $data );
        return $result ? (int) $wpdb->insert_id : false;
    }

    public static function delete_template( int $id ): bool {
        global $wpdb;
        // Supprimer d'abord les associations
        $wpdb->delete( $wpdb->prefix . 'ksgc_associations', [ 'template_id' => $id ] );
        self::$associations = null;
        return (bool) $wpdb->delete( $wpdb->prefix . 'ksgc_templates', [ 'id' => $id ] );
    }

    // ── Associations ──────────────────────────────────────────────────────────

    /** Associations de la requête en cours : les listes de produits en lisent des dizaines. */
    private static ?array $associations = null;

    /**
     * Retourne l'ID du template associé à un produit, ou null.
     */
    public static function get_association( int $product_id ): ?int {
        self::$associations ??= self::get_all_associations();
        return self::$associations[ $product_id ] ?? null;
    }

    /**
     * Retourne toutes les associations [product_id => template_id].
     */
    public static function get_all_associations(): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT product_id, template_id FROM {$wpdb->prefix}ksgc_associations"
        );
        $map = [];
        foreach ( $rows as $row ) {
            $map[ (int) $row->product_id ] = (int) $row->template_id;
        }
        return $map;
    }

    /**
     * Sauvegarde en masse les associations [product_id => template_id|0].
     * template_id = 0 signifie "supprimer l'association".
     */
    public static function save_associations( array $associations ): void {
        global $wpdb;
        self::$associations = null;

        foreach ( $associations as $product_id => $template_id ) {
            $product_id  = absint( $product_id );
            $template_id = absint( $template_id );

            if ( $template_id === 0 ) {
                $wpdb->delete( $wpdb->prefix . 'ksgc_associations', [ 'product_id' => $product_id ] );
            } else {
                $wpdb->replace(
                    $wpdb->prefix . 'ksgc_associations',
                    [
                        'product_id'  => $product_id,
                        'template_id' => $template_id,
                    ]
                );
            }
        }
    }

    // ── PDFs Générés ──────────────────────────────────────────────────────────

    public static function save_generated( array $data ): int|false {
        global $wpdb;
        $data['generated_at'] = current_time( 'mysql' );
        // Deux requêtes simultanées peuvent viser la même unité : l'index unique
        // refuse la seconde, sans trace dans le journal d'erreurs.
        $quiet  = $wpdb->suppress_errors( true );
        $result = $wpdb->insert( $wpdb->prefix . 'ksgc_generated', $data );
        $wpdb->suppress_errors( $quiet );
        return $result ? (int) $wpdb->insert_id : false;
    }

    public static function get_generated( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}ksgc_generated WHERE id = %d",
                $id
            )
        ) ?: null;
    }

    public static function get_generated_for_order( int $order_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT g.*, t.name AS template_name
                 FROM {$wpdb->prefix}ksgc_generated g
                 LEFT JOIN {$wpdb->prefix}ksgc_templates t ON t.id = g.template_id
                 WHERE g.order_id = %d
                 ORDER BY g.generated_at DESC, g.id DESC",
                $order_id
            )
        ) ?: [];
    }

    /**
     * Cartes d'une ligne de commande, de la plus ancienne à la plus récente.
     *
     * @return object[]
     */
    public static function get_generated_for_order_item( int $order_item_id ): array {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}ksgc_generated WHERE order_item_id = %d ORDER BY id ASC",
                $order_item_id
            )
        ) ?: [];
    }

    public static function update_generated( int $id, array $data ): bool {
        global $wpdb;
        return $wpdb->update( $wpdb->prefix . 'ksgc_generated', $data, [ 'id' => $id ] ) !== false;
    }

    /**
     * Cartes pour l'écran « Cartes cadeaux », les plus récentes d'abord.
     *
     * @param string $search Code (partiel) ou numéro de commande (« 123 » ou « #123 »).
     */
    public static function get_cards( string $search, int $per_page, int $offset ): array {
        global $wpdb;
        $search = trim( $search );

        if ( $search === '' ) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}ksgc_generated ORDER BY generated_at DESC, id DESC LIMIT %d OFFSET %d",
                    $per_page,
                    $offset
                )
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}ksgc_generated WHERE voucher_code LIKE %s OR order_id = %d ORDER BY generated_at DESC, id DESC LIMIT %d OFFSET %d",
                    '%' . $wpdb->esc_like( $search ) . '%',
                    self::search_order_id( $search ),
                    $per_page,
                    $offset
                )
            );
        }

        return $rows ?: [];
    }

    /** Date de la première carte émise, null s'il n'y en a aucune. */
    public static function first_card_date(): ?string {
        global $wpdb;
        return $wpdb->get_var( "SELECT MIN(generated_at) FROM {$wpdb->prefix}ksgc_generated" ) ?: null;
    }

    public static function count_cards( string $search ): int {
        global $wpdb;
        $search = trim( $search );

        if ( $search === '' ) {
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ksgc_generated" );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}ksgc_generated WHERE voucher_code LIKE %s OR order_id = %d",
                '%' . $wpdb->esc_like( $search ) . '%',
                self::search_order_id( $search )
            )
        );
    }

    /**
     * Numéro de commande cherché, 0 si la recherche n'en est pas un.
     */
    private static function search_order_id( string $search ): int {
        $number = ltrim( $search, '#' );
        return ctype_digit( $number ) ? (int) $number : 0;
    }

    /**
     * Supprimer les PDFs expirés (RGPD) — appelé par WP-Cron.
     *
     * Seul le fichier PDF (nom, message…) est supprimé. La ligne reste : son code,
     * sa valeur et son coupon doivent rester consultables tant que la carte est
     * valable, et elle ne contient pas de donnée personnelle.
     *
     * Le PDF d'une carte encore valable est gardé : l'acheteur doit pouvoir la
     * télécharger à nouveau tant qu'elle peut servir.
     */
    public static function delete_expired( int $days ): void {
        global $wpdb;

        $before = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
        $stop   = time() + 20;

        do {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, pdf_path FROM {$wpdb->prefix}ksgc_generated
                     WHERE generated_at < %s AND pdf_path <> ''
                       AND ( status = 'cancelled' OR expires_at IS NULL OR expires_at < %s )
                     LIMIT 200",
                    $before,
                    wp_date( 'Y-m-d' )
                )
            ) ?: [];

            foreach ( $rows as $row ) {
                wp_delete_file( $row->pdf_path );
                if ( ! self::update_generated( (int) $row->id, [ 'pdf_path' => '' ] ) ) return;
            }
        } while ( count( $rows ) === 200 && time() < $stop );
    }
}
