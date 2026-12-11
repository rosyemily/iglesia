<?php
/**
 * Helper Class - Utility functions for SureDonation
 *
 * @package SureDonation
 */

namespace SureDonation\Inc;

use SureDonation\Inc\API\Settings_API;
use SureDonation\Inc\Database\Tables\Donations;
use SureDonation\Inc\Emails\Email_Handler;
use SureDonation\Inc\Field_Validation;
use SureDonation\Inc\Payments\Payment_Helper;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper class.
 * Provides utility functions for the plugin.
 *
 * @since 0.0.1
 */
class Helper {
	/**
	 * Option name for all SureDonation settings.
	 *
	 * @since 0.0.1
	 */
	public const OPTION_NAME = 'suredonation_options';

	/**
	 * Campaign meta key name.
	 *
	 * @since 0.0.1
	 */
	public const SUREDONATION_CAMPAIGN_META_KEY = '_suredonation_campaign_meta';

	/**
	 * Opening tags that end foreign content inside an inline SVG.
	 *
	 * The HTML specification's "in foreign content" breakout list, which
	 * WordPress 7.2's sanitizer also uses (could_escape_foreign_content() in
	 * wp-includes/kses.php). normalize_inline_svg() stops at these. `<font>`
	 * only breaks out with a color, face or size attribute, so it's handled
	 * separately.
	 *
	 * @var string[]
	 * @since 1.7.5
	 */
	private const SVG_BREAKOUT_TAGS = [
		'B',
		'BIG',
		'BLOCKQUOTE',
		'BODY',
		'BR',
		'CENTER',
		'CODE',
		'DD',
		'DIV',
		'DL',
		'DT',
		'EM',
		'EMBED',
		'H1',
		'H2',
		'H3',
		'H4',
		'H5',
		'H6',
		'HEAD',
		'HR',
		'I',
		'IMG',
		'LI',
		'LISTING',
		'MENU',
		'META',
		'NOBR',
		'OL',
		'P',
		'PRE',
		'RUBY',
		'S',
		'SMALL',
		'SPAN',
		'STRONG',
		'STRIKE',
		'SUB',
		'SUP',
		'TABLE',
		'TT',
		'U',
		'UL',
		'VAR',
	];

	/**
	 * Deepest SVG element nesting normalize_inline_svg() balances. Deeper SVG
	 * is left unchanged.
	 *
	 * @since 1.7.5
	 */
	private const MAX_SVG_DEPTH = 512;

	/**
	 * Default campaign meta values.
	 *
	 * @since 0.0.1
	 * @var array<string, mixed>
	 */
	private static $campaign_meta_defaults = [
		'goal_type'         => 'raised_amount',
		'goal_amount'       => 0,
		'campaign_status'   => 'active',
		'email_settings'    => [],
		'require_terms'     => false,
		'terms_text'        => '',
		'thank_you_message' => '',
	];

	/**
	 * Get a value from the suredonation_options array.
	 *
	 * @param string $key           The key to retrieve.
	 * @param mixed  $default_value Default value if key doesn't exist.
	 * @return mixed
	 * @since 0.0.1
	 */
	public static function get_suredonation_option( $key, $default_value = null ) {
		$options = get_option( self::OPTION_NAME, [] );

		if ( ! is_array( $options ) ) {
			$options = [];
		}

		return array_key_exists( $key, $options ) ? $options[ $key ] : $default_value;
	}

	/**
	 * Update a value in the suredonation_options array.
	 *
	 * @param string $key   The key to update.
	 * @param mixed  $value The value to set.
	 * @return bool True on success, false on failure.
	 * @since 0.0.1
	 */
	public static function update_suredonation_option( $key, $value ) {
		$options = get_option( self::OPTION_NAME, [] );

		if ( ! is_array( $options ) ) {
			$options = [];
		}

		$options[ $key ] = $value;

		return update_option( self::OPTION_NAME, $options );
	}

	/**
	 * Whether honeypot spam protection is enabled in the global settings.
	 *
	 * @return bool True when the honeypot is enabled.
	 * @since 1.1.0
	 */
	public static function is_honeypot_enabled() {
		$spam_settings = self::get_suredonation_option( Settings_API::SPAM_OPTION_KEY, [] );

		return is_array( $spam_settings ) && ! empty( $spam_settings['honeypot'] );
	}

	/**
	 * Output the hidden honeypot field when spam protection is enabled.
	 *
	 * Genuine visitors never see or fill this hidden field, so it is submitted
	 * with an empty value. A filled value (a bot that auto-fills every input) or
	 * a missing field (a bot that strips unknown inputs) is flagged as spam at
	 * submission time.
	 *
	 * @return void
	 * @see Helper::is_honeypot_spam()
	 * @since 1.1.0
	 */
	public static function render_honeypot_field() {
		if ( ! self::is_honeypot_enabled() ) {
			return;
		}

		echo '<input type="hidden" name="suredonation_honeypot" value="" />';
	}

	/**
	 * Determine whether the current submission tripped the honeypot.
	 *
	 * Returns false when honeypot protection is disabled. When enabled, a real
	 * submission always carries the hidden field with an empty value; a missing
	 * field or any non-empty value is treated as spam.
	 *
	 * The honeypot field holds no sensitive data and is only inspected for
	 * emptiness. Nonce/referer verification is performed by the calling
	 * submission handler before this method runs.
	 *
	 * @return bool True when the submission should be rejected as spam.
	 * @since 1.1.0
	 */
	public static function is_honeypot_spam() {
		if ( ! self::is_honeypot_enabled() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the calling submission handler; value only checked for emptiness.
		if ( ! isset( $_POST['suredonation_honeypot'] ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- See note above.
		$value = sanitize_text_field( wp_unslash( $_POST['suredonation_honeypot'] ) );

		return '' !== $value;
	}

	/**
	 * Get all campaign meta as an array.
	 *
	 * @param int $campaign_id Campaign post ID.
	 * @return array<string, mixed> Campaign meta values.
	 * @since 0.0.1
	 */
	public static function get_campaign_meta( $campaign_id ) {
		$raw = get_post_meta( $campaign_id, self::SUREDONATION_CAMPAIGN_META_KEY, true );

		$meta = ! empty( $raw ) && is_string( $raw ) ? json_decode( $raw, true ) : [];

		if ( ! is_array( $meta ) ) {
			$meta = [];
		}

		return array_merge( self::$campaign_meta_defaults, $meta );
	}

	/**
	 * Get a single campaign meta value.
	 *
	 * @param int    $campaign_id Campaign post ID.
	 * @param string $key         Meta key within the campaign meta array.
	 * @param mixed  $default_value     Default value if not set.
	 * @return mixed
	 * @since 0.0.1
	 */
	public static function get_campaign_meta_value( $campaign_id, $key, $default_value = null ) {
		$meta = self::get_campaign_meta( $campaign_id );

		return $meta[ $key ] ?? $default_value;
	}

	/**
	 * Update campaign meta. Merges provided values with existing meta.
	 *
	 * @param int                  $campaign_id Campaign post ID.
	 * @param array<string, mixed> $values      Key-value pairs to update.
	 * @return bool|int Meta ID on success, false on failure.
	 * @since 0.0.1
	 */
	public static function update_campaign_meta( $campaign_id, $values ) {
		$meta = self::get_campaign_meta( $campaign_id );
		$meta = array_merge( $meta, $values );

		return update_post_meta( $campaign_id, self::SUREDONATION_CAMPAIGN_META_KEY, wp_json_encode( $meta ) );
	}

	/**
	 * Whether a (possibly nested) block tree contains a block of the given name.
	 *
	 * Walks parse_blocks() output, descending into innerBlocks so a block nested
	 * inside a layout wrapper (Group/Columns) is still found. Note that a block
	 * inside a synced pattern is not reachable: those parse as `core/block` with
	 * no innerBlocks.
	 *
	 * Lives here rather than on Form_Renderer or Payment_Helper — both need it,
	 * they sit in unrelated namespaces, and this is a generic block utility with
	 * no rendering or payment semantics.
	 *
	 * @param array<int|string, mixed> $blocks Parsed blocks (parse_blocks output).
	 * @param string                   $target Block name to look for.
	 * @return bool
	 * @since 1.5.1
	 */
	public static function block_tree_contains( $blocks, $target ) {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( isset( $block['blockName'] ) && $block['blockName'] === $target ) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && self::block_tree_contains( $block['innerBlocks'], $target ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks if current value is string or else returns default value
	 *
	 * @param mixed $data data which need to be checked if is string.
	 * @return string
	 * @since 0.0.1
	 */
	public static function get_string_value( $data ) {
		if ( is_scalar( $data ) ) {
			return (string) $data;
		}
		if ( is_object( $data ) && method_exists( $data, '__toString' ) ) {
			return $data->__toString();
		}
		if ( is_null( $data ) ) {
			return '';
		}
			return '';
	}

	/**
	 * Neutralise shortcode delimiters in already-escaped output.
	 *
	 * HTML escaping (esc_html(), wp_kses_post()) keeps `[` and `]`, so visitor
	 * supplied text printed by a block that renders inside post content would
	 * be executed by the_content's do_shortcode() (priority 11, after do_blocks()
	 * at 9). The numeric entities display as the same literal brackets. The
	 * zero-padded form is the one wp_kses_normalize_entities() produces and the
	 * one unescape_invalid_shortcodes() never turns back into a bracket.
	 *
	 * @param string $html Escaped markup.
	 * @return string Markup with every `[` and `]` replaced by its entity.
	 * @since 1.7.2
	 */
	public static function escape_shortcode_delimiters( $html ) {
		return str_replace( [ '[', ']' ], [ '&#091;', '&#093;' ], $html );
	}

	/**
	 * Checks if current value is number or else returns default value
	 *
	 * @param mixed $value data which need to be checked if is string.
	 * @param int   $base value can be set is $data is not a string, defaults to empty string.
	 * @return int
	 * @since 0.0.1
	 */
	public static function get_integer_value( $value, $base = 10 ) {
		if ( is_numeric( $value ) ) {
			return (int) $value;
		}
		if ( is_string( $value ) ) {
			$trimmed_value = trim( $value );
			return intval( $trimmed_value, $base );
		}
			return 0;
	}

	/**
	 * Safely converts a mixed value to float
	 *
	 * @param mixed $value         The value to convert.
	 * @param float $default_value Default value if conversion fails.
	 * @return float
	 * @since 0.0.1
	 */
	public static function get_float_value( $value, $default_value = 0.0 ) {
		if ( is_numeric( $value ) ) {
			return (float) $value;
		}
		return $default_value;
	}

	/**
	 * Safely get array value with type checking
	 *
	 * @param mixed                $value         The value to check.
	 * @param array<string, mixed> $default_value Default value if not an array.
	 * @return array<string, mixed>
	 * @since 0.0.1
	 */
	public static function get_array_value( $value, $default_value = [] ) {
		return is_array( $value ) ? $value : $default_value;
	}

	/**
	 * Check if current user has required capability.
	 *
	 * @param string       $capability Capability to check (default: 'manage_options').
	 * @param array<mixed> $args Additional arguments for capability check.
	 * @return bool True if user has capability.
	 * @since 0.0.1
	 */
	public static function current_user_can( $capability = '', $args = [] ) {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}

		if ( ! is_string( $capability ) || empty( $capability ) ) {
			$capability = 'manage_options';
		}

		return ! empty( $args )
			? current_user_can( $capability, ...$args )
			: current_user_can( $capability );
	}

	/**
	 * Capability map for the plugin's post types (donation forms and campaigns).
	 *
	 * Every primitive write capability resolves to `manage_options`, the
	 * capability that gates every SureDonation screen, REST route and meta
	 * field, including core's `/wp/v2/<post-type>` routes. Pass with
	 * `map_meta_cap => true` so the meta
	 * capabilities (`edit_post`, `delete_post`, `publish_post`, ...) keep their
	 * ownership and status logic. `read` stays `read`, so published campaigns
	 * remain readable. Core maps `wp_template` the same way, except that it
	 * also locks `read` (to `edit_theme_options`); campaigns must stay public.
	 * Sites that want to delegate access can still change the map through
	 * core's `register_post_type_args` filter.
	 *
	 * @return array<string, string> Primitive capability => required capability.
	 * @since 1.7.2
	 */
	public static function get_post_type_capabilities() {
		$capabilities = [];

		foreach (
			[
				'create_posts',
				'edit_posts',
				'edit_others_posts',
				'edit_private_posts',
				'edit_published_posts',
				'publish_posts',
				'delete_posts',
				'delete_others_posts',
				'delete_private_posts',
				'delete_published_posts',
				'read_private_posts',
			] as $primitive
		) {
			$capabilities[ $primitive ] = 'manage_options';
		}

		$capabilities['read'] = 'read';

		return $capabilities;
	}

	/**
	 * Whether the current user can manage the plugin's forms and campaigns:
	 * the capability the form post type maps `edit_posts` to. Use this, never
	 * a generic `edit_posts` check, to decide who sees editor-only notices.
	 *
	 * Reads the registered post type object, so a site that remaps the
	 * capabilities through `register_post_type_args` gets notices that agree
	 * with what the post type allows; falls back to the default map before
	 * the post type is registered.
	 *
	 * @return bool
	 * @since 1.7.2
	 */
	public static function current_user_can_edit_forms() {
		$post_type  = get_post_type_object( \SureDonation\Inc\Post_Types\Donation_Form::POST_TYPE );
		$capability = $post_type instanceof \WP_Post_Type && is_string( $post_type->cap->edit_posts ?? null )
			? $post_type->cap->edit_posts
			: self::get_post_type_capabilities()['edit_posts'];

		return self::current_user_can( $capability );
	}

	/**
	 * Join an array of strings into a single string, filtering out empty values.
	 *
	 * @param array<string> $strings Array of strings to join.
	 * @param string        $glue    Separator to use (default: ' ').
	 * @return string Joined string.
	 * @since 0.0.1
	 */
	public static function join_strings( $strings, $glue = ' ' ) {
		if ( ! is_array( $strings ) ) {
			return '';
		}

		$filtered = array_filter(
			$strings,
			static function ( $item ) {
				return is_string( $item ) && '' !== trim( $item );
			}
		);

		return implode( $glue, array_map( 'trim', $filtered ) );
	}

	/**
	 * Process blocks to generate unique slugs for SureDonation blocks.
	 *
	 * Recursively processes all blocks and generates slugs for those that
	 * don't have one set. Ensures all slugs are unique within the form.
	 *
	 * @param array<mixed>       $blocks   The blocks to process.
	 * @param array<string>      $slugs    Array of existing slugs (keyed by block_id).
	 * @param bool               $updated  Whether any blocks were updated.
	 * @param string             $prefix   Optional prefix for nested blocks.
	 * @param array<string>|null $reserved Every slug already present anywhere in the
	 *                                     tree, collected once on the outermost call.
	 *                                     Internal; callers pass null.
	 * @return array{0: array<mixed>, 1: array<string>, 2: bool} Processed blocks, slugs, and updated flag.
	 * @since 0.0.1
	 */
	public static function process_blocks( $blocks, $slugs = [], $updated = false, $prefix = '', $reserved = null ) {
		// Uniqueness is checked against $slugs, which only accumulates blocks
		// walked SO FAR — so a new block inserted ABOVE an existing one could
		// mint a slug the later block already owns. Both then post under one
		// key in donation_data['fields'] and one silently overwrites the other.
		// Collecting the whole tree up front closes that; the walk below still
		// adds each slug as it goes, so blocks minted in this pass are covered
		// by $slugs while pre-existing ones are covered here.
		if ( null === $reserved ) {
			$reserved = self::collect_existing_slugs( $blocks );
		}

		if ( ! is_array( $blocks ) ) {
			return [ [], $slugs, $updated ];
		}
		foreach ( $blocks as $index => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			// Skip non-SureDonation blocks.
			if ( ! isset( $block['blockName'] ) || ! is_string( $block['blockName'] ) || strpos( $block['blockName'], 'suredonation/' ) !== 0 ) {
				// Process inner blocks if any.
				if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
					[ $blocks[ $index ]['innerBlocks'], $slugs, $updated ] = self::process_blocks( $block['innerBlocks'], $slugs, $updated, $prefix, $reserved );
				}
				continue;
			}

			// Skip if no attrs or slug is already set and block_id is in slugs array.
			if (
				! isset( $block['attrs'] ) ||
				! is_array( $block['attrs'] ) ||
				(
					! empty( $block['attrs']['slug'] ) &&
					isset( $block['attrs']['block_id'] ) &&
					isset( $slugs[ $block['attrs']['block_id'] ] )
				)
			) {
				// Process inner blocks if any.
				if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
					[ $blocks[ $index ]['innerBlocks'], $slugs, $updated ] = self::process_blocks( $block['innerBlocks'], $slugs, $updated, $prefix, $reserved );
				}
				continue;
			}

			// Generate slug if empty.
			if ( empty( $block['attrs']['slug'] ) ) {
				$blocks[ $index ]['attrs']['slug'] = self::generate_unique_block_slug( $block, array_merge( $slugs, $reserved ), $prefix );
				$updated                           = true;
			}

			// Track the slug if block_id is set.
			if ( isset( $block['attrs']['block_id'] ) ) {
				$slugs[ $block['attrs']['block_id'] ] = $blocks[ $index ]['attrs']['slug'];
			}

			// Process inner blocks recursively.
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				[ $blocks[ $index ]['innerBlocks'], $slugs, $updated ] = self::process_blocks(
					$block['innerBlocks'],
					$slugs,
					$updated,
					$blocks[ $index ]['attrs']['slug'],
					$reserved
				);
			}
		}

		return [ $blocks, $slugs, $updated ];
	}

	/**
	 * Collect every slug already present in a block tree.
	 *
	 * Walks inner blocks too, and deliberately ignores block_id: the result is
	 * consumed only as a list of taken slug values by generate_unique_slug(),
	 * so a block carrying a slug but no block_id still reserves its name.
	 *
	 * @param array<mixed> $blocks The blocks to scan.
	 * @return array<string> Slugs already in use, as a flat list.
	 * @since 1.7.0
	 */
	private static function collect_existing_slugs( $blocks ) {
		if ( ! is_array( $blocks ) ) {
			return [];
		}

		$found = [];

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			if ( isset( $block['attrs']['slug'] ) && is_string( $block['attrs']['slug'] ) && '' !== $block['attrs']['slug'] ) {
				$found[] = $block['attrs']['slug'];
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$found = array_merge( $found, self::collect_existing_slugs( $block['innerBlocks'] ) );
			}
		}

		return $found;
	}

	/**
	 * Generates a unique slug based on the provided block and existing slugs.
	 *
	 * @param array<mixed>  $block  The block data.
	 * @param array<string> $slugs  The array of existing slugs.
	 * @param string        $prefix Optional prefix for nested blocks.
	 * @return string The generated unique block slug.
	 * @since 0.0.1
	 */
	public static function generate_unique_block_slug( $block, $slugs, $prefix = '' ) {
		$from_block_name = is_string( $block['blockName'] ?? '' ) ? str_replace( 'suredonation/', '', $block['blockName'] ) : '';
		$slug            = $from_block_name;

		// Use label if available.
		if ( ! empty( $block['attrs']['label'] ) && is_string( $block['attrs']['label'] ) ) {
			$slug = sanitize_title( $block['attrs']['label'] );

			// A non-Latin label (Japanese, Chinese, Cyrillic) percent-encodes
			// through sanitize_title() into something like "%e6%8d%90%e8%b5%a0",
			// which is unreadable as a {field_<slug>} smart tag and awkward as a
			// CSV column header. Fall back to the block name for a stable ASCII
			// slug. Matches how SureForms handles the same case.
			if ( false !== strpos( $slug, '%' ) ) {
				$slug = $from_block_name;
			}
		}

		// Add prefix for nested blocks.
		if ( ! empty( $prefix ) ) {
			$slug = $prefix . '-' . $slug;
		}

		return self::generate_unique_slug( $slug, $slugs );
	}

	/**
	 * Ensures that the slug is unique.
	 *
	 * If the slug is already taken, it appends a number to make it unique.
	 *
	 * @param string        $slug  The slug to make unique.
	 * @param array<string> $slugs Array of existing slugs.
	 * @return string The unique slug.
	 * @since 0.0.1
	 */
	public static function generate_unique_slug( $slug, $slugs ) {
		$slug = sanitize_title( $slug );

		// Check if slug exists in the array values.
		if ( ! in_array( $slug, $slugs, true ) ) {
			return $slug;
		}

		// Append a number to make it unique.
		$index = 1;
		while ( in_array( $slug . '-' . $index, $slugs, true ) ) {
			++$index;
		}

		return $slug . '-' . $index;
	}

	/**
	 * Generate a unique block ID for a server-created block.
	 *
	 * Mirrors the client-side generateBlockId() used in each block's edit.js
	 * (a 7-character base36 string). Blocks created programmatically (e.g. the
	 * default form auto-generated when a campaign is published) never run the
	 * editor, so they would otherwise have no block_id. The server-side payment
	 * validation config is keyed on block_id, so without one no config is stored
	 * and donations fail with "Invalid form configuration." until the form is
	 * opened and saved in the editor.
	 *
	 * @return string A 7-character base36 identifier.
	 * @since 1.1.1
	 */
	public static function generate_block_id() {
		$chars    = '0123456789abcdefghijklmnopqrstuvwxyz';
		$block_id = '';
		for ( $i = 0; $i < 7; $i++ ) {
			$block_id .= $chars[ wp_rand( 0, 35 ) ];
		}
		return $block_id;
	}

	/**
	 * Get client IP address for logging purposes.
	 *
	 * Uses REMOTE_ADDR only — forwarded headers (HTTP_X_FORWARDED_FOR,
	 * HTTP_CLIENT_IP) are deliberately ignored because they are trivially
	 * spoofable. Note: behind a proxy/CDN that does not restore the real client
	 * IP, this returns the proxy's address. Suitable for informational logging
	 * and best-effort geolocation only — do NOT use for security-critical IP
	 * validation.
	 *
	 * @return string Client IP address.
	 * @since 0.0.1
	 */
	public static function get_client_ip() {
		// Only trust REMOTE_ADDR — proxy headers (HTTP_X_FORWARDED_FOR, HTTP_CLIENT_IP)
		// are trivially spoofable and should not be used for logging or security.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}

		return '';
	}

	/**
	 * Every active plugin's path, including network-activated ones.
	 *
	 * A network-activated plugin is not in a subsite's active_plugins, and the
	 * plugins callers look for this way - SMTP, caching - are exactly the kind a
	 * network administrator activates once for every site.
	 *
	 * @since 1.7.3
	 * @return array<int,string> Plugin paths relative to the plugins directory.
	 */
	public static function get_active_plugin_paths() {
		$active_plugins = (array) get_option( 'active_plugins', [] );

		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) );
		}

		return array_values( array_filter( array_map( [ self::class, 'get_string_value' ], $active_plugins ) ) );
	}

	/**
	 * Per-IP rate limiter for public (unauthenticated) submission endpoints.
	 *
	 * Uses a short-lived transient bucket keyed by action + client IP to
	 * throttle abuse (card-testing, DB/email flooding) on nopriv AJAX handlers.
	 * When the client IP cannot be determined the request is allowed, so
	 * legitimate donors are never blocked by a missing IP.
	 *
	 * @param string $action Unique action identifier namespacing the bucket.
	 * @param int    $max    Maximum attempts permitted within the window.
	 * @param int    $window Window length in seconds.
	 * @return bool True if the request is within limits; false if the limit is exceeded.
	 * @since 1.1.0
	 */
	public static function check_rate_limit( $action, $max = 15, $window = MINUTE_IN_SECONDS ) {
		$ip = self::get_client_ip();
		if ( '' === $ip ) {
			return true;
		}

		$key   = 'suredonation_rl_' . md5( (string) $action . '|' . $ip );
		$count = (int) get_transient( $key );

		if ( $count >= $max ) {
			return false;
		}

		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Get sanitized request metadata (user agent and referer).
	 *
	 * @return array{user_agent: string, referer_url: string} Request metadata.
	 * @since 1.0.0
	 */
	public static function get_request_meta() {
		return [
			'user_agent'  => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'referer_url' => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
		];
	}

	/**
	 * Get allowed HTML tags for form markup.
	 *
	 * The wp_kses_post() doesn't allow form elements, so we need a custom allowed tags array.
	 * This is safe because the markup is generated internally by trusted code that already
	 * escapes user input with esc_attr(), esc_html(), etc.
	 *
	 * @return array<string, array<string, bool>> Allowed HTML tags and attributes.
	 * @since 0.0.1
	 */
	public static function get_allowed_form_html() {
		// Note: data-* wildcard doesn't work in wp_kses, so we list each data attribute explicitly.
		$common_data_attrs = [
			'data-block-id'                           => true,
			'data-form-id'                            => true,
			'data-gateway'                            => true,
			'data-stripe-key'                         => true,
			'data-stripe-locale'                      => true,
			'data-currency'                           => true,
			'data-payment-mode'                       => true,
			'data-amount-type'                        => true,
			'data-fixed-amount'                       => true,
			'data-payment-type'                       => true,
			'data-customer-name-field'                => true,
			'data-customer-email-field'               => true,
			'data-nonce'                              => true,
			'data-variable-amount-field'              => true,
			'data-minimum-amount'                     => true,
			'data-subscription-plan-name'             => true,
			'data-subscription-interval'              => true,
			'data-subscription-billing-cycles'        => true,
			// Dual-mode ("both") payment block: per-choice amount configuration read by
			// the chooser when the donor switches between one-time and recurring.
			'data-original-payment-type'              => true,
			'data-default-payment-choice'             => true,
			'data-one-time-amount-type'               => true,
			'data-one-time-fixed-amount'              => true,
			'data-one-time-minimum-amount'            => true,
			'data-one-time-variable-amount-field'     => true,
			'data-subscription-amount-type'           => true,
			'data-subscription-fixed-amount'          => true,
			'data-subscription-minimum-amount'        => true,
			'data-subscription-variable-amount-field' => true,
			'data-currency-symbol'                    => true,
			'data-message-format'                     => true,
			'data-payment-methods'                    => true,
			'data-payment-available'                  => true,
			'data-method'                             => true,
			'data-slug'                               => true,
			'data-required'                           => true,
			'data-fee-percentage'                     => true,
			'data-fee-fixed'                          => true,
			'data-fee-mode'                           => true,
			'data-gateway-fees'                       => true,
			'data-invalid-email-msg'                  => true,
			'data-invalid-url-msg'                    => true,
			'data-sd-mask'                            => true,
			'data-custom-sd-mask'                     => true,
			// Dropdown (tom-select) field.
			'data-multiple'                           => true,
			'data-searchable'                         => true,
			'data-preselected'                        => true,
			'data-min-selection'                      => true,
			'data-max-selection'                      => true,
			'data-placeholder'                        => true,
			// Currency switcher: the hook free fires inside the amount block is
			// echoed into markup this allowlist then filters, so an extension's
			// attributes have to be named here or the control renders inert.
			'data-sd-currency-switcher'               => true,
			'data-sd-currency-select'                 => true,
			'data-currencies'                         => true,
			'data-base-currency'                      => true,
			// Phone (intl-tel-input) field.
			'data-default-country'                    => true,
			'data-auto-country'                       => true,
			'data-enable-country-filter'              => true,
			'data-country-filter-type'                => true,
			'data-include-countries'                  => true,
			'data-exclude-countries'                  => true,
		];

		$allowed = [
			'div'        => array_merge(
				[
					'id'              => true,
					'class'           => true,
					'style'           => true,
					'role'            => true,
					'tabindex'        => true,
					'aria-live'       => true,
					'aria-atomic'     => true,
					'aria-hidden'     => true,
					'aria-labelledby' => true,
					'aria-label'      => true,
					// The dual-mode payment chooser hides the inactive amount panel with
					// `hidden`; without it here kses strips the attribute and both panels
					// render at once.
					'hidden'          => true,
				],
				$common_data_attrs
			),
			'form'       => array_merge(
				[
					'id'     => true,
					'class'  => true,
					'method' => true,
					'action' => true,
				],
				$common_data_attrs
			),
			'fieldset'   => [
				'id'    => true,
				'class' => true,
			],
			'legend'     => [
				'id'    => true,
				'class' => true,
			],
			'label'      => [
				'id'    => true,
				'class' => true,
				'for'   => true,
			],
			'input'      => array_merge(
				[
					'id'               => true,
					'class'            => true,
					'type'             => true,
					'name'             => true,
					'value'            => true,
					'placeholder'      => true,
					'min'              => true,
					'max'              => true,
					'step'             => true,
					'maxlength'        => true,
					'checked'          => true,
					'disabled'         => true,
					'readonly'         => true,
					'required'         => true,
					'tabindex'         => true,
					'autocomplete'     => true,
					'inputmode'        => true,
					'aria-describedby' => true,
					'aria-required'    => true,
					'aria-hidden'      => true,
					// Payment-type chooser radios point at the amount panel they reveal.
					'aria-controls'    => true,
				],
				$common_data_attrs
			),
			'button'     => array_merge(
				[
					'id'       => true,
					'class'    => true,
					'type'     => true,
					'disabled' => true,
				],
				$common_data_attrs
			),
			'select'     => array_merge(
				[
					'id'               => true,
					'class'            => true,
					'name'             => true,
					'disabled'         => true,
					'required'         => true,
					'multiple'         => true,
					'tabindex'         => true,
					'autocomplete'     => true,
					'aria-describedby' => true,
					'aria-required'    => true,
				],
				$common_data_attrs
			),
			'option'     => [
				'value'    => true,
				'class'    => true,
				'selected' => true,
				'disabled' => true,
			],
			'textarea'   => array_merge(
				[
					'id'               => true,
					'class'            => true,
					'name'             => true,
					'rows'             => true,
					'cols'             => true,
					'placeholder'      => true,
					'maxlength'        => true,
					'disabled'         => true,
					'readonly'         => true,
					'required'         => true,
					'aria-describedby' => true,
					'aria-required'    => true,
				],
				$common_data_attrs
			),
			'span'       => array_merge(
				[
					'id'          => true,
					'class'       => true,
					'style'       => true,
					'aria-hidden' => true,
				],
				$common_data_attrs
			),
			'p'          => [
				'id'    => true,
				'class' => true,
				'style' => true,
				'role'  => true,
			],
			'h1'         => [
				'id'    => true,
				'class' => true,
			],
			'h2'         => [
				'id'    => true,
				'class' => true,
			],
			'h3'         => [
				'id'    => true,
				'class' => true,
			],
			'h4'         => [
				'id'    => true,
				'class' => true,
			],
			'h5'         => [
				'id'    => true,
				'class' => true,
			],
			'h6'         => [
				'id'    => true,
				'class' => true,
			],
			'a'          => [
				'id'     => true,
				'class'  => true,
				'href'   => true,
				'target' => true,
				'rel'    => true,
				'style'  => true,
			],
			'strong'     => [
				'class' => true,
			],
			'em'         => [
				'class' => true,
			],
			'ol'         => [
				'class' => true,
			],
			'ul'         => [
				'class' => true,
			],
			'li'         => [
				'class' => true,
			],
			'br'         => [],
			'hr'         => [
				'class' => true,
			],
			// img/figure/figcaption back the Image block (inc/blocks/image) — the
			// render depends on these entries, so don't drop them in a cleanup.
			'img'        => [
				'src'              => true,
				'fetchpriority'    => true,
				'srcset'           => true,
				'sizes'            => true,
				'alt'              => true,
				'class'            => true,
				'style'            => true,
				'width'            => true,
				'height'           => true,
				'loading'          => true,
				'decoding'         => true,
				'title'            => true,
				// Lazy-load optimizers (WP Rocket, Perfmatters, Optimole, the
				// Bricks theme, …) rewrite wp_get_attachment_image() output into
				// these data-* attributes with a data: placeholder in src; allow
				// them so kses doesn't strip the real URLs the lazy JS swaps back.
				'data-src'         => true,
				'data-srcset'      => true,
				'data-sizes'       => true,
				'data-lazy-src'    => true,
				'data-lazy-srcset' => true,
				'data-lazy-sizes'  => true,
			],
			'figure'     => [
				'class' => true,
			],
			'figcaption' => [
				'class' => true,
			],
			'svg'        => [
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'fill'        => true,
				'xmlns'       => true,
				'aria-hidden' => true,
			],
			'circle'     => [
				'cx'           => true,
				'cy'           => true,
				'r'            => true,
				'stroke'       => true,
				'stroke-width' => true,
				'fill'         => true,
			],
			'rect'       => [
				'x'            => true,
				'y'            => true,
				'width'        => true,
				'height'       => true,
				'rx'           => true,
				'stroke'       => true,
				'stroke-width' => true,
			],
			'path'       => [
				'class'           => true,
				'd'               => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'fill'            => true,
			],
		];

		/**
		 * Filter the allowed HTML tags/attributes for SureDonation form markup.
		 *
		 * Lets extensions (e.g. the SureDonation Pro date/time pickers) permit the
		 * extra tags or data attributes their fields render.
		 *
		 * @since 1.1.1
		 * @param array<string, array<string, bool>> $allowed Allowed tags/attributes.
		 */
		return apply_filters( 'suredonation_allowed_form_html', $allowed );
	}

	/**
	 * Get the nonce action string for a donation form.
	 *
	 * Shared between block render and shortcode render to ensure the nonce
	 * action is always consistent.
	 *
	 * @param int $campaign_id Campaign ID (0 for standalone forms).
	 * @return string Nonce action string.
	 * @since 1.0.0
	 */
	public static function get_donation_nonce_action( $campaign_id ) {
		// Note: This nonce is printed in the form markup but no longer verified; the
		// legacy form POST handler that checked it was removed (#537). Stripe and
		// Offline AJAX handlers use a separate fixed nonce action
		// 'suredonation_donation_form' generated in payment-markup.php.
		return $campaign_id ? 'suredonation_donation_' . $campaign_id : 'suredonation_donation_standalone';
	}

	/**
	 * Get form payment settings from post meta.
	 *
	 * Shared between the block and shortcode render paths to build
	 * the `window.suredonationPayment` frontend configuration object.
	 *
	 * @param int $form_id Form post ID.
	 * @return array<string, mixed> Payment settings array.
	 * @since 1.0.0
	 */
	public static function get_form_payment_settings( $form_id ) {
		$data = self::get_form_confirmation_settings( $form_id );

		// Map confirmation type to frontend format.
		$confirmation_type = 'message';
		$redirect_url      = '';
		if ( 'custom url' === $data['confirmation_type'] ) {
			$confirmation_type = 'redirect';
			$redirect_url      = $data['custom_url'];
		} elseif ( 'different page' === $data['confirmation_type'] ) {
			$confirmation_type = 'redirect';
			$redirect_url      = $data['page_url'];
		}

		$success_message = ! empty( $data['message'] )
			? $data['message']
			: esc_html__( 'Thank you for your donation!', 'suredonation' );

		return [
			'ajaxUrl'                => admin_url( 'admin-ajax.php' ),
			'confirmationType'       => $confirmation_type,
			'successTitle'           => esc_html__( 'Thank You!', 'suredonation' ),
			'successMessage'         => self::kses_post_svg_safe( $success_message ),
			// Shown when payment succeeded at the gateway but our server-side
			// finalize did not complete; the webhook will finalize it, so the
			// donor must not be prompted to pay again.
			'processingMessage'      => esc_html__( 'Payment received. We are finalizing your donation and will email you a confirmation shortly. Please do not pay again.', 'suredonation' ),
			// Shown when the card form itself could not be rendered — almost
			// always because the connected Stripe account is not allowed to
			// charge cards. Deliberately says nothing about the account: the
			// cause is the site's to fix, and the gateway's own wording would
			// put its account state on a public page.
			'cardUnavailableMessage' => esc_html__( 'Card payments are unavailable right now. Please choose another payment method or contact the site owner.', 'suredonation' ),
			'redirectUrl'            => ! empty( $redirect_url ) ? esc_url( self::get_string_value( $redirect_url ) ) : '',
			'submissionAction'       => $data['submission_action'],
			// translators: %s: formatted fee amount with currency symbol.
			'feeIncludesText'        => __( '(includes %s processing fee)', 'suredonation' ),
			'amountPlaceholder'      => __( 'Complete the form to view the amount.', 'suredonation' ),
			// Shown when a failed recurring confirmation forces the Stripe
			// Payment Element to rebuild after switching to one-time — see
			// StripeGateway.updatePaymentType(). Assigned via textContent
			// (GatewayBase.showError()), which doesn't decode HTML entities,
			// so this must not be esc_html__() or an apostrophe in
			// translation would render as the literal "&#039;".
			'reenterCardMessage'     => __( 'Please re-enter your card details to continue.', 'suredonation' ),
			// Currency symbol placement for client-side amount/fee formatting.
			'currencySignPosition'   => Payment_Helper::get_currency_sign_position(),
			// Whether the browser should report donation failures. A hint only:
			// this is localized into HTML a page cache can hold for a full TTL,
			// so the endpoint re-checks the setting itself and this flag exists
			// only to keep a site that switched logging off from making the
			// request at all. wp_localize_script() stringifies booleans, so this
			// arrives as "1" or "" and must be read for truthiness, never
			// compared against true.
			'loggingEnabled'         => Debug_Log::is_enabled(),
		];
	}

	/**
	 * Get form confirmation settings from post meta.
	 *
	 * Reads from consolidated _suredonation_form_confirmation meta key.
	 *
	 * @param int $form_id Form post ID.
	 * @return array<string, string> Confirmation settings with defaults applied.
	 * @since 1.0.0
	 */
	public static function get_form_confirmation_settings( $form_id ) {
		$defaults = [
			'confirmation_type' => 'same page',
			'message'           => '',
			'submission_action' => 'hide form',
			'custom_url'        => '',
			'page_url'          => '',
		];

		$raw = get_post_meta( $form_id, '_suredonation_form_confirmation', true );

		if ( ! empty( $raw ) && is_string( $raw ) ) {
			$data = json_decode( $raw, true );
			if ( is_array( $data ) ) {
				return wp_parse_args( $data, $defaults );
			}
		}

		return $defaults;
	}

	/**
	 * Get smart tags definitions grouped by context.
	 *
	 * Centralized source of truth for all smart tag lists used across
	 * admin UI, form editor, and email settings.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Smart tags grouped by context.
	 * @since 1.0.0
	 */
	public static function get_smart_tags() {
		$confirmation_tags = [
			[
				'tag'   => '{donor_name}',
				'title' => __( 'Donor Name', 'suredonation' ),
			],
			[
				'tag'   => '{donor_email}',
				'title' => __( 'Donor Email', 'suredonation' ),
			],
			[
				'tag'   => '{amount}',
				'title' => __( 'Donation Amount', 'suredonation' ),
			],
			[
				'tag'   => '{campaign_name}',
				'title' => __( 'Campaign Name', 'suredonation' ),
			],
			[
				'tag'   => '{donation_date}',
				'title' => __( 'Donation Date', 'suredonation' ),
			],
			[
				'tag'   => '{transaction_id}',
				'title' => __( 'Transaction ID', 'suredonation' ),
			],
			[
				'tag'   => '{payment_method}',
				'title' => __( 'Payment Method', 'suredonation' ),
			],
			[
				'tag'   => '{site_title}',
				'title' => __( 'Site Title', 'suredonation' ),
			],
			[
				'tag'   => '{donation_total}',
				'title' => __( 'Donation Total', 'suredonation' ),
			],
			[
				'tag'   => '{payment_status}',
				'title' => __( 'Payment Status', 'suredonation' ),
			],
			[
				'tag'   => '{donation_receipt}',
				'title' => __( 'Donation Receipt', 'suredonation' ),
			],
			[
				'tag'   => '{success_badge}',
				'title' => __( 'Success Badge', 'suredonation' ),
			],
		];

		$smart_tags = [
			'confirmation'         => $confirmation_tags,
			'email'                => array_merge(
				$confirmation_tags,
				[
					[
						'tag'   => '{admin_email}',
						'title' => __( 'Admin Email', 'suredonation' ),
					],
					[
						'tag'   => '{site_url}',
						'title' => __( 'Site URL', 'suredonation' ),
					],
					[
						'tag'   => '{admin_url}',
						'title' => __( 'Admin URL', 'suredonation' ),
					],
					[
						'tag'   => '{offline_instructions}',
						'title' => __( 'Offline Instructions', 'suredonation' ),
					],
				]
			),
			'email_grouped'        => [
				[
					'label' => __( 'Donation Tags', 'suredonation' ),
					'tags'  => [
						[
							'tag'   => '{donor_name}',
							'title' => __( 'Donor Name', 'suredonation' ),
						],
						[
							'tag'   => '{donor_email}',
							'title' => __( 'Donor Email', 'suredonation' ),
						],
						[
							'tag'   => '{amount}',
							'title' => __( 'Donation Amount', 'suredonation' ),
						],
						[
							'tag'   => '{campaign_name}',
							'title' => __( 'Campaign Name', 'suredonation' ),
						],
						[
							'tag'   => '{donation_date}',
							'title' => __( 'Donation Date', 'suredonation' ),
						],
						[
							'tag'   => '{transaction_id}',
							'title' => __( 'Transaction ID', 'suredonation' ),
						],
						[
							'tag'   => '{payment_method}',
							'title' => __( 'Payment Method', 'suredonation' ),
						],
						[
							'tag'   => '{refund_amount}',
							'title' => __( 'Refund Amount', 'suredonation' ),
						],
						[
							'tag'      => '{form_fields}',
							'title'    => __( 'Form Fields', 'suredonation' ),
							// Resolves to a block-level receipt card. The editor
							// offers this same list for Subject, From Name and
							// Reply-To, all of which are run through
							// process_smart_tags() — inserting it there would put
							// raw markup in a mail header. Body editor only.
							'bodyOnly' => true,
						],
					],
				],
				[
					'label' => __( 'General Tags', 'suredonation' ),
					'tags'  => [
						[
							'tag'   => '{site_title}',
							'title' => __( 'Site Title', 'suredonation' ),
						],
						[
							'tag'   => '{admin_email}',
							'title' => __( 'Admin Email', 'suredonation' ),
						],
						[
							'tag'   => '{site_url}',
							'title' => __( 'Site URL', 'suredonation' ),
						],
						[
							'tag'   => '{admin_url}',
							'title' => __( 'Admin URL', 'suredonation' ),
						],
						[
							'tag'   => '{offline_instructions}',
							'title' => __( 'Offline Instructions', 'suredonation' ),
						],
					],
				],
			],
			'offline_instructions' => [
				[
					'tag'   => '{campaign_name}',
					'title' => __( 'Campaign Name', 'suredonation' ),
				],
				[
					'tag'   => '{site_title}',
					'title' => __( 'Site Title', 'suredonation' ),
				],
				[
					'tag'   => '{site_url}',
					'title' => __( 'Site URL', 'suredonation' ),
				],
				[
					'tag'   => '{admin_email}',
					'title' => __( 'Admin Email', 'suredonation' ),
				],
			],
		];

		// Recurring tags resolve to nothing without Pro, so a free-only site was
		// being offered two tags it could never use. They stay here rather than
		// moving into Pro so that activating Pro does not depend on shipping a
		// matching Pro release; anything Pro adds beyond these comes through the
		// filter below.
		if ( defined( 'SUREDONATION_PRO_VER' ) ) {
			$smart_tags['email_grouped'][0]['tags'][] = [
				'tag'   => '{subscription_id}',
				'title' => __( 'Recurring Donation ID', 'suredonation' ),
			];
			$smart_tags['email_grouped'][0]['tags'][] = [
				'tag'   => '{subscription_interval}',
				'title' => __( 'Frequency', 'suredonation' ),
			];
		}

		/**
		 * Filter the grouped smart tags offered in the email notification editor.
		 *
		 * The list is what an admin can insert, so anything registering a tag
		 * resolver via `suredonation_email_smart_tags` needs to advertise it here
		 * too. Without this, Pro could resolve recurring tags but had no way to
		 * surface them, and free listed subscription tags that could never
		 * resolve for a free-only site.
		 *
		 * @param array<int, array<string, mixed>> $groups Grouped tag definitions.
		 * @since 1.5.1
		 */
		$grouped = apply_filters( 'suredonation_email_smart_tag_groups', $smart_tags['email_grouped'] );

		// The filter feeds the editor's tag picker, which iterates groups and
		// their tags. A callback returning a non-array — or groups without a
		// `tags` array — would fatal there rather than in whatever added it, so
		// the shape is re-checked before it is handed on.
		if ( is_array( $grouped ) ) {
			$smart_tags['email_grouped'] = array_values(
				array_filter(
					$grouped,
					static function ( $group ) {
						return is_array( $group ) && isset( $group['tags'] ) && is_array( $group['tags'] );
					}
				)
			);
		}

		/**
		 * Filter the smart-tag catalogue grouped by context.
		 *
		 * Lets extensions register additional contexts (e.g. a 'pdf' group for
		 * PDF receipt templates) or extend existing ones. This catalogue only
		 * drives tag-picker UIs; tag resolution happens in
		 * Email_Handler::process_smart_tags() and its
		 * 'suredonation_email_smart_tags' filter, so new tags must be
		 * registered there as well to take effect.
		 *
		 * @param array<string, array<int, array<string, mixed>>> $smart_tags Smart tags grouped by context.
		 * @since 1.5.0
		 */
		return apply_filters( 'suredonation_smart_tags', $smart_tags );
	}

	/**
	 * Map a payment gateway slug to a human-readable label.
	 *
	 * @param string $gateway Gateway slug (e.g. stripe, paypal, manual).
	 * @return string Display label.
	 * @since 1.0.0
	 */
	public static function get_payment_method_label( $gateway ) {
		switch ( $gateway ) {
			case 'paypal':
				$label = __( 'PayPal', 'suredonation' );
				break;
			case 'manual':
			case 'offline':
				$label = __( 'Offline Donation', 'suredonation' );
				break;
			case 'stripe':
				$label = __( 'Stripe', 'suredonation' );
				break;
			default:
				$label = ucwords( str_replace( [ '_', '-' ], ' ', (string) $gateway ) );
				break;
		}

		/**
		 * Filters the display label for a payment gateway.
		 *
		 * Lets a gateway SureDonation does not ship name itself on the
		 * donation screen, receipts, emails and exports, instead of the
		 * humanised slug.
		 *
		 * @param string $label   Display label.
		 * @param string $gateway Gateway slug.
		 * @since 1.7.4
		 */
		$filtered = apply_filters( 'suredonation_payment_method_label', $label, $gateway );

		// A filter returning something that is not a string keeps the default.
		return is_string( $filtered ) ? $filtered : $label;
	}

	/**
	 * Render the static "Success" badge used by the {success_badge} smart tag.
	 *
	 * @return string Badge HTML.
	 * @since 1.0.0
	 */
	public static function render_success_badge() {
		return '<span class="sd-success-box__badge">' . esc_html__( 'Success', 'suredonation' ) . '</span>';
	}

	/**
	 * Render a styled payment-status badge for the donation confirmation.
	 *
	 * @param string $status Payment status (e.g. completed, pending, failed).
	 * @return array Badge HTML.
	 * @since 1.0.0
	 */
	public static function get_payment_status_config( $status ) {
		$status = strtolower( trim( (string) $status ) );

		$map = [
			'completed'  => [
				'label'   => __( 'Complete', 'suredonation' ),
				'variant' => 'complete',
			],
			'complete'   => [
				'label'   => __( 'Complete', 'suredonation' ),
				'variant' => 'complete',
			],
			'pending'    => [
				'label'   => __( 'Pending', 'suredonation' ),
				'variant' => 'pending',
			],
			'processing' => [
				'label'   => __( 'Processing', 'suredonation' ),
				'variant' => 'pending',
			],
			'failed'     => [
				'label'   => __( 'Failed', 'suredonation' ),
				'variant' => 'failed',
			],
			'refunded'   => [
				'label'   => __( 'Refunded', 'suredonation' ),
				'variant' => 'refunded',
			],
		];

		return $map[ $status ] ?? [
			'label'   => '' !== $status ? ucfirst( $status ) : __( 'Complete', 'suredonation' ),
			'variant' => 'pending',
		];
	}

	/**
	 * Render a styled payment-status badge for the donation receipt row.
	 *
	 * @param string $status Payment status (e.g. completed, pending, failed).
	 * @return string Badge HTML.
	 * @since 1.0.0
	 */
	public static function render_payment_status_badge( $status ) {
		$config = self::get_payment_status_config( $status );
		return sprintf(
			'<span class="sd-receipt-badge sd-receipt-badge--%1$s">%2$s</span>',
			esc_attr( $config['variant'] ),
			esc_html( $config['label'] )
		);
	}

	/**
	 * Render the donation receipt card used by the {donation_receipt} smart tag.
	 *
	 * @param array<string, mixed> $donation_data Donation data.
	 * @param string               $campaign_name Campaign name ('' for standalone forms).
	 * @return string Receipt card HTML.
	 * @since 1.0.0
	 */
	public static function render_donation_receipt( $donation_data, $campaign_name = '' ) {
		$currency     = isset( $donation_data['currency'] ) && is_string( $donation_data['currency'] ) ? $donation_data['currency'] : 'USD';
		$base_amount  = isset( $donation_data['amount'] ) && is_numeric( $donation_data['amount'] ) ? (float) $donation_data['amount'] : 0.0;
		$fees_covered = isset( $donation_data['fees_covered'] ) && is_numeric( $donation_data['fees_covered'] ) ? (float) $donation_data['fees_covered'] : 0.0;
		$total        = $base_amount + $fees_covered;

		$donor_name  = isset( $donation_data['donor_name'] ) && is_string( $donation_data['donor_name'] ) ? $donation_data['donor_name'] : '';
		$donor_email = isset( $donation_data['donor_email'] ) && is_string( $donation_data['donor_email'] ) ? $donation_data['donor_email'] : '';
		$gateway     = isset( $donation_data['gateway'] ) && is_string( $donation_data['gateway'] ) ? $donation_data['gateway'] : '';
		$status      = isset( $donation_data['payment_status'] ) && is_string( $donation_data['payment_status'] ) ? $donation_data['payment_status'] : '';

		$rows = [
			[
				'label' => __( 'Donor Name', 'suredonation' ),
				'value' => esc_html( $donor_name ),
			],
			[
				'label' => __( 'Donor Email', 'suredonation' ),
				'value' => esc_html( $donor_email ),
			],
		];

		if ( '' !== $campaign_name ) {
			$rows[] = [
				'label' => __( 'Campaign Name', 'suredonation' ),
				'value' => esc_html( $campaign_name ),
			];
		}

		$rows[] = [
			'label' => __( 'Payment Status', 'suredonation' ),
			'value' => self::render_payment_status_badge( $status ),
		];
		$rows[] = [
			'label' => __( 'Payment Method', 'suredonation' ),
			'value' => esc_html( self::get_payment_method_label( $gateway ) ),
		];
		$rows[] = [
			'label' => __( 'Donation Amount', 'suredonation' ),
			'value' => esc_html( Payment_Helper::format_amount( $base_amount, $currency ) ),
		];

		$rows_html = '';
		foreach ( $rows as $row ) {
			$rows_html .= sprintf(
				'<div class="sd-receipt-row"><span class="sd-receipt-row__label">%1$s</span><span class="sd-receipt-row__value">%2$s</span></div>',
				esc_html( $row['label'] ),
				$row['value']
			);
		}

		$rows_html .= sprintf(
			'<div class="sd-receipt-row sd-receipt-row--total"><span class="sd-receipt-row__label">%1$s</span><span class="sd-receipt-row__value">%2$s</span></div>',
			esc_html__( 'Donation Total', 'suredonation' ),
			esc_html( Payment_Helper::format_amount( $total, $currency ) )
		);

		return sprintf(
			'<div class="sd-receipt-card"><h3 class="sd-receipt-card__title">%1$s</h3><div class="sd-receipt-rows">%2$s</div></div>',
			esc_html__( 'Donation Receipt', 'suredonation' ),
			$rows_html
		);
	}

	/**
	 * Translate a stored checkbox value for display.
	 *
	 * Checkbox fields persist the canonical, untranslated tokens in
	 * Field_Validation::CHECKBOX_VALUES so the stored column stays comparable
	 * across locales and survives an export/re-import. Anything shown to a human
	 * runs through here; the CSV export deliberately does not, so the exported
	 * column keeps the canonical token.
	 *
	 * Values that are not a checkbox token are returned untouched, so this is
	 * safe to apply to a mixed field set.
	 *
	 * @param string $value Stored field value.
	 * @return string Display value.
	 * @since 1.5.1
	 */
	public static function format_checkbox_field_value( $value ) {
		$value = self::get_string_value( $value );

		switch ( $value ) {
			case Field_Validation::CHECKBOX_VALUES['yes']:
				return _x( 'Yes', 'checkbox field value', 'suredonation' );
			case Field_Validation::CHECKBOX_VALUES['no']:
				return _x( 'No', 'checkbox field value', 'suredonation' );
			default:
				return $value;
		}
	}

	/**
	 * Render the donation's submitted form fields as receipt rows.
	 *
	 * The values persisted under donation_data['fields'] (see
	 * Donations::set_submitted_fields) already surface on the entry screen and
	 * in exports; this renders the same set for the email templates, behind the
	 * {form_fields} smart tag. Returns '' when the donation has none, so a
	 * template carrying the tag is unchanged for forms with no extra fields.
	 *
	 * SECURITY: the return value is substituted into email HTML by the
	 * {form_fields} smart tag, and that tag is exempt from the escaping pass in
	 * Email_Handler::process_smart_tags() because core tags are compared by value
	 * and left alone. The esc_html() calls below are therefore the only thing
	 * between donor-submitted text and an admin's mailbox — both the label and
	 * the value must stay escaped here. See the regression test in
	 * tests/unit/inc/test-helper.php.
	 *
	 * @param array<mixed> $fields Stored fields as label/value/group entries.
	 * @return string Rendered markup, or '' when there is nothing to show.
	 * @since 1.5.1
	 */
	public static function render_submitted_fields( $fields ) {
		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return '';
		}

		$rows_html = '';
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$label = self::get_string_value( $field['label'] ?? '' );
			$value = self::format_checkbox_field_value( $field['value'] ?? '' );
			$group = self::get_string_value( $field['group'] ?? '' );

			if ( '' === $label && '' === $value ) {
				continue;
			}

			// Sub-fields (e.g. the Address block's parts) are stored with their
			// parent block's label as the group; prefix it so "Street Address"
			// reads as "Address: Street Address" rather than losing its context.
			if ( '' !== $group ) {
				// str_replace (not sprintf) because the format is translator
				// editable and this runs inside the gateway webhook handlers — a
				// stray literal % would make sprintf throw a ValueError on PHP 8,
				// 500 the webhook and trigger gateway retries. Same rule as
				// Field_Validation's message formatting.
				$label = str_replace(
					[ '%1$s', '%2$s' ],
					[ $group, $label ],
					/* translators: 1: parent field label, 2: sub-field label. */
					_x( '%1$s: %2$s', 'parent field label: sub-field label', 'suredonation' )
				);
			}

			$rows_html .= sprintf(
				'<div class="sd-receipt-row"><span class="sd-receipt-row__label">%1$s</span><span class="sd-receipt-row__value">%2$s</span></div>',
				esc_html( $label ),
				esc_html( $value )
			);
		}

		if ( '' === $rows_html ) {
			return '';
		}

		return sprintf(
			'<div class="sd-receipt-card"><h3 class="sd-receipt-card__title">%1$s</h3><div class="sd-receipt-rows">%2$s</div></div>',
			esc_html__( 'Form Details', 'suredonation' ),
			$rows_html
		);
	}

	/**
	 * Default confirmation message template (receipt layout with smart tags).
	 *
	 * @return string Message HTML template.
	 * @since 1.0.0
	 */
	public static function get_default_confirmation_message() {
		return '<p style="text-align: center; margin: 0;">{success_badge}</p>'
			. '<h2 class="sd-receipt-title" style="text-align: center;">'
			/* translators: {donor_name} is a smart tag replaced with the donor's name. */
			. esc_html__( 'Thank you {donor_name} for your Donation', 'suredonation' )
			. '</h2>'
			. '<p class="sd-receipt-subtitle" style="text-align: center;">'
			. esc_html__( 'Your contribution means a lot. We have sent a confirmation email to your registered address with the details of your donation.', 'suredonation' )
			. '</p>{donation_receipt}';
	}

	/**
	 * Build the rendered confirmation/thank-you HTML for a donation.
	 *
	 * Resolves the form's confirmation message template against the donation's
	 * real data (smart tags) so the frontend can display the receipt. The
	 * billing interval is lifted out of the nested donation_data column, which
	 * is the only field of the set that is not stored as a column of its own.
	 *
	 * @param int                       $donation_id Donation ID.
	 * @param array<string, mixed>|null $donation    Donation row to render from.
	 *                                               Defaults to reading it. Pass one
	 *                                               when the caller already holds the
	 *                                               row, or when the row on disk does
	 *                                               not yet reflect the state being
	 *                                               reported to the donor.
	 * @return string Sanitized confirmation HTML, or '' on failure.
	 * @since 1.0.0
	 */
	public static function render_confirmation_message( $donation_id, $donation = null ) {
		if ( ! is_array( $donation ) ) {
			$donation = Donations::get( $donation_id );
		}

		if ( ! is_array( $donation ) ) {
			return '';
		}

		$form_id     = isset( $donation['form_id'] ) ? absint( $donation['form_id'] ) : 0;
		$campaign_id = isset( $donation['campaign_id'] ) ? absint( $donation['campaign_id'] ) : 0;

		$settings = self::get_form_confirmation_settings( $form_id );
		$template = ! empty( $settings['message'] ) ? $settings['message'] : self::get_default_confirmation_message();

		// The billing interval is the one field the donation row does not carry
		// as a column; it is written a level down inside donation_data, so it
		// has to be lifted out before the tag map can see it.
		$stored = $donation['donation_data'] ?? [];
		if ( is_string( $stored ) && '' !== $stored ) {
			$stored = json_decode( $stored, true );
		}
		$stored = is_array( $stored ) ? $stored : [];

		$donation_data = [
			'id'                    => $donation_id,
			'donor_name'            => $donation['donor_name'] ?? '',
			'donor_email'           => $donation['donor_email'] ?? '',
			'amount'                => $donation['amount'] ?? 0,
			'fees_covered'          => $donation['fees_covered'] ?? 0,
			'currency'              => $donation['currency'] ?? Payment_Helper::get_currency(),
			'gateway'               => $donation['gateway'] ?? '',
			'payment_status'        => $donation['payment_status'] ?? '',
			'transaction_id'        => $donation['transaction_id'] ?? '',
			'donation_type'         => $donation['donation_type'] ?? 'one-time',
			// Recurring donations resolve these two; a one-time donation has
			// neither, and the tag map already renders a missing value as empty.
			'subscription_id'       => $donation['subscription_id'] ?? '',
			'subscription_interval' => $stored['subscription_interval'] ?? '',
			// Submitted form fields, so {field_<slug>} resolves on the thank-you
			// screen as well as in emails. Lifted from the same decoded JSON
			// column as the interval above.
			'fields'                => isset( $stored['fields'] ) && is_array( $stored['fields'] ) ? $stored['fields'] : [],
		];

		$campaign = $campaign_id ? get_post( $campaign_id ) : null;

		$rendered = Email_Handler::process_smart_tags( $template, $donation_data, $campaign );

		return self::kses_post_svg_safe( $rendered );
	}

	/**
	 * Sanitize author-supplied HTML with wp_kses_post(), keeping the content
	 * that follows an inline SVG.
	 *
	 * From WordPress 7.2, wp_kses() parses with the HTML API and removes
	 * everything from an inline `<svg>` to the end of the content when the SVG's
	 * child elements are not explicitly closed, for example `<path d="…">`
	 * followed by `</svg>`. Browsers and the legacy parser accept that markup.
	 * The SVG is balanced first (see normalize_inline_svg()), then
	 * wp_kses_post() runs on the result, so the return value is always
	 * wp_kses_post() output.
	 *
	 * Safe to use as a REST `sanitize_callback`: arguments after the first are
	 * ignored.
	 *
	 * @param mixed $content HTML to sanitize. Non-string values are converted with get_string_value().
	 * @return string Sanitized HTML.
	 * @since 1.7.5
	 */
	public static function kses_post_svg_safe( $content ) {
		return wp_kses_post( self::normalize_inline_svg( self::get_string_value( $content ) ) );
	}

	/**
	 * Close the unclosed child elements of each inline SVG in an HTML string.
	 *
	 * Inside an SVG, a closing tag such as `</g>` or `</svg>` also closes any
	 * SVG children still open above the element it matches (the HTML
	 * specification's "any other end tag" rule for foreign content). The
	 * WordPress 7.2 sanitizer instead stops at the first closing tag that doesn't
	 * match the most recently opened element. This method makes those implicit
	 * closes explicit by inserting the missing closing tags, which keeps the
	 * element tree a browser builds.
	 *
	 * Only markup between `<svg>` and its matching `</svg>` changes, and only when
	 * it is unbalanced. Balanced or self-closed SVG, and all markup outside SVG,
	 * is returned byte for byte. An SVG is left unchanged when it is never
	 * closed, nests deeper than MAX_SVG_DEPTH, or contains an HTML element that
	 * ends foreign content (such as `<p>`), an element inside `<foreignObject>`,
	 * `<desc>` or `<title>`, or a closing tag that matches no open SVG element
	 * (it may close an HTML ancestor). The 7.2 sanitizer stops at all of these
	 * too. Processing stops at that SVG; earlier SVGs stay balanced.
	 *
	 * Runs in linear time: each element is pushed and popped once.
	 *
	 * This does not sanitize. Always pass the result through wp_kses() or
	 * wp_kses_post(); kses_post_svg_safe() does both.
	 *
	 * Needs WordPress 6.7's WP_HTML_Tag_Processor::change_parsing_namespace().
	 * On older versions the input is returned unchanged; their kses doesn't
	 * truncate anyway.
	 *
	 * @param mixed $html HTML that may contain inline SVG. Non-strings are returned unchanged.
	 * @return mixed The HTML with each inline SVG's elements balanced.
	 * @phpstan-return ($html is string ? string : mixed)
	 * @since 1.7.5
	 */
	public static function normalize_inline_svg( $html ) {
		if (
			! is_string( $html )
			|| false === stripos( $html, '<svg' )
			|| ! method_exists( 'WP_HTML_Tag_Processor', 'change_parsing_namespace' )
		) {
			return $html;
		}

		$processor = new \WP_HTML_Tag_Processor( $html );
		$get_span  = self::get_svg_span_reader( $processor );

		$output    = '';
		$copied_to = 0;

		/**
		 * The SVG elements open in the SVG being scanned: upper-case tag name
		 * and the closing tag to insert for it.
		 *
		 * @var array<int, array{0:string,1:string}> $stack
		 */
		$stack      = [];
		$svg_start  = 0;
		$svg_buffer = '';
		$svg_copied = 0;
		$changed    = false;

		while ( $processor->next_token() ) {
			if ( '#tag' !== $processor->get_token_type() ) {
				continue;
			}

			$name      = (string) $processor->get_tag();
			$is_closer = $processor->is_tag_closer();

			if ( empty( $stack ) ) {
				if ( 'SVG' !== $name || $is_closer || $processor->has_self_closing_flag() ) {
					continue;
				}

				/**
				 * Token span from the bound reader.
				 *
				 * @var array{0:int,1:int}|null $span
				 */
				$span = $get_span();
				if ( null === $span ) {
					break;
				}

				$processor->change_parsing_namespace( 'svg' );
				$stack      = [ [ 'SVG', '</svg>' ] ];
				$svg_start  = $span[0];
				$svg_buffer = '';
				$svg_copied = $span[0];
				$changed    = false;
				continue;
			}

			/**
			 * Token span from the bound reader.
			 *
			 * @var array{0:int,1:int}|null $span
			 */
			$span = $get_span();
			if ( null === $span || self::svg_token_needs_bail( $processor, $name, $is_closer, $stack ) ) {
				break;
			}

			[ $start, $length ] = $span;

			if ( ! $is_closer ) {
				if ( ! $processor->has_self_closing_flag() ) {
					if ( count( $stack ) >= self::MAX_SVG_DEPTH ) {
						break;
					}
					$stack[] = [ $name, '</' . $processor->get_qualified_tag_name() . '>' ];
				}
				continue;
			}

			// Find the open element this closer matches, innermost first. The
			// usual case, a matching top element, is found immediately.
			$match = count( $stack ) - 1;
			while ( $match >= 0 && $stack[ $match ][0] !== $name ) {
				--$match;
			}

			$svg_buffer .= substr( $html, $svg_copied, $start - $svg_copied );
			$svg_copied  = $start;

			if ( $match < 0 ) {
				// A closer with no open SVG element may close an HTML ancestor
				// and end the SVG; leave that to the sanitizer.
				break;
			}

			// Close the elements still open above the matched one, innermost
			// first, then pop the matched element itself.
			for ( $top = count( $stack ) - 1; $top > $match; $top-- ) {
				$open = array_pop( $stack );
				if ( null !== $open ) {
					$svg_buffer .= $open[1];
					$changed     = true;
				}
			}
			array_pop( $stack );

			if ( empty( $stack ) ) {
				$svg_buffer .= substr( $html, $svg_copied, $start + $length - $svg_copied );
				if ( $changed ) {
					$output   .= substr( $html, $copied_to, $svg_start - $copied_to ) . $svg_buffer;
					$copied_to = $start + $length;
				}
				$processor->change_parsing_namespace( 'html' );
			}
		}

		return $output . substr( $html, $copied_to );
	}

	/**
	 * Build a reader for the byte offset and length of the processor's current token.
	 *
	 * The reader bookmarks the token and reads the bookmark's span, which the
	 * HTML API keeps in a protected property. WordPress 7.2's sanitizer reads
	 * the same span from a subclass; binding a closure keeps this helper
	 * private. The closure is built once per document and returns
	 * `array{0:int,1:int}|null` (start and length).
	 *
	 * @param \WP_HTML_Tag_Processor $processor Processor to read from.
	 * @return \Closure The bound reader.
	 * @since 1.7.5
	 */
	private static function get_svg_span_reader( $processor ) {
		return \Closure::bind(
			function () {
				if ( ! $this->set_bookmark( 'sd_svg' ) || ! isset( $this->bookmarks['sd_svg'] ) ) {
					return null;
				}
				return [ (int) $this->bookmarks['sd_svg']->start, (int) $this->bookmarks['sd_svg']->length ];
			},
			$processor,
			\WP_HTML_Tag_Processor::class
		);
	}

	/**
	 * Whether a tag inside an inline SVG stops normalize_inline_svg().
	 *
	 * True for HTML elements that end foreign content (SVG_BREAKOUT_TAGS, a
	 * `<font>` with color/face/size, and the `</p>` and `</br>` closers), and for
	 * any element inside an HTML integration point. WordPress 7.2's sanitizer
	 * stops at the same tokens.
	 *
	 * @param \WP_HTML_Tag_Processor               $processor Processor positioned on the tag.
	 * @param string                               $name      Upper-case tag name.
	 * @param bool                                 $is_closer Whether the tag is a closing tag.
	 * @param array<int, array{0:string,1:string}> $stack     Open SVG elements.
	 * @return bool
	 * @since 1.7.5
	 */
	private static function svg_token_needs_bail( $processor, $name, $is_closer, $stack ) {
		if ( $is_closer ) {
			return 'BR' === $name || 'P' === $name;
		}

		$top = end( $stack );
		if ( false !== $top && in_array( $top[0], [ 'FOREIGNOBJECT', 'DESC', 'TITLE' ], true ) ) {
			return true;
		}

		if ( 'FONT' === $name ) {
			return null !== $processor->get_attribute( 'color' )
				|| null !== $processor->get_attribute( 'face' )
				|| null !== $processor->get_attribute( 'size' );
		}

		return in_array( $name, self::SVG_BREAKOUT_TAGS, true );
	}

	/**
	 * Check whether the OttoKit (formerly SureTriggers) plugin is active and
	 * authenticated with the OttoKit SaaS.
	 *
	 * @return bool True when OttoKit is installed, active and connected.
	 * @since 1.2.0
	 */
	public static function is_suretriggers_ready() {
		if ( ! defined( 'SURE_TRIGGERS_FILE' ) ) {
			// Plugin is deactivated or not installed at all.
			return false;
		}

		$suretriggers_data = get_option( 'suretrigger_options', [] );
		if ( ! is_array( $suretriggers_data ) || empty( $suretriggers_data['secret_key'] ) || ! is_string( $suretriggers_data['secret_key'] ) ) {
			// OttoKit is not authenticated yet.
			return false;
		}

		return true;
	}

	/**
	 * Get OttoKit (formerly SureTriggers) integration metadata.
	 *
	 * Shared by the admin app and the donation form editor so both surface the
	 * same install/activate/connect state.
	 *
	 * @return array<string,mixed> Integration metadata.
	 * @since 1.2.0
	 */
	public static function get_ottokit_integration() {
		$plugin_file = 'suretriggers/suretriggers.php';

		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$status = 'Install';
		if ( is_plugin_active( $plugin_file ) ) {
			$status = 'Activated';
		} elseif ( array_key_exists( $plugin_file, get_plugins() ) ) {
			$status = 'Installed';
		}

		return [
			'title'          => 'OttoKit',
			'slug'           => 'suretriggers',
			'path'           => $plugin_file,
			'status'         => $status,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter is owned by the OttoKit plugin.
			'connected'      => apply_filters( 'suretriggers_is_user_connected', '' ),
			'connection_url' => admin_url( 'admin.php?page=suretriggers' ),
		];
	}
}
