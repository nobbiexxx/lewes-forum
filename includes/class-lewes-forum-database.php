<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Lewes_Forum_Database {
    public static function legacy_table(): string {
        global $wpdb;
        // The legacy table is deliberately kept separate from wp_posts.
        return $wpdb->prefix . 'forum';
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $users = $wpdb->prefix . 'lewes_forum_users';
        $posts = $wpdb->prefix . 'lewes_forum_posts';
        $reports = $wpdb->prefix . 'lewes_forum_reports';
        $votes = $wpdb->prefix . 'lewes_forum_votes';
        $moderation = $wpdb->prefix . 'lewes_forum_moderation';

        dbDelta("CREATE TABLE {$users} (
            user_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            username varchar(50) NOT NULL,
            email varchar(190) NOT NULL,
            password_hash varchar(255) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            email_verified_at datetime NULL,
            last_login_at datetime NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (user_id),
            UNIQUE KEY username (username),
            UNIQUE KEY email (email),
            KEY status (status)
        ) {$charset};");

        // New posts live in a forum-owned table. Legacy rows are read-only and
        // are never copied into or mixed with the WordPress wp_posts table.
        // legacy_thread_id links a new reply to an archived thread where needed.
        dbDelta("CREATE TABLE {$posts} (
            post_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            thread_type varchar(12) NOT NULL DEFAULT 'native',
            thread_id bigint(20) unsigned NOT NULL DEFAULT 0,
            parent_post_id bigint(20) unsigned NULL,
            legacy_parent_id bigint(20) unsigned NULL,
            legacy_thread_id bigint(20) unsigned NULL,
            forum_user_id bigint(20) unsigned NOT NULL,
            subject varchar(190) NOT NULL DEFAULT '',
            body longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'published',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            deleted_at datetime NULL,
            PRIMARY KEY  (post_id),
            KEY thread_lookup (thread_type, thread_id, status, created_at),
            KEY legacy_thread (legacy_thread_id, status, created_at),
            KEY parent_post (parent_post_id),
            KEY forum_user (forum_user_id),
            KEY status (status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$reports} (
            report_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_type varchar(12) NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            reporter_user_id bigint(20) unsigned NULL,
            reason varchar(40) NOT NULL,
            details text NULL,
            status varchar(20) NOT NULL DEFAULT 'open',
            created_at datetime NOT NULL,
            resolved_at datetime NULL,
            resolved_by bigint(20) unsigned NULL,
            PRIMARY KEY  (report_id),
            KEY report_status (status, created_at),
            KEY reported_post (post_type, post_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$votes} (
            vote_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_type varchar(12) NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            voter_key char(64) NOT NULL,
            vote tinyint NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (vote_id),
            UNIQUE KEY one_vote_per_voter (post_type, post_id, voter_key),
            KEY post_votes (post_type, post_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$moderation} (
            moderation_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_type varchar(12) NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            action varchar(30) NOT NULL,
            moderator_user_id bigint(20) unsigned NOT NULL,
            note text NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (moderation_id),
            KEY moderated_post (post_type, post_id),
            KEY moderator (moderator_user_id, created_at)
        ) {$charset};");

        update_option('lewes_forum_db_version', LEWES_FORUM_VERSION, false);
    }

    public static function legacy_table_exists(): bool {
        global $wpdb;
        $table = self::legacy_table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    public static function legacy_integrity(): array {
        global $wpdb;
        $table = self::legacy_table();
        if (!self::legacy_table_exists()) {
            return ['available' => false, 'message' => 'Legacy forum table not found: ' . $table];
        }

        // Missing references are reported, never repaired or deleted here.
        $orphan_origins = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} child
             LEFT JOIN {$table} parent ON parent.ID = child.originID
             WHERE child.originID IS NOT NULL AND child.originID <> 0
               AND parent.ID IS NULL"
        );
        $orphan_previous = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} child
             LEFT JOIN {$table} previous_post ON previous_post.ID = child.PrevRef
             WHERE child.PrevRef IS NOT NULL AND child.PrevRef <> 0
               AND previous_post.ID IS NULL"
        );
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");

        return [
            'available' => true,
            'table' => $table,
            'total_posts' => $total,
            'orphan_origins' => $orphan_origins,
            'orphan_previous' => $orphan_previous,
        ];
    }
}
