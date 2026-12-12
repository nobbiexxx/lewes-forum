<?php
/**
 * Legacy forum thread template.
 *
 * Keeps the active theme's header and footer, but bypasses Divi's page-builder
 * content renderer for legacy thread URLs.
 */
if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<main id="main-content">
    <div class="container">
        <div id="content-area" class="clearfix">
            <div id="left-area">
                <?php echo do_shortcode('[lewes_forum]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        </div>
    </div>
</main>
<?php
get_footer();
