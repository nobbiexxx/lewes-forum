<?php
/**
 * Plugin Name: Lewes Forum
 * Description: Compatibility entry point for the Lewes Forum module in Lewes Platform.
 * Version: 0.2.1
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Lewes.co.uk
 * Text Domain: lewes-forum
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Load the standalone runtime only when Lewes Platform is not installed.
 * The Forum's archive table and independent account system are unchanged.
 */
function lewes_forum_load_standalone_runtime(): void {
    if (!defined('LEWES_FORUM_VERSION')) {
        define('LEWES_FORUM_VERSION', '0.2.1');
    }
    if (!defined('LEWES_FORUM_FILE')) {
        define('LEWES_FORUM_FILE', __FILE__);
    }
    if (!defined('LEWES_FORUM_DIR')) {
        define('LEWES_FORUM_DIR', plugin_dir_path(__FILE__));
    }
    if (!defined('LEWES_FORUM_URL')) {
        define('LEWES_FORUM_URL', plugin_dir_url(__FILE__));
    }

    require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-database.php';
    require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-archive.php';
    require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-admin.php';
    require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-auth.php';
    require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum.php';
}

register_activation_hook(__FILE__, static function (): void {
    $module = defined('LEWES_PLATFORM_DIR')
        ? LEWES_PLATFORM_DIR . 'modules/forum/lewes-forum-module.php'
        : WP_PLUGIN_DIR . '/lewes-platform/modules/forum/lewes-forum-module.php';

    if (is_readable($module)) {
        require_once $module;
    } else {
        lewes_forum_load_standalone_runtime();
    }

    Lewes_Forum_Database::install();
    Lewes_Forum::instance()->ensure_thread_page();
    flush_rewrite_rules();
});

/**
 * WordPress has loaded every active plugin file by priority 4, so the Platform
 * constants are available regardless of plugin activation order.
 */
add_action('plugins_loaded', static function (): void {
    $module = defined('LEWES_PLATFORM_DIR')
        ? LEWES_PLATFORM_DIR . 'modules/forum/lewes-forum-module.php'
        : WP_PLUGIN_DIR . '/lewes-platform/modules/forum/lewes-forum-module.php';

    if (is_readable($module)) {
        require_once $module;
        return;
    }

    lewes_forum_load_standalone_runtime();

    if (get_option('lewes_forum_db_version') !== LEWES_FORUM_VERSION) {
        Lewes_Forum_Database::install();
    }

    Lewes_Forum::instance();
}, 4);
