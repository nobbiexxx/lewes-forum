<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum_Frontend {
    private Lewes_Forum__Archive $archive;

    public function __construct() {
        $this->archive = new Lewes_Forum__Archive();
    }

    public function init(): void {
        add_shortcode('lewes_forum', array($this, 'render_shortcode'));
        add_action('init', array($this, 'register_rewrite_rules'));
        add_filter('query_vars', array($this, 'register_query_vars'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
    }

    public function register_rewrite_rules(): void {
        add_rewrite_rule(
            '^forum/post/([^/]+)/([0-9]+)/?
        wp_register_style('lewes-forum', LEWES_FORUM_URL . 'assets/css/forum.css', array(), LEWES_FORUM_VERSION);
        wp_register_script('lewes-forum', LEWES_FORUM_URL . 'assets/js/forum.js', array(), LEWES_FORUM_VERSION, true);
    }

    public function render_shortcode($atts = array()): string {
        wp_enqueue_style('lewes-forum');
        wp_enqueue_script('lewes-forum');
        return $this->archive->render();
    }
}
,
            'index.php?pagename=forum&forum_thread=$matches[2]&forum_slug=$matches[1]',
            'top'
        );
    }

    public function register_query_vars(array $vars): array {
        $vars[] = 'forum_thread';
        $vars[] = 'forum_slug';
        return $vars;
    }

    public function register_assets(): void {
        wp_register_style('lewes-forum', LEWES_FORUM_URL . 'assets/css/forum.css', array(), LEWES_FORUM_VERSION);
        wp_register_script('lewes-forum', LEWES_FORUM_URL . 'assets/js/forum.js', array(), LEWES_FORUM_VERSION, true);
    }

    public function render_shortcode($atts = array()): string {
        wp_enqueue_style('lewes-forum');
        wp_enqueue_script('lewes-forum');
        return $this->archive->render();
    }
}
