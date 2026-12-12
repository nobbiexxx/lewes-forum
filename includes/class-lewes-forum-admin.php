<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Lewes_Forum_Admin {
    public function register(): void {
        add_action('admin_menu', [$this, 'menu']);
    }

    public function menu(): void {
        add_menu_page(
            'Lewes Forum',
            'Lewes Forum',
            'manage_options',
            'lewes-forum',
            [$this, 'render'],
            'dashicons-format-chat',
            58
        );
    }

    public function render(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'lewes-forum'));
        }

        $integrity = Lewes_Forum_Database::legacy_integrity();
        echo '<div class="wrap"><h1>Lewes Forum</h1>';
        echo '<p>Historical and new forum posts will use the existing legacy forum table. This plugin does not create a second posts table or store forum posts in <code>wp_posts</code>. The legacy archive is currently read-only.</p>';
        echo '<h2>Legacy archive diagnostics</h2>';

        if (empty($integrity['available'])) {
            echo '<div class="notice notice-error"><p>' . esc_html($integrity['message']) . '</p></div>';
        } else {
            echo '<table class="widefat striped" style="max-width:680px"><tbody>';
            echo '<tr><th>Source table</th><td><code>' . esc_html($integrity['table']) . '</code></td></tr>';
            echo '<tr><th>Total archived posts</th><td>' . esc_html(number_format_i18n($integrity['total_posts'])) . '</td></tr>';
            echo '<tr><th>Live posts</th><td>' . esc_html(number_format_i18n($integrity['live_posts'])) . '</td></tr>';
            echo '<tr><th>Missing originID targets</th><td>' . esc_html(number_format_i18n($integrity['orphan_origins'])) . '</td></tr>';
            echo '<tr><th>Missing PrevRef targets</th><td>' . esc_html(number_format_i18n($integrity['orphan_previous'])) . '</td></tr>';
            echo '</tbody></table>';
            echo '<p>Missing references are diagnostic only. Historical rows are not rewritten or deleted. Public archive queries exclude every row where <code>Live</code> is not 1.</p>';
        }

        echo '<h2>Current functionality</h2>';
        echo '<p>The public shortcode displays the live historical thread archive. Opening a thread through its legacy URL resolves the supplied post ID to its opening post, including when the supplied ID belongs to a reply. Registration, posting, replies and moderation are not implemented yet.</p>';
        echo '</div>';
    }
}
