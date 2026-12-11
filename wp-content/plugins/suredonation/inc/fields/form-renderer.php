<?php
/**
 * Donation form markup renderer.
 *
 * Shared by the donation-form block and the [suredonation_form] shortcode so
 * both produce identical markup (wrapper, form, field blocks, success box) and
 * pick up per-form styling from a single place.
 *
 * Callers handle validation, campaign resolution, and asset enqueueing; this
 * class only builds the markup.
 *
 * @package SureDonation
 * @since 1.0.0
 */

namespace SureDonation\Inc\Fields;

use SureDonation\Inc\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Form_Renderer class.
 *
 * @since 1.0.0
 */
class Form_Renderer {

	/**
	 * Render the donation form markup for a form + campaign.
	 *
	 * @param \WP_Post $form        Donation form post.
	 * @param int      $campaign_id Resolved campaign ID (0 for a standalone form).
	 * @return string Form HTML.
	 * @since 1.0.0
	 */
	public static function render( $form, $campaign_id ) {
		if ( ! $form instanceof \WP_Post ) {
			return '';
		}

		$form_id        = (int) $form->ID;
		$campaign_id    = (int) $campaign_id;
		$unique_form_id = 'suredonation-form-' . $form_id . '-' . wp_rand();
		$form_style     = Form_Styling::get_style_attr( $form_id );
		$custom_css     = Form_Custom_CSS::get_style_block( $form_id );
		$nonce_action   = Helper::get_donation_nonce_action( $campaign_id );
		$blocks         = parse_blocks( $form->post_content );

		// Marker class when default styling is disabled, so custom CSS can
		// target the unstyled state (get_style_attr already returned '').
		$container_classes = 'sd-form-container';
		if ( Form_Styling::is_default_styling_disabled( $form_id ) ) {
			$container_classes .= ' sd-styling-none';
		}

		ob_start();
		?>
		<div id="<?php echo esc_attr( $unique_form_id ); ?>" class="<?php echo esc_attr( $container_classes ); ?>" data-form-id="<?php echo esc_attr( (string) $form_id ); ?>" data-campaign-id="<?php echo esc_attr( (string) $campaign_id ); ?>"<?php echo '' !== $form_style ? ' style="' . esc_attr( $form_style ) . '"' : ''; ?>>
			<?php
			// Generated markup whose CSS is already sanitized by
			// Form_Custom_CSS::sanitize(). It must not go through
			// Helper::get_allowed_form_html() like the block output below: that
			// allowlist permits `style` attributes but not the `style` tag, so kses
			// would strip the whole block.
			echo $custom_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<form class="sd-form" method="post">
				<?php wp_nonce_field( $nonce_action, 'suredonation_nonce' ); ?>
				<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form_id ); ?>">
				<input type="hidden" name="campaign_id" value="<?php echo esc_attr( (string) $campaign_id ); ?>">
				<?php if ( ! $campaign_id ) { ?>
				<input type="hidden" name="is_standalone" value="1">
				<?php } ?>
				<?php Helper::render_honeypot_field(); ?>

				<?php
				// Privacy fields (consent / privacy policy / terms) enabled in the
				// Privacy settings are injected as the last thing before the submit
				// button so the donor sees them right before submitting. Anchor on the
				// donate button; if a form has none, fall back to the payment block, and
				// finally to the end of the form. The anchor may be nested inside a
				// layout block (Group/Columns), so match the top-level block that either
				// is, or contains, the anchor.
				//
				// Each wp_kses() result is passed through encode_text_quotes() so
				// form text keeps straight quotes on WordPress 7.2+. Only kses output
				// goes through it; anything a block echoes while rendering reaches
				// the page as before.
				$privacy_fields   = \SureDonation\Inc\Privacy\Privacy_Frontend::render_form_fields();
				$privacy_anchor   = Helper::block_tree_contains( $blocks, 'suredonation/donate-button' ) ? 'suredonation/donate-button' : 'suredonation/payment';
				$privacy_injected = false;
				foreach ( $blocks as $block ) {
					if ( empty( $block['blockName'] ) ) {
						continue;
					}
					$is_anchor = $block['blockName'] === $privacy_anchor
						|| ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && Helper::block_tree_contains( $block['innerBlocks'], $privacy_anchor ) );
					if ( ! $privacy_injected && '' !== $privacy_fields && $is_anchor ) {
						echo self::encode_text_quotes( wp_kses( $privacy_fields, Helper::get_allowed_form_html() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() output; only text quotes are re-encoded.
						$privacy_injected = true;
					}
					$block['attrs']['formId'] = $form_id;
					// Allow the data: protocol so a lazy-load optimizer's inline SVG
					// placeholder (Image block) survives this second kses pass.
					echo self::encode_text_quotes( wp_kses( render_block( $block ), Helper::get_allowed_form_html(), array_merge( wp_allowed_protocols(), [ 'data' ] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() output; only text quotes are re-encoded.
				}
				if ( ! $privacy_injected && '' !== $privacy_fields ) {
					echo self::encode_text_quotes( wp_kses( $privacy_fields, Helper::get_allowed_form_html() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() output; only text quotes are re-encoded.
				}
				?>
			</form>
			<!-- Success Message Container -->
			<div class="sd-single-form sd-success-box">
				<div aria-live="polite" aria-atomic="true" role="alert" id="sd-success-message-<?php echo esc_attr( (string) $form_id ); ?>" class="sd-success-box-description"></div>
			</div>
		</div>
		<?php
		$output = ob_get_clean();
		return false !== $output ? $output : '';
	}

	/**
	 * Re-encode straight quotes in the text of kses'd form markup.
	 *
	 * Field blocks escape their text with esc_html(), so a label such as
	 * `Cote d'Ivoire` leaves the block as `Cote d&#039;Ivoire`. The legacy
	 * wp_kses() kept those entities, and wptexturize() (which runs on
	 * the_content after do_blocks()) leaves entities alone, so the form showed
	 * straight quotes. The HTML API based wp_kses() that WordPress 7.2 enables
	 * by default decodes them to literal `"` and `'`, which wptexturize() then
	 * turns into curly quotes.
	 *
	 * This puts back `&quot;` and `&#039;` for literal quotes in text nodes, so
	 * all form text keeps straight quotes. Text that was already literal before
	 * kses (wp_kses_post() labels, privacy text, HTML block content) was curled
	 * on WordPress 7.1 and is straight now too: after the HTML API pass the two
	 * can't be told apart.
	 *
	 * It only runs when wp_kses() decodes quote entities, which is checked by
	 * behaviour rather than by WordPress version or filter, so markup from the
	 * legacy parser is returned unchanged. Tags, attributes and comments are
	 * left alone (attribute quotes are never texturized), as are `&`, `<` and
	 * `>`, so nothing is double-escaped. Raw-text elements (SCRIPT, STYLE and
	 * the like) don't decode entities, so their content is skipped, as are
	 * registered shortcode tags left in the text, whose attribute quotes
	 * do_shortcode() still has to parse.
	 *
	 * The markup is split into tags and text with wp_html_split(). That is safe
	 * here because the HTML API serializer escapes `<` and `>` in text and
	 * inside attribute values, so every `<` starts a tag and every tag ends at
	 * its first `>`. Pass it wp_kses() output only.
	 *
	 * @param string $html Form markup that has already been through wp_kses().
	 * @return string Markup with literal quotes in text encoded as entities.
	 * @since 1.7.5
	 */
	public static function encode_text_quotes( $html ) {
		if ( '' === $html || ( false === strpos( $html, '"' ) && false === strpos( $html, "'" ) ) ) {
			return $html;
		}

		if ( ! self::kses_decodes_quote_entities() ) {
			return $html;
		}

		$parts = wp_html_split( $html );
		if ( ! is_array( $parts ) ) {
			return $html;
		}

		$raw_text = '';
		$encoded  = '';

		foreach ( $parts as $part ) {
			if ( '' !== $part && '<' === $part[0] ) {
				// Track raw-text elements so their content stays untouched. Only
				// the matching closer ends the element.
				if ( preg_match( '#^<(/?)(script|style|xmp|iframe|noembed|noframes)[\s/>]#i', $part, $match ) ) {
					$name = strtolower( $match[2] );
					if ( '' === $match[1] && '' === $raw_text ) {
						$raw_text = $name;
					} elseif ( '/' === $match[1] && $name === $raw_text ) {
						$raw_text = '';
					}
				}
				$encoded .= $part;
				continue;
			}

			$encoded .= '' === $raw_text ? self::encode_quotes_outside_shortcodes( $part ) : $part;
		}

		return $encoded;
	}

	/**
	 * Whether wp_kses() decodes quote entities in text.
	 *
	 * True for the HTML API based wp_kses() (WordPress 7.2+), false for the
	 * legacy parser. Testing the behaviour keeps the check right whatever
	 * version or `wp_kses_force_legacy_parser` setting a site runs.
	 *
	 * @return bool
	 * @since 1.7.5
	 */
	private static function kses_decodes_quote_entities() {
		return "'" === wp_kses( '&#039;', [] );
	}

	/**
	 * Encode `"` and `'` in a text segment, except inside registered shortcode
	 * tags such as `[gallery ids="1,2"]`.
	 *
	 * @param string $text Text between tags.
	 * @return string
	 * @since 1.7.5
	 */
	private static function encode_quotes_outside_shortcodes( $text ) {
		$from = [ '"', "'" ];
		$to   = [ '&quot;', '&#039;' ];

		if ( false === strpos( $text, '[' ) ) {
			return str_replace( $from, $to, $text );
		}

		$pieces = preg_split( '#(\[/?[^\[\]\s/]+[^\[\]]*\])#', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $pieces ) ) {
			return str_replace( $from, $to, $text );
		}

		$out = '';
		foreach ( $pieces as $index => $piece ) {
			// Odd indexes are the captured bracket spans.
			if ( 1 === $index % 2 && preg_match( '#^\[/?([^\[\]\s/]+)#', $piece, $tag ) && shortcode_exists( $tag[1] ) ) {
				$out .= $piece;
				continue;
			}
			$out .= str_replace( $from, $to, $piece );
		}

		return $out;
	}
}
