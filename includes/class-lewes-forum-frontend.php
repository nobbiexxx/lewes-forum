<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum_Frontend {
    private Lewes_Forum__Archive $archive;

    public function __construct() {
        $this->archive = new Lewes_Forum__Archive();
    }

    public function init(): void {
        add_shortcode('lewes_forum', array($this, 'render_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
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
