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
        add_shortcode('lewes_forum_thread', [$this, 'render_forum_thread']);
        add_action('parse_request', ['Lewes_Forum_Archive', 'route_legacy_thread_request'], 1);
        add_action('init', [$this, 'ensure_thread_page'], 20);
        Lewes_Forum_Auth::register_hooks();
        add_filter('query_vars', ['Lewes_Forum_Archive', 'register_query_vars']);
    }

    /**
     * Ensure the dedicated thread page exists without altering an existing page.
     */
    public function ensure_thread_page(): int {
        $parent = get_page_by_path('forum', OBJECT, 'page');
        if (!$parent || $parent->post_status !== 'publish') {
            return 0;
        }

        $existing = get_page_by_path('forum/post', OBJECT, 'page');
        if ($existing) {
            if (get_option('lewes_forum_rewrite_version') !== LEWES_FORUM_VERSION) {
                flush_rewrite_rules(false);
                update_option('lewes_forum_rewrite_version', LEWES_FORUM_VERSION, false);
            }
            return (int) $existing->ID;
        }

        $created = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Post',
            'post_name' => 'post',
            'post_parent' => (int) $parent->ID,
            'post_content' => '[lewes_forum_thread]',
        ], true);

        if (is_wp_error($created)) {
            error_log('Lewes Forum: could not create thread page: ' . $created->get_error_message());
            return 0;
        }

        // The new child page changes the page hierarchy used by rewrite routing.
        flush_rewrite_rules(false);
        return (int) $created;
    }

    public function render_forum($atts = [], $content = ''): string {
        $archive = new Lewes_Forum_Archive();

        if (!Lewes_Forum_Database::legacy_table_exists()) {
            return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                esc_html__('The historic forum archive table could not be found.', 'lewes-forum') .
                '</p></div>';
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

    public function render_forum_thread($atts = [], $content = ''): string {
        try {
            return $this->render_forum_thread_output($atts, $content);
        } catch (Throwable $error) {
            error_log(
                'Lewes Forum thread shortcode failed: ' .
                $error->getMessage() . ' in ' .
                $error->getFile() . ':' . $error->getLine()
            );

            return '<div class="lewes-forum lewes-forum--error"><p>The discussion could not be displayed. The site administrator has been notified.</p></div>';
        }
    }

    private function render_forum_thread_output($atts = [], $content = ''): string {
        $archive = new Lewes_Forum_Archive();
        if (!Lewes_Forum_Database::legacy_table_exists()) {
            return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                esc_html__('The historic forum archive table could not be found.', 'lewes-forum') .
                '</p></div>';
        }

        $post_id = $this->requested_thread_id();
        if ($post_id < 1) {
            return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                esc_html__('No discussion was specified.', 'lewes-forum') .
                '</p><p><a href="' . esc_url(home_url('/forum/')) . '">' .
                esc_html__('Back to all discussions', 'lewes-forum') . '</a></p></div>';
        }

        $thread_id = $archive->get_thread_id($post_id);
        if (!$thread_id) {
            return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
                esc_html__('This discussion is unavailable.', 'lewes-forum') .
                '</p><p><a href="' . esc_url(home_url('/forum/')) . '">' .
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
        $thread_title = trim((string) ($root->Subject ?? ''));
        if ($thread_title === '') {
            $thread_title = __('Discussion', 'lewes-forum');
        }
        $html .= '<div class="lewes-forum lewes-forum--thread" id="Lewes">';
        $html .= '<h2 class="lewes-forum__title">' . esc_html($thread_title) . '</h2>';
        $html .= '<div class="replies">';

        foreach ($posts as $post) {
            $reply_id = (int) $post->ID;
            $is_root = ($reply_id === (int) $root->ID);
            $likes = isset($post->Dolike) ? (int) $post->Dolike : 0;
            $dislikes = isset($post->Dislike) ? (int) $post->Dislike : 0;
            $date = mysql2date('D j M \\a\\t g:ia', $post->Postdate);

            $html .= '<a name="' . $reply_id . '" id="' . $reply_id . '"></a>';
            $html .= '<div class="col-lg-12 img-rounded ' . ($is_root ? 'clickedreply' : 'reply') . '">';
            $html .= '<div class="divRate" rel="' . $reply_id . '">';
            $html .= '<div class="sLike"><i class="imgLike fa-flip-horizontal fa fa-thumbs-up"></i><span class="iLike">' . $likes . '</span></div>';
            $html .= '<div class="sDislike"><span class="iDislike">' . ($dislikes > 0 ? $dislikes : '&nbsp;') . '</span><i class="imgDislike fa fa-thumbs-o-down"></i></div>';
            $html .= '</div>';
            $html .= '<span class="lewes-forum__on">On ' . esc_html($date) . '<span class="lewes-forum__author"><b> ' . esc_html($post->Nickname ?: __('Anonymous', 'lewes-forum')) . '</b> wrote:</span></span>';
            $html .= '<div class="lewes-forum__body" style="line-height:1.7em;margin-top:10px;">' . $this->format_legacy_body((string) $post->Body) . '</div>';
            $html .= '<span class="lewes-forum__link"></span>';
            $html .= '</div>';
        }

        $html .= '</div>';
        $html .= Lewes_Forum_Auth::render_reply_area((int) $root->ID);
        $html .= '</div>';
        return $html;
    }

    /**
     * Read the thread ID from the actual request path as a reliable fallback.
     * WordPress rewrite/query-var handling can vary with page builders and caches.
     */
    private function requested_thread_id(): int {
        $query_id = absint(get_query_var('forum_thread'));
        if ($query_id > 0) {
            return $query_id;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
        if (!is_string($request_path)) {
            return 0;
        }

        if (preg_match('#/forum/post/[^/]+/([0-9]+)/?$#', $request_path, $matches)) {
            return absint($matches[1]);
        }

        return 0;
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
        .lewes-forum .lewes-forum__title{margin:0 0 18px;padding:0;line-height:1.25}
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
        .lewes-forum__reply-area{margin-top:28px;padding-top:20px;border-top:1px solid #ddd}
        .lewes-forum__form{display:flex;flex-direction:column;gap:10px;max-width:100%;margin:12px 0 22px}
        .lewes-forum__form label{display:grid;grid-template-columns:150px minmax(0,1fr);align-items:center;column-gap:14px;font-weight:600}
        .lewes-forum__form input:not([type=checkbox]),.lewes-forum__form textarea{box-sizing:border-box;width:100%;min-width:0;padding:10px;border:1px solid #bbb;border-radius:5px;font:inherit}
        .lewes-forum__form textarea{resize:vertical}
        .lewes-forum__form button{align-self:flex-start;padding:9px 18px;border:0;border-radius:5px;background:#333;color:#fff;cursor:pointer}
        .lewes-forum__terms{display:flex!important;flex-direction:row!important;align-items:center;font-weight:400!important}
        .lewes-forum__terms input{flex:0 0 auto}
        @media(max-width:600px){.lewes-forum__form label{grid-template-columns:110px minmax(0,1fr);column-gap:9px}}
        .lewes-forum__account-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:24px}
        .lewes-forum__honeypot{position:absolute!important;left:-10000px!important;width:1px;height:1px;overflow:hidden}
        </style>';
    }
}
