<?php
/**
 * Campaign Page
 *
 * In SureDonation the campaign post (`suredonation_cmpgn`) IS the campaign page:
 * it is a public, block-editable post with its own permalink. This class owns the
 * "campaign page" concept on top of that post — detecting whether a page has been
 * set up, seeding a default block layout, and resolving the campaign ID for the
 * campaign display blocks.
 *
 * @package SureDonation
 */

namespace SureDonation\Inc\Campaigns;

use SureDonation\Inc\Traits\Get_Instance;
use SureDonation\Inc\Helper;
use SureDonation\Inc\Campaign_Templates\Campaign_Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campaign_Page class.
 *
 * @since 1.0.0
 */
class Campaign_Page {
	use Get_Instance;

	/**
	 * Anchor id used to link the donate button to the donation form on the page.
	 *
	 * @since 1.0.0
	 */
	public const FORM_ANCHOR = 'suredonation-donation-form';

	/**
	 * Meta flag marking that the campaign has been auto-seeded once. Gates the
	 * publish hook so it never re-seeds on later saves — letting a user clear the
	 * page and have it stay empty. (Button state still keys off has_page(), and
	 * the Create-Page CTA can re-seed on demand regardless of this flag.)
	 *
	 * @since 1.0.0
	 */
	public const INITIALIZED_META = '_suredonation_campaign_page_initialized';

	/**
	 * Meta holding the example text a bundled template seeded into the page
	 * (its description plus every story paragraph and list item), so the admin
	 * can tell while any of it is still on the page and warn before publishing.
	 *
	 * @since 1.7.3
	 */
	public const EXAMPLE_CONTENT_META = '_suredonation_example_content';

	/**
	 * Meta holding the example title a bundled template gave the campaign. The
	 * title is not part of the page content (a dynamic block renders it), so it
	 * is tracked separately from EXAMPLE_CONTENT_META.
	 *
	 * @since 1.7.3
	 */
	public const EXAMPLE_TITLE_META = '_suredonation_example_title';

	/**
	 * Re-entrancy guard so seeding (which calls wp_update_post) does not recurse
	 * through the save_post hook.
	 *
	 * @var bool
	 * @since 1.0.0
	 */
	private $is_seeding = false;

	/**
	 * Depth of `core/post-content` blocks currently being rendered, so the
	 * wrapper's post-title can be told apart from the one the hero overlays.
	 *
	 * An int, not a bool: a Query Loop inside the campaign's own content can
	 * render a nested `core/post-content` for each looped item, and a bool
	 * would be cleared by that inner block's close while the outer content
	 * (including the hero's own title) is still rendering. See
	 * maybe_suppress_wrapper_title() for what an unbalanced counter does.
	 *
	 * @var int
	 * @since 1.7.3
	 */
	private $post_content_depth = 0;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Runs after Campaign_Cpt::maybe_create_default_form() (priority 20) so the
		// default form id is available when the layout is seeded.
		add_action( 'save_post_' . Campaign_Cpt::POST_TYPE, [ $this, 'maybe_seed_layout' ], 30, 2 );

		// Render single campaigns without the theme's single-post chrome (byline /
		// theme featured image) around the seeded block layout. Classic themes swap
		// the PHP template; block themes register a native block template so the
		// theme's header/footer/layout still render through the block canvas.
		add_filter( 'template_include', [ $this, 'load_campaign_template' ] );
		add_action( 'init', [ $this, 'register_campaign_block_template' ] );
		add_action( 'init', [ $this, 'register_title_dedupe' ] );

		// Priority 20, after Assets\Register::register_frontend_assets() (hooked at
		// this action's default priority 10, which registers the
		// 'suredonation-campaign-blocks' handle enqueued below). Not strictly
		// required for correctness — WP_Dependencies::enqueue() defers an
		// enqueue-before-register call into $queued_before_register and replays it
		// once add() actually registers the handle, so either order resolves to the
		// same output by the time styles print — but running after keeps the
		// ordering explicit rather than relying on that internal replay.
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_campaign_page_styles' ], 20 );
	}

	/**
	 * Swap in the plugin's single-campaign template for classic themes.
	 *
	 * Block themes are handled by register_campaign_block_template() instead — a
	 * PHP template cannot reproduce the block theme's header/footer/layout canvas.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 * @since 1.0.0
	 */
	public function load_campaign_template( $template ) {
		if ( wp_is_block_theme() || ! is_singular( Campaign_Cpt::POST_TYPE ) ) {
			return $template;
		}

		$custom = SUREDONATION_DIR . 'templates/single-campaign.php';

		return file_exists( $custom ) ? $custom : $template;
	}

	/**
	 * Enqueue the campaign display-block stylesheet on singular campaign pages.
	 *
	 * Each `inc/blocks/campaign-*` block's own render callback enqueues this same
	 * handle, but only when that specific block is actually present on the page.
	 * The layout CSS (`.suredonation-campaign-hero`, `.suredonation-campaign-layout`,
	 * `.suredonation-campaign-card`) is load-bearing for page structure — a campaign
	 * edited down to just the hero and the form would otherwise render unstyled on
	 * a block theme, which has no other unconditional enqueue for it (unlike the
	 * classic template, which enqueued it directly until this callback replaced
	 * that with one guarantee covering both).
	 *
	 * @return void
	 * @since 1.7.3
	 */
	public function enqueue_campaign_page_styles() {
		if ( ! is_singular( Campaign_Cpt::POST_TYPE ) ) {
			return;
		}

		wp_enqueue_style( 'suredonation-campaign-blocks' );
	}

	/**
	 * Register a native block template for single campaigns on block themes.
	 *
	 * The template renders the theme's header/footer parts, the title, and the
	 * seeded page content (post-content) — but omits the post-meta byline and the
	 * template-level featured image, so the campaign's own cover block shows once.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register_campaign_block_template() {
		if ( ! wp_is_block_theme() || ! function_exists( 'register_block_template' ) ) {
			return;
		}

		register_block_template(
			'suredonation//single-' . Campaign_Cpt::POST_TYPE,
			[
				'title'       => __( 'Single Campaign', 'suredonation' ),
				'description' => __( 'Campaign page without the theme byline or duplicate featured image.', 'suredonation' ),
				'content'     => self::get_block_template_content(),
				'post_types'  => [ Campaign_Cpt::POST_TYPE ],
			]
		);
	}

	/**
	 * Block markup for the single-campaign block template.
	 *
	 * `post-content` is full-width so the layout's own hero (an `alignfull` cover)
	 * can bleed edge to edge; its constrained inner layout keeps everything else
	 * at the theme's content width.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function get_block_template_content() {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group"><!-- wp:post-title {"level":1} /-->

<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /--></main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * Stop the wrapper template rendering the campaign title a second time.
	 *
	 * The layout overlays the title on its hero cover, so on a page that carries
	 * its own `core/post-title` the block template's title is redundant. Pages
	 * seeded with the earlier layout have no title block and keep it.
	 *
	 * Block themes only: classic themes render `templates/single-campaign.php`,
	 * which makes the same check with has_block() before calling the_title().
	 *
	 * @return void
	 * @since 1.7.3
	 */
	public function register_title_dedupe() {
		if ( ! wp_is_block_theme() ) {
			return;
		}

		add_filter( 'pre_render_block', [ $this, 'maybe_suppress_wrapper_title' ], 10, 2 );
		add_filter( 'render_block_core/post-content', [ $this, 'close_post_content_scope' ] );
	}

	/**
	 * Suppress a `core/post-title` rendered by the wrapper template — but never
	 * the one inside the campaign's own content.
	 *
	 * Runs on every block, so the block-name check comes first and everything
	 * else is behind it. If `post_content_depth` is ever left unbalanced — e.g.
	 * another plugin's `pre_render_block` short-circuits `core/post-content`,
	 * so `render_block()` returns early and close_post_content_scope() never
	 * runs — it fails towards a duplicate title (the wrapper's copy stops
	 * being suppressed, which is harmless) and never towards no title at all.
	 *
	 * @param string|null          $pre_render   Pre-rendered content, or null to render normally.
	 * @param array<string, mixed> $parsed_block Parsed block.
	 * @return string|null
	 * @since 1.7.3
	 */
	public function maybe_suppress_wrapper_title( $pre_render, $parsed_block ) {
		$block_name = isset( $parsed_block['blockName'] ) ? $parsed_block['blockName'] : '';

		// Opening bracket of the page content. Everything rendered from here until
		// a matching close_post_content_scope() belongs to the campaign, not to
		// the wrapper. Counted rather than flagged: a Query Loop inside the
		// campaign's own content can render a nested core/post-content for each
		// looped item, and closing on that inner block's own close would end the
		// scope while the outer content — including the hero's own title — is
		// still rendering.
		if ( 'core/post-content' === $block_name ) {
			++$this->post_content_depth;
			return $pre_render;
		}

		if ( 'core/post-title' !== $block_name || $this->post_content_depth > 0 ) {
			return $pre_render;
		}

		if ( ! is_singular( Campaign_Cpt::POST_TYPE ) ) {
			return $pre_render;
		}

		$post = get_post();

		// A Query Loop's Post Template reassigns the global $post per looped item
		// (WP_Query::the_post()) while is_singular() keeps describing the main
		// query, so get_post() can return a looped post rather than the queried
		// campaign. Only ever suppress the title belonging to the campaign
		// actually being viewed - a looped card's own core/post-title must render.
		if ( ! ( $post instanceof \WP_Post ) || get_queried_object_id() !== $post->ID ) {
			return $pre_render;
		}

		return has_block( 'core/post-title', $post ) ? '' : $pre_render;
	}

	/**
	 * Closing bracket for maybe_suppress_wrapper_title()'s page-content scope.
	 *
	 * @param string $block_content Rendered block content.
	 * @return string
	 * @since 1.7.3
	 */
	public function close_post_content_scope( $block_content ) {
		$this->post_content_depth = max( 0, $this->post_content_depth - 1 );

		return $block_content;
	}

	/**
	 * Seed the default campaign page layout the first time a campaign is published,
	 * or when a template draft is created (see Campaign_Cpt::is_seedable()).
	 *
	 * Runs once per campaign (guarded by INITIALIZED_META) so a user who later
	 * clears the page and saves keeps it empty instead of having it re-populated.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 * @since 1.0.0
	 */
	public function maybe_seed_layout( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Only seed published campaigns or template drafts, mirroring
		// default-form creation.
		if ( ! Campaign_Cpt::is_seedable( $post ) ) {
			return;
		}

		if ( $this->is_seeding ) {
			return;
		}

		// Auto-seed only once. After the first publish the user owns the page —
		// clearing it must not trigger a re-seed on the next save.
		if ( get_post_meta( $post_id, self::INITIALIZED_META, true ) ) {
			return;
		}

		update_post_meta( $post_id, self::INITIALIZED_META, 1 );

		self::seed_if_empty( $post_id, true );
	}

	/**
	 * Whether the campaign page has been set up (i.e. its content holds blocks).
	 *
	 * "Empty content = no page" is the single source of truth — it drives both the
	 * admin Create/View button and the seed idempotency guard below.
	 *
	 * @param int $campaign_id Campaign post ID.
	 * @return bool
	 * @since 1.0.0
	 */
	public static function has_page( $campaign_id ) {
		$post = get_post( $campaign_id );

		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		return has_blocks( $post->post_content );
	}

	/**
	 * Whether the campaign still shows any of the example content its bundled
	 * template seeded: the example title, or any seeded line on the page.
	 *
	 * Compares plain text, not markup: the block editor re-serializes content on
	 * save (entities, attribute order), so an untouched example paragraph may no
	 * longer match its seeded bytes. Turns false on its own once the user has
	 * rewritten or removed every seeded line.
	 *
	 * @param int $campaign_id Campaign post ID.
	 * @return bool
	 * @since 1.7.3
	 */
	public static function has_example_content( $campaign_id ) {
		$campaign_id = absint( $campaign_id );

		$example_title = self::normalize_text( Helper::get_string_value( get_post_meta( $campaign_id, self::EXAMPLE_TITLE_META, true ) ) );
		if ( '' !== $example_title && self::normalize_text( Helper::get_string_value( get_post_field( 'post_title', $campaign_id ) ) ) === $example_title ) {
			return true;
		}

		$example = get_post_meta( $campaign_id, self::EXAMPLE_CONTENT_META, true );
		if ( ! is_array( $example ) || ! $example ) {
			return false;
		}

		$page = self::normalize_text( Helper::get_string_value( get_post_field( 'post_content', $campaign_id ) ) );
		if ( '' === $page ) {
			return false;
		}

		foreach ( $example as $line ) {
			$line = self::normalize_text( Helper::get_string_value( $line ) );
			if ( '' !== $line && false !== strpos( $page, $line ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the seeded example text, for the block editor's pre-publish warning.
	 *
	 * @param int $campaign_id Campaign post ID.
	 * @return string[]
	 * @since 1.7.3
	 */
	public static function get_example_content( $campaign_id ) {
		$example = get_post_meta( absint( $campaign_id ), self::EXAMPLE_CONTENT_META, true );

		return is_array( $example ) ? array_values( array_map( [ Helper::class, 'get_string_value' ], $example ) ) : [];
	}

	/**
	 * Get the example title the bundled template gave the campaign, for the
	 * block editor's pre-publish warning.
	 *
	 * @param int $campaign_id Campaign post ID.
	 * @return string Empty when the campaign was not seeded with an example.
	 * @since 1.7.3
	 */
	public static function get_example_title( $campaign_id ) {
		return Helper::get_string_value( get_post_meta( absint( $campaign_id ), self::EXAMPLE_TITLE_META, true ) );
	}

	/**
	 * Carry a description edit through to the page's seeded description
	 * paragraph.
	 *
	 * The description is copied into the page when it is seeded, so editing it
	 * in the campaign drawer would otherwise leave the old text on the page.
	 * Only a plain paragraph (no block attributes, no classes) whose text is
	 * still exactly the old description, appearing exactly once, is replaced:
	 * anything the user has touched or restyled is left alone. An emptied
	 * description is not synced, so the section heading never ends up orphaned.
	 *
	 * @param int    $campaign_id     Campaign post ID.
	 * @param string $old_description Description before the edit.
	 * @param string $new_description Description after the edit.
	 * @return bool True when the page was updated.
	 * @since 1.7.3
	 */
	public static function sync_description_paragraph( $campaign_id, $old_description, $new_description ) {
		$campaign_id = absint( $campaign_id );
		$old_text    = self::normalize_text( $old_description );

		if ( '' === $old_text || '' === trim( $new_description ) || self::normalize_text( $new_description ) === $old_text ) {
			return false;
		}

		$content = Helper::get_string_value( get_post_field( 'post_content', $campaign_id ) );
		$pattern = '#<!-- wp:paragraph -->\s*<p>(.*?)</p>\s*<!-- /wp:paragraph -->#s';

		if ( ! preg_match_all( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}

		$hits = [];
		foreach ( $matches[1] as $index => $inner ) {
			if ( self::normalize_text( $inner[0] ) === $old_text ) {
				$hits[] = $matches[0][ $index ];
			}
		}

		if ( 1 !== count( $hits ) ) {
			return false;
		}

		// esc_html() for the same reason as get_default_layout(): no block
		// delimiter can survive it, whatever the description contains.
		$replacement = "<!-- wp:paragraph -->\n<p>" . esc_html( $new_description ) . "</p>\n<!-- /wp:paragraph -->";
		$content     = substr( $content, 0, $hits[0][1] ) . $replacement . substr( $content, $hits[0][1] + strlen( $hits[0][0] ) );

		$instance             = self::get_instance();
		$instance->is_seeding = true;
		$result               = wp_update_post(
			[
				'ID'           => $campaign_id,
				'post_content' => wp_slash( $content ),
			],
			true
		);
		$instance->is_seeding = false;

		return ! is_wp_error( $result );
	}

	/**
	 * Reduce markup to comparable plain text: tags and block comments dropped,
	 * entities decoded, whitespace collapsed.
	 *
	 * Must agree with toText() in src/blocks/campaign-example-content.js, which
	 * runs the same comparison in the editor.
	 *
	 * @param string $html Markup or text.
	 * @return string
	 * @since 1.7.3
	 */
	private static function normalize_text( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Seed the default layout into a campaign's content, but only when empty so a
	 * user-built page is never clobbered.
	 *
	 * @param int  $campaign_id   Campaign post ID.
	 * @param bool $include_story Whether to seed the template's example story.
	 *                            Only the first automatic seed passes true; the
	 *                            "Create Campaign Page" CTA must never inject
	 *                            example copy into a campaign the user has made
	 *                            their own.
	 * @return bool True when the layout was seeded.
	 * @since 1.0.0
	 */
	public static function seed_if_empty( $campaign_id, $include_story = false ) {
		$campaign_id = absint( $campaign_id );
		$post        = get_post( $campaign_id );

		if ( ! $post instanceof \WP_Post || Campaign_Cpt::POST_TYPE !== $post->post_type ) {
			return false;
		}

		// Never overwrite content the user already has.
		if ( self::has_page( $campaign_id ) ) {
			return false;
		}

		// Resolve the campaign template (falling back to `general`), apply its hero
		// image, and build its page markup. `general` delegates to the default
		// layout, so the scratch path is unchanged.
		$registry = Campaign_Templates::get_instance();
		$template = $registry->get( Helper::get_string_value( get_post_meta( $campaign_id, Campaign_Cpt::META_TEMPLATE_ID, true ) ) )
			?? $registry->get( Campaign_Templates::GENERAL );

		self::maybe_apply_template_hero( $campaign_id, $template );

		$story = $include_story && isset( $template['story'] ) && is_array( $template['story'] ) ? $template['story'] : [];

		$content = ( $template && isset( $template['get_page_blocks'] ) && is_callable( $template['get_page_blocks'] ) )
			? ( $template['get_page_blocks'] )(
				[
					'campaign_id' => $campaign_id,
					'form_id'     => Campaign_Cpt::get_default_form_id( $campaign_id ),
					'story'       => $story,
				]
			)
			: self::get_default_layout( $campaign_id );

		// Remember the example text this seed wrote, so the admin can warn while
		// any of it is still on the page. Only a story seed carries example copy.
		// Record the template's own title and description, not the post's: a
		// caller that supplied its own must not be warned about it forever.
		if ( $story ) {
			$example = [ Helper::get_string_value( $template['campaign_description'] ?? '' ) ];
			foreach ( $story as $item ) {
				// Headings are structure, not example copy: every template shares
				// "How your donation helps", and a user keeping it must still be
				// able to clear the warning by rewriting the story.
				if ( ! is_array( $item ) || 'heading' === ( $item['type'] ?? '' ) ) {
					continue;
				}
				$example[] = Helper::get_string_value( $item['text'] ?? '' );
				foreach ( (array) ( $item['items'] ?? [] ) as $list_item ) {
					$example[] = Helper::get_string_value( $list_item );
				}
			}
			update_post_meta( $campaign_id, self::EXAMPLE_CONTENT_META, array_values( array_filter( array_map( 'trim', $example ) ) ) );
			update_post_meta( $campaign_id, self::EXAMPLE_TITLE_META, Helper::get_string_value( $template['campaign_title'] ?? '' ) );
		}

		$instance             = self::get_instance();
		$instance->is_seeding = true;

		// wp_slash() the content before handing it to wp_update_post(): passed as
		// an array, wp_update_post() assumes already-slashed data and runs
		// wp_unslash() on it internally, which would strip a real backslash out of
		// the built markup (e.g. a literal "\" in the excerpt or template content).
		// wp_slash() makes the write byte-identical to what was built. Mirrors
		// update_field_slugs() in inc/post-types/donation-form.php.
		$result               = wp_update_post(
			[
				'ID'           => $campaign_id,
				'post_content' => wp_slash( $content ),
			],
			true
		);
		$instance->is_seeding = false;

		return ! is_wp_error( $result );
	}

	/**
	 * Sideload a template's hero image into the Media Library and set it as the
	 * campaign's featured image, which the page's dynamic post-featured-image block
	 * renders. No-op for templates without a hero (e.g. `general`) or when the
	 * campaign already has a featured image. Fail-soft.
	 *
	 * @param int                       $campaign_id Campaign post ID.
	 * @param array<string, mixed>|null $template    Resolved template.
	 * @return void
	 * @since 1.5.0
	 */
	private static function maybe_apply_template_hero( $campaign_id, $template ) {
		if ( ! is_array( $template ) || empty( $template['hero_path'] ) ) {
			return;
		}

		// Respect an image the user already set.
		if ( has_post_thumbnail( $campaign_id ) ) {
			return;
		}

		$attachment_id = Campaign_Templates::import_image( Helper::get_string_value( $template['hero_path'] ), $campaign_id );

		if ( $attachment_id ) {
			set_post_thumbnail( $campaign_id, $attachment_id );
		}
	}

	/**
	 * Resolve the campaign ID a display block should render for.
	 *
	 * Prefers the block's explicit `campaignId` attribute (so the block can be
	 * embedded on any page) and falls back to the current post — which, on a
	 * singular campaign view, is the campaign itself.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return int Campaign post ID (0 when it cannot be resolved).
	 * @since 1.0.0
	 */
	public static function resolve_campaign_id( $attributes ) {
		$campaign_id = isset( $attributes['campaignId'] ) ? absint( $attributes['campaignId'] ) : 0;

		if ( ! $campaign_id ) {
			$campaign_id = (int) get_the_ID();
		}

		if ( Campaign_Cpt::POST_TYPE !== get_post_type( $campaign_id ) ) {
			return 0;
		}

		// Only published campaigns render publicly — the campaignId attribute is
		// attacker-controllable (any page embed, or the core block-renderer REST
		// endpoint), so without this gate donor data of draft/private/trashed
		// campaigns would leak. Users who can edit the specific campaign still
		// get their in-editor preview (the block-renderer runs as them).
		if (
			'publish' !== get_post_status( $campaign_id ) &&
			! current_user_can( 'edit_post', $campaign_id )
		) {
			return 0;
		}

		// A password-protected campaign keeps 'publish' status, so honour its
		// password the same way the campaign page does: only visitors holding
		// the post password cookie, or users who can edit the campaign, see it.
		if ( post_password_required( $campaign_id ) && ! current_user_can( 'edit_post', $campaign_id ) ) {
			return 0;
		}

		return $campaign_id;
	}

	/**
	 * Resolve the avatar URL for a donor shown in a campaign block.
	 *
	 * Returns the default Gravatar, then lets add-ons (e.g. the SureDonation
	 * Pro donor dashboard) substitute a donor-uploaded avatar via the
	 * `suredonation_donor_avatar_url` filter. Anonymous donors never expose a
	 * real email: the filter receives an empty email and the anonymous flag,
	 * and the avatar falls back to the generic "mystery person" image.
	 *
	 * @param string $email        Donor email.
	 * @param bool   $is_anonymous Whether the donation/donor is anonymous.
	 * @param int    $size         Avatar size in pixels.
	 * @return string Avatar URL.
	 * @since 1.0.0
	 */
	public static function donor_avatar_url( $email, $is_anonymous = false, $size = 80 ) {
		$email = $is_anonymous ? '' : (string) $email;

		// Anonymous donors use a constant seed so their email hash is not leaked.
		$avatar_url = (string) get_avatar_url(
			$is_anonymous ? 'anonymous' : $email,
			[
				'size'    => $size,
				'default' => 'mm',
			]
		);

		/**
		 * Filters the donor avatar URL shown in campaign blocks.
		 *
		 * Add-ons can substitute a donor-uploaded avatar for the default
		 * Gravatar. The email is empty for anonymous donors, so anonymity is
		 * preserved (no custom avatar should be resolved for them).
		 *
		 * @since 1.0.0
		 *
		 * @param string               $avatar_url Default avatar URL.
		 * @param array<string, mixed> $context    Donor context: email,
		 *                                          is_anonymous, size.
		 */
		return (string) apply_filters(
			'suredonation_donor_avatar_url',
			$avatar_url,
			[
				'email'        => $email,
				'is_anonymous' => (bool) $is_anonymous,
				'size'         => $size,
			]
		);
	}

	/**
	 * Build the default campaign page block layout.
	 *
	 * A full-bleed hero — the featured image as a cover with the campaign title
	 * overlaid — followed by two columns: goal, stats, description, recent
	 * donations and the donor wall on the left, and the donation form as a card
	 * alongside them on the right.
	 *
	 * Composed entirely from core blocks plus SureDonation's campaign display
	 * blocks. The 62/38 column split is block attributes — each column's
	 * "width" plus an inline flex-basis style, edited together below — while
	 * the card chrome, the mobile collapse and the narrow-sidebar field
	 * stacking are CSS (`src/blocks/campaign/style.scss`), so no display block
	 * needed changing to sit in a narrower column.
	 *
	 * @param int    $campaign_id  Campaign post ID.
	 * @param string $story_blocks Optional. Trusted, pre-built block markup placed
	 *                             after the description (a template's example
	 *                             story, see Campaign_Templates::build_story_blocks()).
	 * @return string Serialized block markup.
	 * @since 1.0.0
	 */
	public static function get_default_layout( $campaign_id, $story_blocks = '' ) {
		$campaign_id = absint( $campaign_id );
		$form_id     = Campaign_Cpt::get_default_form_id( $campaign_id );
		$excerpt     = (string) get_post_field( 'post_excerpt', $campaign_id );

		// The donations/donors blocks keep their button default (off), so the
		// "Donate" and "Join the list" buttons don't show on a new campaign. The
		// form already sits in the column alongside; the owner can still turn
		// either button on from the block's settings.
		//
		// There is deliberately no campaign-donate-button block: the form sits in
		// the column alongside, so a button scrolling to it would be dead UI.
		//
		// The cover carries no <img> — core's cover render callback substitutes
		// the featured image between the overlay span and the inner container.
		// The overlay colour is a custom one (inline background-color) rather than
		// the `black` preset, whose class is only defined by the global stylesheet
		// that some themes drop.
		//
		// With no featured image set, the cover still reserves its 420px and
		// renders as a flat dark band carrying the title. Accepted: the bundled
		// cause templates all sideload a hero, and shrinking it would mean a
		// `:has()` rule plus an !important to beat the inline min-height, for a
		// case the site owner fixes by setting a featured image. sizeSlug is "full" so a 420px full-bleed hero
		// requests the original upload rather than the "post-thumbnail" render_callback
		// falls back to (wp-includes/blocks/cover.php), which can be a small or
		// hard-cropped subsize upscaled to fill the hero. sizeSlug is not sourced
		// from the saved markup (no <img> is saved for a useFeaturedImage cover, so
		// there is no size-* class to change), so this does not alter saved HTML.
		$layout = '<!-- wp:cover {"useFeaturedImage":true,"dimRatio":60,"customOverlayColor":"#000000","minHeight":420,"minHeightUnit":"px","align":"full","className":"suredonation-campaign-hero","style":{"spacing":{"padding":{"top":"2.5rem","right":"0","bottom":"2.5rem","left":"0"}}},"layout":{"type":"default"},"sizeSlug":"full"} -->
<div class="wp-block-cover alignfull suredonation-campaign-hero" style="padding-top:2.5rem;padding-right:0;padding-bottom:2.5rem;padding-left:0;min-height:420px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-60 has-background-dim" style="background-color:#000000"></span><div class="wp-block-cover__inner-container"><!-- wp:post-title {"level":1} /--></div></div>
<!-- /wp:cover -->

<!-- wp:columns {"align":"wide","className":"suredonation-campaign-layout"} -->
<div class="wp-block-columns alignwide suredonation-campaign-layout"><!-- wp:column {"width":"62%","className":"suredonation-campaign-layout__main"} -->
<div class="wp-block-column suredonation-campaign-layout__main" style="flex-basis:62%"><!-- wp:group {"className":"suredonation-campaign-card"} -->
<div class="wp-block-group suredonation-campaign-card"><!-- wp:suredonation/campaign-goal {"campaignId":%campaignId%} /-->

<!-- wp:group {"className":"suredonation-campaign-layout__stats","layout":{"type":"flex","flexWrap":"wrap"}} -->
<div class="wp-block-group suredonation-campaign-layout__stats"><!-- wp:suredonation/campaign-stats {"campaignId":%campaignId%,"statistic":"donation-count"} /-->

<!-- wp:suredonation/campaign-stats {"campaignId":%campaignId%,"statistic":"average-donation"} /-->

<!-- wp:suredonation/campaign-stats {"campaignId":%campaignId%,"statistic":"top-donation"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->

%description_block%%story_block%<!-- wp:suredonation/campaign-social-sharing {"campaignId":%campaignId%} /-->

<!-- wp:suredonation/campaign-donations {"campaignId":%campaignId%} /-->

<!-- wp:suredonation/campaign-donors {"campaignId":%campaignId%} /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"38%","className":"suredonation-campaign-layout__aside"} -->
<div class="wp-block-column suredonation-campaign-layout__aside" style="flex-basis:38%"><!-- wp:group {"className":"suredonation-campaign-card suredonation-campaign-layout__form"} -->
<div class="wp-block-group suredonation-campaign-card suredonation-campaign-layout__form">%form_block%</div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->';

		// The donate anchor (`#suredonation-donation-form`) is rendered by the
		// donation-form block itself, so the group around it intentionally carries
		// no anchor of its own — setting one would duplicate the id on the page.
		// The campaign id is baked in with sprintf() here, in both branches: the
		// strtr() below fills tokens in $layout only, never inside a replacement.
		$form_block = $form_id
			? sprintf( '<!-- wp:suredonation/donation-form {"formId":%d,"campaignId":%d} /-->', $form_id, $campaign_id )
			: sprintf( '<!-- wp:suredonation/donation-form {"campaignId":%d} /-->', $campaign_id );

		// Build the description section only when there is one, so an empty
		// description doesn't leave a stray heading and paragraph. esc_html() is
		// the correct escaper for the paragraph's HTML text content: htmlspecialchars()
		// unconditionally encodes "<" and ">", so neither half of a block delimiter
		// can survive, whatever the excerpt contains. That guarantee is load-bearing
		// here — wp_kses_post() (what post_excerpt is sanitized with on save)
		// preserves HTML comments, so a stored excerpt legitimately can contain a
		// literal "<!-- wp:... -->", and esc_html() is the only thing standing
		// between that and the published page. Never relax it to wp_kses_post() or
		// drop it as "already sanitized".
		//
		// The heading is translated once, here, and then frozen into post_content
		// like every other string in a seeded layout — switching the site language
		// later will not retranslate it. That is inherent to seeding markup rather
		// than rendering it, and the user can edit the heading like any other block.
		$description_block = '';
		if ( '' !== trim( $excerpt ) ) {
			$description_block = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__( 'About this campaign', 'suredonation' ) . "</h2>\n<!-- /wp:heading -->\n\n"
				. "<!-- wp:paragraph -->\n<p>" . esc_html( $excerpt ) . "</p>\n<!-- /wp:paragraph -->\n\n";
		}

		// strtr() with an array makes a single pass and never rescans what it
		// has inserted, so neither the untrusted excerpt nor the story markup
		// can be rewritten by another token, whatever text they contain.
		//
		// $layout itself cannot be built with sprintf() — it contains literal
		// column widths ("62%", "38%") that PHP 8's sprintf() rejects with
		// `ValueError: Unknown format specifier`. Do not "simplify" this into
		// format specifiers.
		return strtr(
			$layout,
			[
				'%campaignId%'        => (string) $campaign_id,
				'%form_block%'        => $form_block,
				'%description_block%' => $description_block,
				'%story_block%'       => (string) $story_blocks,
			]
		) . "\n";
	}
}
