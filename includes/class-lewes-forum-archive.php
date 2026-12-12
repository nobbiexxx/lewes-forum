<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Read-only public reader for the legacy forum table.
 *
 * Public queries always require Live = 1. A thread is public only when its
 * opening row is itself live. The legacy relationship convention supported
 * here is: root originID is NULL/0/self; replies store the root ID.
 */
final class Lewes_Forum__Archive {
    private string $posts;
    private string $state;

    public function __construct() {
        global $wpdb;
        $this->posts = $wpdb->prefix . 'forum';
        $this->state = $wpdb->prefix . 'lewes_forum_post_state';
    }

    private function tables_ready(): bool {
        global $wpdb;
        $posts = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->posts)));
        $state = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->state)));
        return $posts === $this->posts && $state === $this->state;
    }

    private function post_table_sql(): string {
        return '`' . esc_sql($this->posts) . '`';
    }

    private function state_table_sql(): string {
        return '`' . esc_sql($this->state) . '`';
    }

    public function render(): string {
        global $wpdb;

        if (!$this->tables_ready()) {
            return '<div class="lewes-forum__notice"><p>' .
                esc_html__('The forum archive is not available yet. Please contact the site administrator.', 'lewes-forum') .
                '</p></div>';
        }

        $thread_id = absint(get_query_var('forum_thread'));
        if (!$thread_id && isset($_GET['forum_thread'])) {
            $thread_id = absint(wp_unslash($_GET['forum_thread'])); // Backwards-compatible interim query URL.
        }
        $search = isset($_GET['forum_search']) ? sanitize_text_field(wp_unslash($_GET['forum_search'])) : '';

        ob_start();
        echo '<section class="lewes-forum" aria-labelledby="lewes-forum-heading">';
        echo '<header class="lewes-forum__header"><h2 id="lewes-forum-heading">' .
            esc_html__('Lewes Forum', 'lewes-forum') . '</h2></header>';

        if ($thread_id) {
            $this->render_thread($thread_id);
        } else {
            $this->render_thread_list($search);
        }

        echo '</section>';
        return (string) ob_get_clean();
    }

    private function render_search(string $search): void {
        $action = remove_query_arg(array('forum_thread', 'forum_page'));
        echo '<form class="lewes-forum__search" method="get" action="' . esc_url($action) . '">';
        foreach ($_GET as $key => $value) {
            if (in_array($key, array('forum_search', 'forum_thread', 'forum_page'), true) || is_array($value)) {
                continue;
            }
            echo '<input type="hidden" name="' . esc_attr(sanitize_key($key)) . '" value="' . esc_attr(sanitize_text_field(wp_unslash($value))) . '">';
        }
        echo '<label class="screen-reader-text" for="lewes-forum-search">' . esc_html__('Search forum', 'lewes-forum') . '</label>';
        echo '<input id="lewes-forum-search" type="search" name="forum_search" value="' . esc_attr($search) . '" placeholder="' . esc_attr__('Search discussions…', 'lewes-forum') . '">';
        echo '<button type="submit">' . esc_html__('Search', 'lewes-forum') . '</button>';
        if ($search !== '') {
            echo ' <a href="' . esc_url(remove_query_arg('forum_search')) . '">' . esc_html__('Clear', 'lewes-forum') . '</a>';
        }
        echo '</form>';
    }

    private function render_thread_list(string $search): void {
        global $wpdb;
        $posts = $this->post_table_sql();
        $state = $this->state_table_sql();
        $page = isset($_GET['forum_page']) ? max(1, absint(wp_unslash($_GET['forum_page']))) : 1;
        $per_page = 25;
        $offset = ($page - 1) * $per_page;
        $search_sql = '';
        $params = array();

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $search_sql = " AND EXISTS (
                SELECT 1 FROM {$posts} matched
                LEFT JOIN {$state} matched_state ON matched_state.post_id = matched.ID
                WHERE COALESCE(NULLIF(matched.originID, 0), matched.ID) = root.ID
                  AND matched.Live = 1
                  AND COALESCE(matched_state.is_deleted, 0) = 0
                  AND (matched.Subject LIKE %s OR matched.Body LIKE %s)
            )";
            $params = array($like, $like);
        }

        $base = " FROM {$posts} root
            LEFT JOIN {$state} root_state ON root_state.post_id = root.ID
            WHERE root.Live = 1
              AND COALESCE(NULLIF(root.originID, 0), root.ID) = root.ID
              AND COALESCE(root_state.is_deleted, 0) = 0
              {$search_sql}";

        $count_sql = "SELECT COUNT(*) {$base}";
        $total = (int) ($params
            ? $wpdb->get_var($wpdb->prepare($count_sql, $params))
            : $wpdb->get_var($count_sql));

        $list_sql = "SELECT root.ID, root.Subject, root.Nickname, root.Postdate,
                (SELECT COUNT(*) FROM {$posts} reply
                 LEFT JOIN {$state} reply_state ON reply_state.post_id = reply.ID
                 WHERE COALESCE(NULLIF(reply.originID, 0), reply.ID) = root.ID
                   AND reply.Live = 1
                   AND COALESCE(reply_state.is_deleted, 0) = 0) AS reply_count,
                (SELECT MAX(reply.Postdate) FROM {$posts} reply
                 LEFT JOIN {$state} reply_state ON reply_state.post_id = reply.ID
                 WHERE COALESCE(NULLIF(reply.originID, 0), reply.ID) = root.ID
                   AND reply.Live = 1
                   AND COALESCE(reply_state.is_deleted, 0) = 0) AS last_activity
            {$base}
            ORDER BY last_activity DESC, root.ID DESC
            LIMIT %d OFFSET %d";
        $list_params = $params;
        $list_params[] = $per_page;
        $list_params[] = $offset;
        $rows = $wpdb->get_results($wpdb->prepare($list_sql, $list_params));

        $this->render_search($search);
        if (!$rows) {
            echo '<p class="lewes-forum__empty">' . esc_html__('No discussions found.', 'lewes-forum') . '</p>';
            return;
        }

        echo '<div class="lewes-forum__threads"><table class="lewes-forum__table"><thead><tr>';
        echo '<th>' . esc_html__('Discussion', 'lewes-forum') . '</th>';
        echo '<th>' . esc_html__('Replies', 'lewes-forum') . '</th>';
        echo '<th>' . esc_html__('Last activity', 'lewes-forum') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $url = $this->thread_url((int) $row->ID, (string) $row->Subject);
            echo '<tr><td class="lewes-forum__topic">';
            echo '<a href="' . esc_url($url) . '">' . esc_html($row->Subject !== '' ? $row->Subject : __('(no subject)', 'lewes-forum')) . '</a>';
            echo '<span class="lewes-forum__author">' . esc_html($row->Nickname) . ' · ' . esc_html($this->format_date($row->Postdate)) . '</span>';
            echo '</td><td>' . esc_html(number_format_i18n(max(0, (int) $row->reply_count - 1))) . '</td>';
            echo '<td>' . esc_html($this->format_date($row->last_activity ?: $row->Postdate)) . '</td></tr>';
        }
        echo '</tbody></table></div>';

        $pages = (int) ceil($total / $per_page);
        if ($pages > 1) {
            echo '<nav class="lewes-forum__pagination" aria-label="' . esc_attr__('Forum pages', 'lewes-forum') . '">';
            for ($i = 1; $i <= $pages; $i++) {
                $url = add_query_arg('forum_page', $i, remove_query_arg('forum_thread'));
                if ($search !== '') {
                    $url = add_query_arg('forum_search', $search, $url);
                }
                if ($i === $page) {
                    echo '<span aria-current="page">' . esc_html((string) $i) . '</span>';
                } else {
                    echo '<a href="' . esc_url($url) . '">' . esc_html((string) $i) . '</a>';
                }
            }
            echo '</nav>';
        }
    }

    private function render_thread(int $thread_id): void {
        global $wpdb;
        $posts = $this->post_table_sql();
        $state = $this->state_table_sql();

        // The URL ID may identify the opening post or any reply. Resolve
        // the supplied row to its origin/root ID before loading the discussion.
        // Do not require the referenced reply itself to be Live: an old bookmark
        // may point to a now-hidden reply. The opening post must still be Live.
        $referenced = $wpdb->get_row($wpdb->prepare(
            "SELECT ID, originID
             FROM {$posts}
             WHERE ID = %d
             LIMIT 1",
            $thread_id
        ));

        $root_id = $referenced
            ? (int) (($referenced->originID === null || (int) $referenced->originID === 0)
                ? $referenced->ID
                : $referenced->originID)
            : 0;

        $root = $root_id > 0 ? $wpdb->get_row($wpdb->prepare(
            "SELECT root.ID, root.Subject
             FROM {$posts} root
             LEFT JOIN {$state} s ON s.post_id = root.ID
             WHERE root.ID = %d
               AND root.Live = 1
               AND COALESCE(NULLIF(root.originID, 0), root.ID) = root.ID
               AND COALESCE(s.is_deleted, 0) = 0
             LIMIT 1",
            $root_id
        )) : null;

        if (!$root) {
            echo '<p class="lewes-forum__empty">' . esc_html__('That discussion is not available.', 'lewes-forum') . '</p>';
            echo '<p><a href="' . esc_url(home_url('/forum/')) . '">' . esc_html__('Back to discussions', 'lewes-forum') . '</a></p>';
            return;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.Subject, p.Nickname, p.Body, p.Postdate
             FROM {$posts} p
             LEFT JOIN {$state} s ON s.post_id = p.ID
             WHERE COALESCE(NULLIF(p.originID, 0), p.ID) = %d
               AND p.Live = 1
               AND COALESCE(s.is_deleted, 0) = 0
             ORDER BY p.Postdate ASC, p.ID ASC",
            (int) $root->ID
        ));

        echo '<p class="lewes-forum__back"><a href="' . esc_url(remove_query_arg('forum_thread')) . '">← ' . esc_html__('All discussions', 'lewes-forum') . '</a></p>';
        echo '<h3 class="lewes-forum__thread-title">' . esc_html($root->Subject) . '</h3>';
        echo '<div class="lewes-forum__posts" id="Lewes">';
        foreach ($rows as $row) {
            echo '<article class="lewes-forum__post" id="forum-post-' . esc_attr((string) $row->ID) . '">';
            echo '<header><strong>' . esc_html($row->Nickname) . '</strong><time datetime="' . esc_attr(mysql2date('c', $row->Postdate, false)) . '">' . esc_html($this->format_date($row->Postdate)) . '</time></header>';
            echo '<div class="lewes-forum__body">' . wpautop(esc_html((string) $row->Body)) . '</div>';
            echo '</article>';
        }
        echo '</div>';
        echo '<p class="lewes-forum__archive-note">' . esc_html__('You are viewing the public archive. New posting and member accounts are being added separately.', 'lewes-forum') . '</p>';
    }

    private function thread_url(int $post_id, string $subject): string {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($subject)), '_');
        if ($slug === '') {
            $slug = 'discussion';
        }
        return home_url('/forum/post/' . rawurlencode($slug) . '/' . $post_id . '#Lewes');
    }

    private function format_date(string $date): string {
        $timestamp = strtotime($date);
        return $timestamp ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp) : $date;
    }
}
