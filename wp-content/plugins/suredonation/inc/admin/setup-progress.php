<?php
/**
 * Setup progress.
 *
 * @package SureDonation
 * @since 1.7.3
 */

namespace SureDonation\Inc\Admin;

use SureDonation\Inc\Campaigns\Campaign_Cpt;
use SureDonation\Inc\Database\Tables\Donations;
use SureDonation\Inc\Helper;
use SureDonation\Inc\Payments\Payment_Helper;
use WP_Post;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out how far the site is from taking its first donation.
 *
 * The admin empty states read this to point at the next unfinished step
 * instead of always sending the user back to create a campaign. Steps are
 * not locked: each one is derived from the site's data, so they complete in
 * whatever order the user works, and creating another campaign never resets
 * progress.
 *
 * @since 1.7.3
 */
class Setup_Progress {
	/**
	 * No campaign exists yet.
	 *
	 * @since 1.7.3
	 */
	public const STEP_CREATE_CAMPAIGN = 'create_campaign';

	/**
	 * A campaign exists, but no gateway can take a donation in the current
	 * payment mode (Stripe with keys for this mode, PayPal connected for this
	 * mode, or Offline enabled).
	 *
	 * @since 1.7.3
	 */
	public const STEP_CONNECT_GATEWAY = 'connect_gateway';

	/**
	 * No campaign can take a donation yet, and at least one is unpublished.
	 *
	 * @since 1.7.3
	 */
	public const STEP_PUBLISH_CAMPAIGN = 'publish_campaign';

	/**
	 * No campaign can take a donation yet, and none of them is unpublished:
	 * each is paused, completed, or missing a published form. Publishing would
	 * not help, so no call to action is shown.
	 *
	 * @since 1.7.3
	 */
	public const STEP_NO_READY_CAMPAIGN = 'no_ready_campaign';

	/**
	 * The site is in test mode and has no completed test donation.
	 *
	 * @since 1.7.3
	 */
	public const STEP_TEST_DONATION = 'test_donation';

	/**
	 * Nothing left to set up.
	 *
	 * @since 1.7.3
	 */
	public const STEP_COMPLETE = 'complete';

	/**
	 * How many of the most recently edited campaigns are checked for one that
	 * is ready. Enough for any site still setting up. Known limit: if all of the
	 * 50 most recently edited campaigns are unpublished, paused or completed
	 * (a large import, say), an older ready campaign is not seen and the step
	 * reads publish_campaign.
	 *
	 * @since 1.7.3
	 */
	private const CAMPAIGN_LOOKUP_LIMIT = 50;

	/**
	 * Get the current setup step and the campaign it points at.
	 *
	 * The target campaign is the most recently edited ready campaign (published,
	 * active, with a published default form). When none is ready, "Publish
	 * campaign" opens the most recently edited unpublished one.
	 *
	 * `campaign.title` is plain text (entities decoded, possibly with a
	 * "Private:" prefix), not HTML: escape it wherever it is rendered.
	 *
	 * @return array{step: string, campaign: array{id: int, title: string, permalink: string|null}|null}
	 * @since 1.7.3
	 */
	public static function get() {
		$campaigns = get_posts(
			[
				'post_type'     => Campaign_Cpt::POST_TYPE,
				// Every status a campaign can be edited into. Anything but
				// publish counts as unpublished below, so a pending, scheduled
				// or private campaign is asked to publish rather than reported
				// as no campaign at all.
				'post_status'   => [ 'publish', 'draft', 'pending', 'future', 'private' ],
				'orderby'       => 'modified',
				'order'         => 'DESC',
				'numberposts'   => self::CAMPAIGN_LOOKUP_LIMIT,
				'no_found_rows' => true,
			]
		);

		$latest       = null;
		$latest_draft = null;
		$ready        = null;
		foreach ( $campaigns as $campaign ) {
			if ( ! $campaign instanceof WP_Post ) {
				continue;
			}

			if ( null === $latest ) {
				$latest = $campaign;
			}

			if ( null === $latest_draft && 'publish' !== $campaign->post_status ) {
				$latest_draft = $campaign;
			}

			if ( self::is_ready( $campaign ) ) {
				$ready = $campaign;
				break;
			}
		}

		if ( null === $latest ) {
			return self::response( self::STEP_CREATE_CAMPAIGN );
		}

		// Mode-aware and inclusive of Offline: a PayPal connection for live
		// mode alone cannot take a test donation, and an Offline-only site
		// is set up.
		if ( ! Payment_Helper::has_usable_gateway() ) {
			return self::response( self::STEP_CONNECT_GATEWAY, $latest );
		}

		if ( null === $ready ) {
			return null !== $latest_draft
				? self::response( self::STEP_PUBLISH_CAMPAIGN, $latest_draft )
				: self::response( self::STEP_NO_READY_CAMPAIGN, $latest );
		}

		// A live-mode site has chosen to take real donations, so a test
		// donation is no longer asked of it.
		if ( 'test' === Payment_Helper::get_payment_mode() && 0 === Donations::count_completed_by_mode( 'test' ) ) {
			return self::response( self::STEP_TEST_DONATION, $ready );
		}

		return self::response( self::STEP_COMPLETE, $ready );
	}

	/**
	 * Whether a campaign is ready: published, not paused or completed, and
	 * with a published default form.
	 *
	 * The gateway is checked site-wide in get(), not per form, so a form whose
	 * payment block offers only a gateway that is not usable still counts as
	 * ready.
	 *
	 * @param WP_Post $campaign Campaign post.
	 * @return bool
	 * @since 1.7.3
	 */
	private static function is_ready( WP_Post $campaign ) {
		if ( 'publish' !== $campaign->post_status ) {
			return false;
		}

		$status = Helper::get_campaign_meta_value( $campaign->ID, 'campaign_status', 'active' );
		if ( in_array( $status, [ 'paused', 'completed' ], true ) ) {
			return false;
		}

		$form_id = Campaign_Cpt::get_default_form_id( $campaign->ID );

		return $form_id > 0 && 'publish' === get_post_status( $form_id );
	}

	/**
	 * Build the response shape.
	 *
	 * @param string       $step     One of the STEP_* constants.
	 * @param WP_Post|null $campaign Campaign the step points at, if any.
	 * @return array{step: string, campaign: array{id: int, title: string, permalink: string|null}|null}
	 * @since 1.7.3
	 */
	private static function response( $step, $campaign = null ) {
		$permalink = null;
		if ( $campaign instanceof WP_Post && 'publish' === $campaign->post_status ) {
			$link      = get_permalink( $campaign );
			$permalink = is_string( $link ) ? $link : null;
		}

		return [
			'step'     => $step,
			'campaign' => $campaign instanceof WP_Post
				? [
					'id'        => $campaign->ID,
					'title'     => html_entity_decode( get_the_title( $campaign ), ENT_QUOTES, 'UTF-8' ),
					'permalink' => $permalink,
				]
				: null,
		];
	}
}
