<?php
/**
 * Plugin Name: Lewes Forum
 * Description: A standalone forum for Lewes.co.uk, with an independent forum account system and legacy archive support.
 * Version: 0.1.6
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Lewes.co.uk
 * Text Domain: lewes-forum
 */

if (!defined('ABSPATH')) {
    exit;
}

define('LEWES_FORUM_VERSION', '0.1.6');
define('LEWES_FORUM_FILE', __FILE__);
define('LEWES_FORUM_DIR', plugin_dir_path(__FILE__));
define('LEWES_FORUM_URL', plugin_dir_url(__FILE__));

require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-database.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-archive.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-admin.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-auth.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum.php';

register_activation_hook(__FILE__, static function (): void {
    Lewes_Forum_Database::install();
    Lewes_Forum_Archive::register_rewrite_rule();
    Lewes_Forum::instance()->ensure_thread_page();
    flush_rewrite_rules();
});

add_action('plugins_loaded', static function (): void {
    Lewes_Forum::instance();
});
