<?php
// Template file for RRZE FAUDIR
use RRZE\FAUdir\Config;
use RRZE\FAUdir\Shortcode;
use RRZE\FAUdir\SeoCompatibility;
use RRZE\FAUdir\EnqueueScripts;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

EnqueueScripts::enqueue_frontend_on_demand();

// TSF needs to know which profile fields are visible before it generates the head.
$shortcode = new Shortcode(new Config());
$preparedProfile = SeoCompatibility::prepareProfile($shortcode);
get_header();

?>

<main id="main" class="site-main faudir-custom-post">
    <?php
    if (have_posts()) {
        the_post();
        
        // Get the person ID from post meta       
        $current_id = (int) get_the_ID();
        $parent_id  = wp_is_post_revision($current_id) ? (int) wp_get_post_parent_id($current_id) : $current_id;
        $person_id = (string) get_post_meta($parent_id, 'person_id', true);
                
        ?>

        <article id="post-<?php echo $parent_id; ?>" <?php post_class(['post']); ?>>
            <?php // RRZE 2019 already supplies the skip link target around the main element. ?>
            <div<?php if (strcasecmp(get_template(), 'rrze-2019') !== 0) { ?> id="content"<?php } ?>>
                <div class="content-container">
                    <?php
                    if (post_password_required($parent_id)) {
                        echo get_the_password_form($parent_id);
                    } elseif ($preparedProfile !== null && $parent_id === get_queried_object_id()) {
                        echo $shortcode->renderPreparedPersonPage($preparedProfile);
                    } else {
                        echo $shortcode->renderPersonPage($person_id);
                    }
                    ?>
                </div>
            </div>
        </article>

    <?php
    }
    ?>
</main>

<?php
get_footer();
