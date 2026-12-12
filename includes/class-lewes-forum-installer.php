<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum_Installer {
    public static function activate(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $users = $wpdb->prefix . 'lewes_forum_users';
        $post_state = $wpdb->prefix . 'lewes_forum_post_state';
        $posts = $wpdb->prefix . 'lewes_forum_posts';
        $reports = $wpdb->prefix . 'lewes_forum_reports';
        $moderation = $wpdb->prefix . 'lewes_forum_moderation';
        $votes = $wpdb->prefix . 'lewes_forum_votes';

        $sql = array();
        $sql[] = "CREATE TABLE {$users} (
            user_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            username varchar(50) NOT NULL,
            email varchar(190) NOT NULL,
            password_hash varchar(255) NOT NULL,
            account_status varchar(20) NOT NULL DEFAULT 'pending',
            email_verified_at datetime NULL,
            created_at datetime NOT NULL,
            last_login_at datetime NULL,
            PRIMARY KEY  (user_id),
            UNIQUE KEY username (username),
            UNIQUE KEY email (email),
            KEY account_status (account_status)
        ) {$charset};";

        // New posts are kept in a forum-owned table, never wp_posts. Replies
        // may point into the immutable legacy archive through legacy_thread_id
        // and legacy_parent_id; archive records themselves are never modified.
        $sql[] = "CREATE TABLE {$posts} (
            post_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            thread_type varchar(12) NOT NULL DEFAULT 'native',
            thread_id bigint(20) unsigned NOT NULL DEFAULT 0,
            parent_post_id bigint(20) unsigned NULL,
            legacy_parent_id bigint(20) unsigned NULL,
            legacy_thread_id bigint(20) unsigned NULL,
            forum_user_id bigint(20) unsigned NOT NULL,
            subject varchar(190) NOT NULL DEFAULT '',
            body longtext NOT NULL,
            post_status varchar(20) NOT NULL DEFAULT 'published',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (post_id),
            KEY thread_lookup (thread_type, thread_id, post_status, created_at),
            KEY legacy_thread (legacy_thread_id, post_status, created_at),
            KEY parent_post (parent_post_id),
            KEY forum_user (forum_user_id),
            KEY post_status (post_status)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$post_state} (
            post_id bigint(20) unsigned NOT NULL,
            is_deleted tinyint(1) NOT NULL DEFAULT 0,
            deleted_by bigint(20) unsigned NULL,
            deleted_at datetime NULL,
            delete_reason varchar(255) NULL,
            PRIMARY KEY  (post_id),
            KEY is_deleted (is_deleted)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$reports} (
            report_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            reporter_user_id bigint(20) unsigned NULL,
            reason varchar(100) NOT NULL,
            details text NULL,
            report_status varchar(20) NOT NULL DEFAULT 'open',
            created_at datetime NOT NULL,
            resolved_by bigint(20) unsigned NULL,
            resolved_at datetime NULL,
            PRIMARY KEY  (report_id),
            KEY post_id (post_id),
            KEY report_status (report_status),
            KEY created_at (created_at)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$moderation} (
            moderation_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            actor_user_id bigint(20) unsigned NULL,
            action varchar(40) NOT NULL,
            target_type varchar(20) NOT NULL,
            target_id bigint(20) unsigned NOT NULL,
            note text NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (moderation_id),
            KEY target (target_type, target_id),
            KEY created_at (created_at)
        ) {$charset};";

        $sql[] = "CREATE TABLE {$votes} (
            vote_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            voter_key char(64) NOT NULL,
            vote_value tinyint(1) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (vote_id),
            UNIQUE KEY post_voter (post_id, voter_key),
            KEY post_id (post_id)
        ) {$charset};";

        foreach ($sql as $statement) {
            dbDelta($statement);
        }

        update_option('lewes_forum_db_version', LEWES_FORUM_VERSION);
    }
}
