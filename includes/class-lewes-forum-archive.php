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

    public static function register_rewrite_rule(): void {
        $thread_page = get_page_by_path('forum/post', OBJECT, 'page');
        if (!$thread_page || $thread_page->post_status !== 'publish') {
            return;
        }

        add_rewrite_rule(
            '^forum/post/([^/]+)/([0-9]+)/?

    public static function register_query_vars(array $vars): array {
        $vars[] = 'forum_thread';
        $vars[] = 'forum_slug';
        $vars[] = 'forum_page';
        return $vars;
    }
}
,
            'index.php?page_id=' . (int) $thread_page->ID . '&forum_thread=$matches[2]&forum_slug=$matches[1]',
            'top'
        );
    }

    /**
     * Resolve legacy forum URLs explicitly after WordPress has parsed the request.
     * This avoids relying on page-hierarchy rewrite matching for the nested path.
     */
    public static function route_legacy_thread_request(array $query_vars): array {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
        $home_path = wp_parse_url(home_url('/'), PHP_URL_PATH);

        if (!is_string($request_path)) {
            return $query_vars;
        }

        $home_path = is_string($home_path) ? untrailingslashit($home_path) : '';
        if ($home_path !== '' && strpos($request_path, $home_path . '/') === 0) {
            $request_path = substr($request_path, strlen($home_path));
        }

        if (!preg_match('#^/forum/post/([^/]+)/([0-9]+)/?$#', $request_path, $matches)) {
            return $query_vars;
        }

        /*
         * Resolve the real child page and query it by page ID. Supplying only
         * pagename here can leave Divi with an incomplete page query on these
         * deeper legacy URLs, which bypasses the normal page template output.
         */
        $thread_page = get_page_by_path('forum/post', OBJECT, 'page');
        if (!$thread_page || $thread_page->post_status !== 'publish') {
            return $query_vars;
        }

        $query_vars['page_id'] = (int) $thread_page->ID;
        $query_vars['forum_thread'] = absint($matches[2]);
        $query_vars['forum_slug'] = sanitize_title(rawurldecode($matches[1]));
        unset($query_vars['pagename'], $query_vars['name'], $query_vars['error']);

        return $query_vars;
    }

    public static function register_query_vars(array $vars): array {
        $vars[] = 'forum_thread';
        $vars[] = 'forum_slug';
        $vars[] = 'forum_page';
        return $vars;
    }
}
