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
            $html .= '<p class="lewes-forum__back"><a href="' . esc_url(get_permalink()) . '">&larr; ' .
                esc_html__('All discussions', 'lewes-forum') . '</a></p>';
            $html .= '<h2 class="lewes-forum__thread-title">' . esc_html($root->Subject ?: __('Discussion', 'lewes-forum')) . '</h2>';

            foreach ($posts as $index => $post) {
                $html .= '<article class="lewes-forum__post" id="post-' . (int) $post->ID . '">';
                $html .= '<div class="lewes-forum__post-meta"><strong>' .
                    esc_html($post->Nickname ?: __('Anonymous', 'lewes-forum')) . '</strong>';
                $html .= '<time datetime="' . esc_attr(mysql2date('c', $post->Postdate, false)) . '">' .
                    esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $post->Postdate)) .
                    '</time></div>';
                if ($index > 0 && !empty($post->Subject)) {
                    $html .= '<h3 class="lewes-forum__reply-title">' . esc_html($post->Subject) . '</h3>';
                }
                $html .= '<div class="lewes-forum__body">' . nl2br(esc_html((string) $post->Body)) . '</div>';
                $html .= '</article>';
            }

            $html .= '</div>';
            return $html;
        }

        $page = max(1, absint(get_query_var('forum_page')));
        $result = $archive->get_latest_threads($page);
        $threads = $result['threads'];
        $total_pages = (int) ceil($result['total'] / 30);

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
                $html .= '<span>' . esc_html(sprintf(_n('%s post', '%s posts', (int) $thread->post_count, 'lewes-forum'), number_format_i18n((int) $thread->post_count))) . '</span>';
                $html .= '</div></article>';
            }
        }

        if ($total_pages > 1) {
            $html .= '<nav class="lewes-forum__pagination" aria-label="' . esc_attr__('Forum pages', 'lewes-forum') . '">';
            for ($i = 1; $i <= $total_pages; $i++) {
                if ($i === $page) {
                    $html .= '<span class="current" aria-current="page">' . (int) $i . '</span>';
                } else {
                    $html .= '<a href="' . esc_url(add_query_arg('forum_page', $i, get_permalink())) . '">' . (int) $i . '</a>';
                }
            }
            $html .= '</nav>';
        }

        $html .= '</div>';
        return $html;
    }

    private function styles(): string {
        return '<style>
        .lewes-forum{max-width:100%;color:inherit}
        .lewes-forum__thread-row{padding:15px 0;border-bottom:1px solid #ddd}
        .lewes-forum__thread-row h3{font-size:1.12em;line-height:1.35;margin:0 0 7px}
        .lewes-forum__thread-row h3 a{text-decoration:none}
        .lewes-forum__summary,.lewes-forum__post-meta{display:flex;flex-wrap:wrap;gap:8px 18px;font-size:.88em;opacity:.78}
        .lewes-forum__post{padding:18px 0;border-bottom:1px solid #ddd;scroll-margin-top:30px}
        .lewes-forum__post-meta{justify-content:space-between;margin-bottom:10px}
        .lewes-forum__thread-title{margin:12px 0 18px}
        .lewes-forum__reply-title{font-size:1em;margin:0 0 8px}
        .lewes-forum__body{line-height:1.65;overflow-wrap:anywhere}
        .lewes-forum__back{margin:0 0 12px}
        .lewes-forum__pagination{display:flex;gap:8px;margin:22px 0}
        .lewes-forum__pagination a,.lewes-forum__pagination span{padding:5px 10px;border:1px solid #ccc;border-radius:4px;text-decoration:none}
        .lewes-forum__pagination .current{font-weight:700;background:#eee}
        </style>';
    }
}
