<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum_Admin {
    public function init(): void {
        add_action('admin_menu', array($this, 'add_menu'));
    }

    public function add_menu(): void {
        add_menu_page(
            __('Lewes Forum', 'lewes-forum'),
            __('Lewes Forum', 'lewes-forum'),
            'manage_options',
            'lewes-forum',
            array($this, 'render_page'),
            'dashicons-format-chat',
            58
        );
    }

    public function render_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'lewes-forum'));
        }

        global $wpdb;
        $legacy_table = $wpdb->prefix . 'forum';
        $legacy_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($legacy_table)));
        $tables = array(
            'Accounts' => $wpdb->prefix . 'lewes_forum_users',
            'New forum posts' => $wpdb->prefix . 'lewes_forum_posts',
            'Post moderation state' => $wpdb->prefix . 'lewes_forum_post_state',
            'Reports' => $wpdb->prefix . 'lewes_forum_reports',
            'Moderation audit' => $wpdb->prefix . 'lewes_forum_moderation',
            'Votes' => $wpdb->prefix . 'lewes_forum_votes',
        );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Lewes Forum', 'lewes-forum'); ?></h1>
            <p><?php esc_html_e('Foundation build: the independent forum data layer is installed. Historical posts have not been changed.', 'lewes-forum'); ?></p>
            <h2><?php esc_html_e('Database checks', 'lewes-forum'); ?></h2>
            <table class="widefat striped" style="max-width:760px">
                <tbody>
                <?php foreach ($tables as $label => $table) :
                    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
                    ?>
                    <tr><th><?php echo esc_html($label); ?></th><td><?php echo $exists ? '<span style="color:green">Installed</span>' : '<span style="color:#b32d2e">Missing</span>'; ?></td></tr>
                <?php endforeach; ?>
                <tr><th><?php esc_html_e('Legacy forum table', 'lewes-forum'); ?></th><td><?php echo $legacy_exists ? esc_html__('Not yet connected (expected at this stage)', 'lewes-forum') : esc_html__('Not found under the standard WordPress prefix', 'lewes-forum'); ?></td></tr>
                </tbody>
            </table>
            <h2><?php esc_html_e('Next stage', 'lewes-forum'); ?></h2>
            <p><?php esc_html_e('Connect the existing WV5myY_forum archive using its verified table name and relationship rules. The connector will be read-only initially. New replies to archived threads will be stored in the separate forum posts table.', 'lewes-forum'); ?></p>
        </div>
        <?php
    }
}
