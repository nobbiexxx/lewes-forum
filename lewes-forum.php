<?php
/**
 * Plugin Name: Lewes Forum
 * Description: Restores the Lewes Forum with independent forum accounts and moderated archive integration.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: Lewes.co.uk
 * Text Domain: lewes-forum
 */
if (!defined('ABSPATH')) { exit; }

define('LEWES_FORUM_VERSION', '0.1.0');
define('LEWES_FORUM_FILE', __FILE__);
define('LEWES_FORUM_DIR', plugin_dir_path(__FILE__));
define('LEWES_FORUM_URL', plugin_dir_url(__FILE__));

require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-installer.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-admin.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-archive.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum-frontend.php';
require_once LEWES_FORUM_DIR . 'includes/class-lewes-forum.php';

register_activation_hook(__FILE__, array('Lewes_Forum_Installer', 'activate'));

add_action('plugins_loaded', static function () {
    Lewes_Forum::instance()->init();
});
