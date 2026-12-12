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

    private function table_exists(string $table): bool {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    public function render_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'lewes-forum'));
        }

        global $wpdb;
        $legacy_table = $wpdb->prefix . 'forum';
        $support_tables = array(
            'Independent forum accounts' => $wpdb->prefix . 'lewes_forum_users',
            'Post moderation state' => $wpdb->prefix . 'lewes_forum_post_state',
            'Reports' => $wpdb->prefix . 'lewes_forum_reports',
            'Moderation audit' => $wpdb->prefix . 'lewes_forum_moderation',
            'Votes' => $wpdb->prefix . 'lewes_forum_votes',
        );
        $legacy_exists = $this->table_exists($legacy_table);
        $required_columns = array('ID', 'Subject', 'Nickname', 'Body', 'Postdate', 'originID', 'PrevRef', 'Live');
        $available_columns = array();
        $diagnostics = null;

        if ($legacy_exists) {
            $column_rows = $wpdb->get_results('SHOW COLUMNS FROM `' . esc_sql($legacy_table) . '`', ARRAY_A);
            foreach ((array) $column_rows as $column) {
                $available_columns[] = $column['Field'];
            }

            $missing_columns = array_values(array_diff($required_columns, $available_columns));
            if (!$missing_columns) {
                $table = '`' . esc_sql($legacy_table) . '`';
                $diagnostics = array(
                    'total' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"),
                    'live_values' => $wpdb->get_results("SELECT Live AS live_value, COUNT(*) AS row_count FROM {$table} GROUP BY Live ORDER BY Live", ARRAY_A),
                    'origin_shapes' => $wpdb->get_row(
                        "SELECT
                            SUM(originID IS NULL) AS origin_null,
                            SUM(originID = 0) AS origin_zero,
                            SUM(originID = ID) AS origin_self,
                            SUM(originID IS NOT NULL AND originID <> 0 AND originID <> ID) AS origin_other
                         FROM {$table}", ARRAY_A
                    ),
                    'missing_origins' => (int) $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$table} f
                         LEFT JOIN {$table} parent ON parent.ID = f.originID
                         WHERE f.originID IS NOT NULL AND f.originID <> 0 AND parent.ID IS NULL"
                    ),
                    'missing_previous' => (int) $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$table} f
                         LEFT JOIN {$table} previous ON previous.ID = f.PrevRef
                         WHERE f.PrevRef IS NOT NULL AND f.PrevRef <> 0 AND previous.ID IS NULL"
                    ),
                    'recent_samples' => $wpdb->get_results(
                        "SELECT ID, Subject, Nickname, Postdate, originID, PrevRef, Live
                         FROM {$table} ORDER BY ID DESC LIMIT 12", ARRAY_A
                    ),
                );
            }
        } else {
            $missing_columns = $required_columns;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Lewes Forum', 'lewes-forum'); ?></h1>
            <p><?php esc_html_e('Historical and new forum posts will use the existing forum table. Independent accounts and supporting data use plugin-owned tables. Forum posts are not stored in wp_posts.', 'lewes-forum'); ?></p>

            <h2><?php esc_html_e('Database checks', 'lewes-forum'); ?></h2>
            <table class="widefat striped" style="max-width:800px">
                <tbody>
                <?php foreach ($support_tables as $label => $table) : ?>
                    <tr>
                        <th><?php echo esc_html($label); ?></th>
                        <td><?php echo $this->table_exists($table) ? '<span style="color:green">Installed</span>' : '<span style="color:#b32d2e">Missing</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th><?php esc_html_e('Legacy forum table', 'lewes-forum'); ?></th>
                    <td><?php echo $legacy_exists ? esc_html($legacy_table . ' found') : esc_html__('Not found under the standard WordPress prefix', 'lewes-forum'); ?></td>
                </tr>
                </tbody>
            </table>

            <?php if ($legacy_exists && $missing_columns) : ?>
                <div class="notice notice-error"><p>
                    <?php esc_html_e('The legacy table is missing required columns:', 'lewes-forum'); ?>
                    <?php echo esc_html(implode(', ', $missing_columns)); ?>
                </p></div>
            <?php elseif ($diagnostics) : ?>
                <h2><?php esc_html_e('Read-only archive diagnostics', 'lewes-forum'); ?></h2>
                <p><strong><?php esc_html_e('Total rows:', 'lewes-forum'); ?></strong> <?php echo esc_html(number_format_i18n($diagnostics['total'])); ?></p>

                <h3><?php esc_html_e('Live field distribution', 'lewes-forum'); ?></h3>
                <p><?php esc_html_e('Public archive queries now require Live = 1. Rows with Live = 0 are excluded from thread lists, search results, reply counts and thread views.', 'lewes-forum'); ?></p>
                <table class="widefat striped" style="max-width:420px">
                    <thead><tr><th><?php esc_html_e('Live value', 'lewes-forum'); ?></th><th><?php esc_html_e('Rows', 'lewes-forum'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ((array) $diagnostics['live_values'] as $row) : ?>
                        <tr><td><?php echo esc_html((string) $row['live_value']); ?></td><td><?php echo esc_html(number_format_i18n((int) $row['row_count'])); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <h3><?php esc_html_e('Thread relationship patterns', 'lewes-forum'); ?></h3>
                <table class="widefat striped" style="max-width:560px">
                    <tbody>
                    <?php
                    $labels = array(
                        'origin_null' => 'originID is NULL',
                        'origin_zero' => 'originID is zero',
                        'origin_self' => 'originID equals this row ID',
                        'origin_other' => 'originID points to another ID',
                    );
                    foreach ($labels as $key => $label) :
                    ?>
                        <tr><th><?php echo esc_html($label); ?></th><td><?php echo esc_html(number_format_i18n((int) $diagnostics['origin_shapes']->$key)); ?></td></tr>
                    <?php endforeach; ?>
                    <tr><th><?php esc_html_e('Missing originID targets', 'lewes-forum'); ?></th><td><?php echo esc_html(number_format_i18n($diagnostics['missing_origins'])); ?></td></tr>
                    <tr><th><?php esc_html_e('Missing PrevRef targets', 'lewes-forum'); ?></th><td><?php echo esc_html(number_format_i18n($diagnostics['missing_previous'])); ?></td></tr>
                    </tbody>
                </table>

                <h3><?php esc_html_e('Most recent rows (private fields excluded)', 'lewes-forum'); ?></h3>
                <table class="widefat striped">
                    <thead><tr>
                        <th>ID</th><th><?php esc_html_e('Subject', 'lewes-forum'); ?></th>
                        <th><?php esc_html_e('Nickname', 'lewes-forum'); ?></th><th><?php esc_html_e('Post date', 'lewes-forum'); ?></th>
                        <th>originID</th><th>PrevRef</th><th>Live</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ((array) $diagnostics['recent_samples'] as $row) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $row['ID']); ?></td>
                            <td><?php echo esc_html((string) $row['Subject']); ?></td>
                            <td><?php echo esc_html((string) $row['Nickname']); ?></td>
                            <td><?php echo esc_html((string) $row['Postdate']); ?></td>
                            <td><?php echo esc_html((string) $row['originID']); ?></td>
                            <td><?php echo esc_html((string) $row['PrevRef']); ?></td>
                            <td><?php echo esc_html((string) $row['Live']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <h2><?php esc_html_e('Posting remains disabled', 'lewes-forum'); ?></h2>
            <p><?php esc_html_e('The public reader assumes opening posts have originID NULL, zero or their own ID, and replies point to the opening post ID. Confirm this against the diagnostics before enabling the archive on the live site. Missing relationship targets are tolerated; historical rows are never rewritten.', 'lewes-forum'); ?></p>
        </div>
        <?php
    }
}
