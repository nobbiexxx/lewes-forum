<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Lewes_Forum {
    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-archive.php';
        (new Lewes_Forum_Admin())->register();
        add_shortcode('lewes_forum', [$this, 'render_forum']);
        add_action('init', ['Lewes_Forum_Archive', 'register_rewrite_rule']);
        add_filter('query_vars', ['Lewes_Forum_Archive', 'register_query_vars']);
        add_filter('request', [$this, 'route_legacy_thread_request'], 1);
        add_filter('the_content', [$this, 'filter_legacy_thread_content'], 1);
    }

    /**
     * Resolve historic thread URLs to the published Forum page before WP_Query.
     */
    public function route_legacy_thread_request(array $query_vars): array {
        if (!isset($_SERVER['REQUEST_URI'])) {
            return $query_vars;
        }

        $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH);
        $forum_path = trim((string) wp_parse_url(home_url('/forum/'), PHP_URL_PATH), '/');
        $prefix = preg_quote($forum_path, '#');
        $pattern = '#^' . ($prefix !== '' ? $prefix . '/' : '') . 'post/([^/]+)/([0-9]+)/?$#';

        if (!preg_match($pattern, trim($path, '/'), $matches)) {
            return $query_vars;
        }

        // Resolve the existing Forum page as a page-ID query before WP_Query
        // is constructed. Avoid mutating WP::query_vars in parse_request,
        // which can leave page-builder integrations with an incomplete page query.
        $forum_page = get_page_by_path('forum', OBJECT, 'page');
        if (!$forum_page || $forum_page->post_status !== 'publish') {
            return $query_vars;
        }

        unset($query_vars['pagename'], $query_vars['name'], $query_vars['error']);
        $query_vars['page_id'] = (int) $forum_page->ID;
        $query_vars['forum_slug'] = sanitize_title(rawurldecode($matches[1]));
        $query_vars['forum_thread'] = absint($matches[2]);
        return $query_vars;
    }

    /**
     * Replace the Forum page body for a legacy thread request while allowing
     * Divi's normal page template, Theme Builder header and footer to render.
     */
    public function filter_legacy_thread_content(string $content): string {
        if (!is_singular('page') || get_queried_object_id() < 1) {
            return $content;
        }

        $forum_page = get_page_by_path('forum', OBJECT, 'page');
        if (!$forum_page || get_queried_object_id() !== (int) $forum_page->ID) {
            return $content;
        }

        $post_id = absint(get_query_var('forum_thread'));
        if ($post_id < 1) {
            return $content;
        }

        return $this->render_forum();
    }

    public function render_forum($atts = [], $content = ''): string {
        $archive = new Lewes_Forum_Archive();

        if (!Lewes_Forum_Database::legacy_table_exists()) {
            return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                esc_html__('The historic forum archive table could not be found.', 'lewes-forum') .
                '</p></div>';
        }

        $post_id = absint(get_query_var('forum_thread'));
        if ($post_id > 0) {
            $thread_id = $archive->get_thread_id($post_id);
            if (!$thread_id) {
                return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                    esc_html__('This discussion is unavailable.', 'lewes-forum') .
                    '</p><p><a href="' . esc_url(get_permalink()) . '">' .
                    esc_html__('Back to all discussions', 'lewes-forum') . '</a></p></div>';
            }

            $posts = $archive->get_thread($thread_id);
            if (!$posts) {
                return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                    esc_html__('This discussion is unavailable.', 'lewes-forum') .
                    '</p></div>';
            }

            $root = $posts[0];
            $html = $this->styles();
            $html .= '<div class="lewes-forum lewes-forum--thread" id="Lewes">';
            $html .= '<h1 class="lewes-forum__thread-title">' . esc_html($root->Subject ?: __('Discussion', 'lewes-forum')) . '</h1>';

            foreach ($posts as $post) {
                $html .= '<article class="lewes-forum__post" id="post-' . (int) $post->ID . '">';
                $likes = isset($post->Dolike) ? (int) $post->Dolike : 0;
                if ($likes > 0) {
                    $html .= '<div class="lewes-forum__likes">' . $likes . '</div>';
                }
                $html .= '<p class="lewes-forum__post-meta">On ' .
                    esc_html(mysql2date('D j M \\a\\t g:ia', $post->Postdate)) .
                    ' <strong>' . esc_html($post->Nickname ?: __('Anonymous', 'lewes-forum')) .
                    '</strong> wrote:</p>';
                $html .= '<div class="lewes-forum__body">' .
                    wp_kses_post(wpautop((string) $post->Body)) . '</div>';
                $html .= '</article>';
            }

            $html .= '</div>';
            return $html;
        }

        $page = max(1, absint(get_query_var('forum_page')));
        $result = $archive->get_latest_threads($page);
        $threads = $result['threads'];

        $html = $this->styles();
        $html .= '<div class="lewes-forum lewes-forum--index">';
        $html .= '<h2 class="lewes-forum__heading">' . esc_html__('Lewes Forum discussions', 'lewes-forum') . '</h2>';

        if (!$threads) {
            $html .= '<p class="lewes-forum__notice">' . esc_html__('There are no visible discussions to display.', 'lewes-forum') . '</p>';
        } else {
            foreach ($threads as $thread) {
                $url = Lewes_Forum_Archive::thread_url((int) $thread->ID, (string) $thread->Subject);
                $html .= '<article class="lewes-forum__thread-row">';
                $html .= '<h3><a href="' . esc_url($url) . '">' . esc_html($thread->Subject ?: __('Discussion', 'lewes-forum')) . '</a></h3>';
                $html .= '<div class="lewes-forum__summary"><span>' .
                    esc_html($thread->Nickname ?: __('Anonymous', 'lewes-forum')) . '</span>';
                $html .= '<span>' . esc_html(mysql2date(get_option('date_format'), $thread->Postdate)) . '</span>';
                $html .= '</div></article>';
            }
        }

        $html .= '</div>';
        return $html;
    }

    private function styles(): string {
        return '<style>
        .lewes-forum{max-width:100%;color:inherit}
        .lewes-forum__thread-title{font-size:1.8em;line-height:1.25;margin:0 0 22px}
        .lewes-forum__post{padding:0 0 22px;margin:0 0 22px;border-bottom:1px solid #ddd}
        .lewes-forum__likes{font-size:1em;line-height:1.3;margin:0 0 10px}
        .lewes-forum__post-meta{margin:0 0 12px;line-height:1.5}
        .lewes-forum__body{line-height:1.65;overflow-wrap:anywhere}
        .lewes-forum__body p{margin:0 0 12px}
        .lewes-forum__body img{max-width:100%;height:auto}
        </style>';
    }}
