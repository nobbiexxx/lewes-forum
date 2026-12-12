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
            $html .= '<div class="lewes-forum lewes-forum--thread" id="Lewes"><div class="replies">';

            foreach ($posts as $post) {
                $post_id = (int) $post->ID;
                $is_root = ($post_id === (int) $root->ID);
                $likes = isset($post->Dolike) ? (int) $post->Dolike : 0;
                $dislikes = isset($post->Dislike) ? (int) $post->Dislike : 0;
                $date = mysql2date('D j M \\a\\t g:ia', $post->Postdate);

                $html .= '<a name="' . $post_id . '" id="' . $post_id . '"></a>';
                $html .= '<div class="col-lg-12 img-rounded ' . ($is_root ? 'clickedreply' : 'reply') . '">';
                $html .= '<div class="divRate" rel="' . $post_id . '">';
                $html .= '<div class="sLike"><i class="imgLike fa-flip-horizontal fa fa-thumbs-up"></i><span class="iLike">' . $likes . '</span></div>';
                $html .= '<div class="sDislike"><span class="iDislike">' . ($dislikes > 0 ? $dislikes : '&nbsp;') . '</span><i class="imgDislike fa fa-thumbs-o-down"></i></div>';
                $html .= '</div>';
                $html .= '<span class="lewes-forum__on">On ' . esc_html($date) . '<span class="lewes-forum__author"><b> ' . esc_html($post->Nickname ?: __('Anonymous', 'lewes-forum')) . '</b> wrote:</span></span>';
                $html .= '<div class="lewes-forum__body" style="line-height:1.7em;margin-top:10px;">' . $this->format_legacy_body((string) $post->Body) . '</div>';
                $html .= '<span class="lewes-forum__link"></span>';
                $html .= '</div>';
            }

            $html .= '</div></div>';
            return $html;

        }

        $page = max(1, absint(get_query_var('forum_page')));
        $result = $archive->get_latest_threads($page);
        $threads = $result['threads'];

        $html = $this->styles();
        $html .= '<div class="lewes-forum lewes-forum--index"><ul class="threads">';

        if (!$threads) {
            $html .= '<li class="lewes-forum__notice">' . esc_html__('There are no visible discussions to display.', 'lewes-forum') . '</li>';
        } else {
            foreach ($threads as $thread) {
                $url = Lewes_Forum_Archive::thread_url((int) $thread->ID, (string) $thread->Subject);
                $subject = $thread->Subject ?: __('Discussion', 'lewes-forum');
                $author = $thread->Nickname ?: __('Anonymous', 'lewes-forum');
                $date = mysql2date('j M g:ia', $thread->Postdate);

                $html .= '<li class="thread nonpolitical">';
                $html .= '<a id="hyPost" href="' . esc_url($url) . '"><b><i class="fa fa-comment"></i>&nbsp; ' . esc_html($subject) . '</b></a> - ';
                $html .= '<span class="Author">' . esc_html($author) . '</span>';
                $html .= '<span class="Date"> ' . esc_html($date) . '</span>';
                $html .= '<span class="newstar hidden" title="Recent post" rel=""><i class="fa fa-star fa-spin"></i></span>';
                $html .= '<ul class="responses"></ul>';
                $html .= '</li>';
            }
        }

        $html .= '</ul></div>';
        return $html;
    }

    private function format_legacy_body(string $body): string {
        $body = str_replace(["\\r\\n", "\\r"], "\\n", $body);
        $allowed = [
            'br' => [],
            'p' => [],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'u' => [],
            'a' => ['href' => [], 'title' => [], 'target' => [], 'rel' => []],
            'img' => ['src' => [], 'alt' => [], 'title' => [], 'width' => [], 'height' => [], 'class' => [], 'style' => []],
        ];
        $body = wp_kses($body, $allowed);
        return nl2br($body, false);
    }

    private function styles(): string {
        return '<style>
        .lewes-forum{max-width:100%;color:inherit}
        .lewes-forum--index ul.threads{list-style:none;margin:0;padding:0}
        .lewes-forum--index li.thread{list-style:none;margin:0;padding:7px 4px;border-bottom:1px solid #ddd;line-height:1.5}
        .lewes-forum--index li.thread>a{text-decoration:none}
        .lewes-forum--index .Author,.lewes-forum--index .Date{display:inline-block;margin-left:3px}
        .lewes-forum--index .newstar{margin-left:5px}
        .lewes-forum--index .newstar.hidden{display:none}
        .lewes-forum--index ul.responses{list-style:none;margin:0;padding:0}
        .lewes-forum .replies{width:100%}
        .lewes-forum .col-lg-12{box-sizing:border-box;width:100%;position:relative;padding:12px 15px;margin:0 0 12px;border:1px solid #ddd;border-radius:6px}
        .lewes-forum .clickedreply{background:#fff}
        .lewes-forum .reply{background:#f8f8f8}
        .lewes-forum .divRate{float:right;display:flex;gap:12px;align-items:center;margin:0 0 8px 12px}
        .lewes-forum .sLike,.lewes-forum .sDislike{display:inline-flex;align-items:center;gap:5px}
        .lewes-forum .imgLike{margin-left:5px}
        .lewes-forum .imgDislike{margin-right:5px;margin-top:3px}
        .lewes-forum .lewes-forum__on{display:inline}
        .lewes-forum .lewes-forum__author{white-space:nowrap}
        .lewes-forum .lewes-forum__body{line-height:1.7em;margin-top:10px;overflow-wrap:anywhere}
        .lewes-forum .lewes-forum__body img{width:100%;height:auto;max-width:100%;border-radius:6px}
        .lewes-forum .col-lg-12:after{content:"";display:block;clear:both}
        </style>';
    }
}
