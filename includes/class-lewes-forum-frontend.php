<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum_Frontend {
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

        ob_start();
        ?>
        <section class="lewes-forum" aria-labelledby="lewes-forum-heading">
            <header class="lewes-forum__header">
                <h2 id="lewes-forum-heading"><?php esc_html_e('Lewes Forum', 'lewes-forum'); ?></h2>
            </header>
            <div class="lewes-forum__notice">
                <p><?php esc_html_e('The forum is being rebuilt. The archive reader and member features will be added in the next development stages.', 'lewes-forum'); ?></p>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
