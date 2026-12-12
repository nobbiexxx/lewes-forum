<?php
if (!defined('ABSPATH')) {
    exit;
}

final class Lewes_Forum {
    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        (new Lewes_Forum_Admin())->register();
        add_shortcode('lewes_forum', [$this, 'render_forum']);
    }

    public function render_forum($atts = [], $content = ''): string {
        return '<div class="lewes-forum"><p class="lewes-forum__notice">' .
            esc_html__('The forum is being prepared. The archive has not been modified.', 'lewes-forum') .
            '</p></div>';
    }
}
