<?php
/**
 * Single campaign template (classic themes).
 *
 * Renders the campaign page — the seeded block content, plus the title for pages
 * that don't carry their own — without the theme's single-post chrome
 * (author/category byline and the theme-injected featured image, which the
 * page's own cover block already provides).
 *
 * Block themes are handled separately via register_block_template(); a PHP
 * template cannot reproduce a block theme's header/footer/layout canvas.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// The campaign block styles (including the layout CSS this template's markup
// depends on) are enqueued centrally by Campaign_Page::enqueue_campaign_page_styles(),
// gated on is_singular() and covering both classic and block themes — no
// per-template enqueue needed here.

/*
 * Classic themes routinely print the featured image as page chrome around the
 * content — Twenty Seventeen's .single-featured-image-header, for one — and the
 * campaign page already shows it as its hero. Suppress the theme's copy for
 * the queried campaign only, for the duration of get_header() only: the
 * hero's cover block pulls the thumbnail through this same filter, so it has
 * to be back in place before the content renders. A blanket
 * __return_empty_string() would also blank any other post's thumbnail printed
 * during this span — and wp_head() fires inside get_header(), so third-party
 * social/schema image tags would go empty too — so the callback is a closure
 * gated on get_queried_object_id(), kept in a variable so remove_filter() can
 * only ever remove this exact registration.
 */
$suredonation_suppress_theme_thumbnail = static function ( $html, $post_id ) {
	return get_queried_object_id() === (int) $post_id ? '' : $html;
};
add_filter( 'post_thumbnail_html', $suredonation_suppress_theme_thumbnail, 99, 2 );
get_header();
remove_filter( 'post_thumbnail_html', $suredonation_suppress_theme_thumbnail, 99 );
?>

<main class="suredonation-campaign-page">
	<?php
	while ( have_posts() ) :
		the_post();

		// The seeded layout overlays the title on its hero cover. Render the
		// template's own title only for pages that carry no post-title block —
		// i.e. those seeded before the hero layout, or built by hand without one.
		if ( ! has_block( 'core/post-title', get_post() ) ) {
			the_title( '<h1 class="suredonation-campaign-page__title">', '</h1>' );
		}

		the_content();
	endwhile;
	?>
</main>

<?php
get_footer();
