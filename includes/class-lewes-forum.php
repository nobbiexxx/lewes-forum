<?php
if (!defined('ABSPATH')) { exit; }

final class Lewes_Forum {
    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function init(): void {
        (new Lewes_Forum_Admin())->init();
        (new Lewes_Forum_Frontend())->init();
    }

    private function __construct() {}
}
