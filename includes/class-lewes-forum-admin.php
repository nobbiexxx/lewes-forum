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
        echo '<p>The archive is read from its existing forum table. New forum content and forum accounts use separate forum-owned tables. No forum content is stored in <code>wp_posts</code>.</p>';
        echo '<h2>Legacy archive</h2>';

        if (empty($integrity['available'])) {
            echo '<div class="notice notice-error"><p>' . esc_html($integrity['message']) . '</p></div>';
        } else {
            echo '<table class="widefat striped" style="max-width:680px"><tbody>';
            echo '<tr><th>Source table</th><td><code>' . esc_html($integrity['table']) . '</code></td></tr>';
            echo '<tr><th>Total archived posts</th><td>' . esc_html(number_format_i18n($integrity['total_posts'])) . '</td></tr>';
            echo '<tr><th>Missing originID targets</th><td>' . esc_html(number_format_i18n($integrity['orphan_origins'])) . '</td></tr>';
            echo '<tr><th>Missing PrevRef targets</th><td>' . esc_html(number_format_i18n($integrity['orphan_previous'])) . '</td></tr>';
            echo '</tbody></table>';
            echo '<p>Missing references are diagnostic only. The plugin does not rewrite, delete or suppress archived records because of them.</p>';
        }

        echo '<h2>Development status</h2>';
        echo '<p>Database foundation only. Archive browsing, independent registration/login, posting, reporting and moderation are the next stages.</p>';
        echo '</div>';
    }
}
