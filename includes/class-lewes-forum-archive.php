<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read-only adapter for the original WV5myY_forum archive.
 * originID identifies the opening post of a thread; PrevRef is retained
 * as legacy relationship metadata and is not used to rewrite any records.
 */
final class Lewes_Forum_Archive {
    private const PAGE_SIZE = 30;

    public function table(): string {
        return Lewes_Forum_Database::legacy_table();
    }

    public function get_thread_id(int $post_id): int {
        global $wpdb;
        if ($post_id < 1 || !Lewes_Forum_Database::legacy_table_exists()) {
            return 0;
        }

        $table = $this->table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, originID, Live FROM {$table} WHERE ID = %d",
            $post_id
        ));

        if (!$row || (int) $row->Live !== 1) {
            return 0;
        }

        $thread_id = !empty($row->originID) ? (int) $row->originID : (int) $row->ID;
        $root = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, Live FROM {$table} WHERE ID = %d",
            $thread_id
        ));

        if (!$root || (int) $root->Live !== 1) {
            return 0;
        }

        return $thread_id;
    }

    public function get_thread(int $thread_id): array {
        global $wpdb;
        if ($thread_id < 1 || !Lewes_Forum_Database::legacy_table_exists()) {
            return [];
        }

        $table = $this->table();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, Subject, Nickname, Body, Postdate, originID, PrevRef,
                    Dolike, Dislike, Mobile
             FROM {$table}
             WHERE Live = 1 AND (ID = %d OR originID = %d)
             ORDER BY Postdate ASC, ID ASC",
            $thread_id,
            $thread_id
        ));

        return is_array($rows) ? $rows : [];
    }

    public function get_latest_threads(int $page = 1): array {
        global $wpdb;
        if (!Lewes_Forum_Database::legacy_table_exists()) {
            return ['threads' => [], 'total' => 0];
        }

        $table = $this->table();
        $page = max(1, $page);
        $offset = ($page - 1) * self::PAGE_SIZE;

        // Only live opening posts can make a thread visible.
        $total = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table}
             WHERE Live = 1 AND (originID IS NULL OR originID = 0 OR originID = ID)"
        );

        $threads = $wpdb->get_results($wpdb->prepare(
            "SELECT root.ID, root.Subject, root.Nickname, root.Postdate,
                    (SELECT COUNT(*) FROM {$table} reply
                     WHERE reply.Live = 1 AND (reply.ID = root.ID OR reply.originID = root.ID)) AS post_count,
                    (SELECT MAX(activity.Postdate) FROM {$table} activity
                     WHERE activity.Live = 1 AND (activity.ID = root.ID OR activity.originID = root.ID)) AS last_activity
             FROM {$table} root
             WHERE root.Live = 1
               AND (root.originID IS NULL OR root.originID = 0 OR root.originID = root.ID)
             ORDER BY COALESCE(last_activity, root.Postdate) DESC, root.ID DESC
             LIMIT %d OFFSET %d",
            self::PAGE_SIZE,
            $offset
        ));

        return ['threads' => is_array($threads) ? $threads : [], 'total' => $total];
    }

    public static function thread_url(int $post_id, string $subject = ''): string {
        $slug = sanitize_title($subject);
        if ($slug === '') {
            $slug = 'discussion';
        }
        return home_url('/forum/post/' . rawurlencode($slug) . '/' . $post_id . '#Lewes');
    }

    public static function register_rewrite_rule(): void {
        add_rewrite_rule(
            '^forum/post/([^/]+)/([0-9]+)/?$',
            'index.php?pagename=forum&forum_thread=$matches[2]&forum_slug=$matches[1]',
            'top'
        );
    }

    public static function register_query_vars(array $vars): array {
        $vars[] = 'forum_thread';
        $vars[] = 'forum_slug';
        $vars[] = 'forum_page';
        return $vars;
    }
}
