<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read-only adapter for the original WV5myY_forum archive.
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
        $votes = $wpdb->prefix . 'lewes_forum_votes';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.Subject, p.Nickname, p.Body, p.Postdate, p.originID, p.PrevRef,
                    p.Mobile,
                    (COALESCE(p.Dolike, 0) + COALESCE(v.likes, 0)) AS vote_likes,
                    (COALESCE(p.Dislike, 0) + COALESCE(v.dislikes, 0)) AS vote_dislikes
             FROM {$table} p
             LEFT JOIN (
                 SELECT post_id,
                        SUM(vote = 1) AS likes,
                        SUM(vote = -1) AS dislikes
                 FROM {$votes}
                 WHERE post_type = 'post'
                 GROUP BY post_id
             ) v ON v.post_id = p.ID
             WHERE p.Live = 1 AND (p.ID = %d OR p.originID = %d)
             ORDER BY p.Postdate ASC, p.ID ASC",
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

        /*
         * Keep the archive landing query deliberately simple. The former
         * per-root COUNT and MAX subqueries caused repeated scans of the
         * 227k-row legacy table and saturated MariaDB under concurrent hits.
         * Counts/activity and accurate pagination can return once suitable
         * indexes and a measured query plan are in place.
         */
        $threads = $wpdb->get_results($wpdb->prepare(
            "SELECT root.ID, root.Subject, root.Nickname, root.Postdate
             FROM {$table} root
             WHERE root.Live = 1
               AND (root.originID IS NULL OR root.originID = 0 OR root.originID = root.ID)
             ORDER BY root.ID DESC
             LIMIT %d OFFSET %d",
            self::PAGE_SIZE,
            $offset
        ));

        return ['threads' => is_array($threads) ? $threads : [], 'total' => 0];
    }

    public static function thread_url(int $post_id, string $subject = ''): string {
        $slug = sanitize_title($subject);
        if ($slug === '') {
            $slug = 'discussion';
        }
        return home_url('/forum/post/' . rawurlencode($slug) . '/' . $post_id . '#Lewes');
    }

    /**
     * Resolve legacy thread URLs during WordPress parse_request, after normal
     * request parsing but before the main query runs. This bypasses rewrite
     * matching and makes the main query an ordinary published page query.
     */
    public static function route_legacy_thread_request($wp): void {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);

        if (!is_string($request_path) ||
            !preg_match('#^/forum/post/[^/]+/([0-9]+)/?$#', $request_path, $matches)) {
            return;
        }

        $thread_page = get_page_by_path('forum/post', OBJECT, 'page');
        if (!$thread_page || $thread_page->post_status !== 'publish') {
            return;
        }

        // Replace all parsed routing vars with the actual Divi page ID.
        $wp->query_vars = ['page_id' => (int) $thread_page->ID];
        $wp->matched_rule = 'lewes-forum-legacy-thread';
        $wp->matched_query = 'page_id=' . (int) $thread_page->ID;
    }

    public static function register_query_vars(array $vars): array {
        $vars[] = 'forum_page';
        return $vars;
    }
}
