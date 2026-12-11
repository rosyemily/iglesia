<?php
/**
 * Promotion.
 *
 * @package SureDonation
 * @since 1.7.3
 */

namespace SureDonation\Inc\Admin;

use SureDonation\Inc\Traits\Get_Instance;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A time-boxed sale message shown as a scrolling bar above the SureDonation
 * admin header, in the free plugin only.
 *
 * The window is checked on every request, so the bar appears and goes away on
 * its own, without a plugin update.
 *
 * Temporary: remove in the first release after the sale ends (2026-12-07),
 * together with Promotion_API, the `promotion` key in Admin's localized data,
 * Analytics::track_bfcm_banner(), the PromoBar component and its App hook, and
 * the `sd-marquee` keyframes. The `suredonation_bfcm_2026_banner_stats` option
 * and the user meta left behind are harmless.
 *
 * @since 1.7.3
 */
class Promotion {

	use Get_Instance;

	/**
	 * Id of the running promotion. Also the dismissal key, so a later sale
	 * with a new id shows again for users who dismissed this one.
	 *
	 * @since 1.7.3
	 */
	public const ID = 'suredonation-bfcm-2026';

	/**
	 * Start of the sale, UTC. The sale is already live on the pricing page,
	 * so any time before the release ships works here.
	 *
	 * @since 1.7.3
	 */
	public const STARTS_AT = '2026-11-15 08:00:00';

	/**
	 * End of the sale, UTC: Dec 7, 00:00 PT, right after Dec 6, 11:59:59 PM PT.
	 * Matches the SureForms and SureCookie sale bars.
	 *
	 * @since 1.7.3
	 */
	public const ENDS_AT = '2026-12-07 08:00:00';

	/**
	 * User meta holding the promotion ids a user has dismissed.
	 *
	 * @since 1.7.3
	 */
	public const DISMISSED_META = 'suredonation_dismissed_promotions';

	/**
	 * User meta marking that the user has been counted as shown the bar.
	 *
	 * @since 1.7.3
	 */
	public const SEEN_META = 'suredonation_bfcm_2026_banner_seen';

	/**
	 * Option holding the bar's analytics counts, per action and sale period.
	 * Not autoloaded.
	 *
	 * @since 1.7.3
	 */
	public const STATS_OPTION = 'suredonation_bfcm_2026_banner_stats';

	/**
	 * Actions counted for analytics.
	 *
	 * @since 1.7.3
	 */
	public const ACTIONS = [ 'shown', 'click', 'dismiss' ];

	/**
	 * How long after ENDS_AT the counts keep being reported, in seconds
	 * (30 days). Long enough for the final totals to go out in a few analytics
	 * cycles; after that a site that never updates stops re-sending them.
	 *
	 * @since 1.7.3
	 */
	public const REPORTING_GRACE = 2592000;

	/**
	 * Sale periods, each with its UTC start (00:00 PT). The last period that
	 * has started is the running one. Same keys and starts as the SureForms
	 * sale bar; used only to split the analytics counts and `utm_content`.
	 *
	 * @since 1.7.3
	 */
	public const PHASES = [
		'black-friday'       => '2026-11-15 08:00:00',
		'cyber-monday'       => '2026-11-30 08:00:00',
		'after-cyber-monday' => '2026-12-01 08:00:00',
		'final-hours'        => '2026-12-06 08:00:00',
	];

	/**
	 * The promotion for the current user, or null when it is not live, Pro is
	 * active, the user cannot manage SureDonation, or the user dismissed it.
	 *
	 * Read-only: the "shown" count is recorded by the caller that renders
	 * the bar, through record_shown().
	 *
	 * @since 1.7.3
	 * @param int|null $now Unix timestamp to check the window against. Defaults to now.
	 * @return array<string, mixed>|null
	 */
	public function get_for_current_user( $now = null ) {
		$now = null === $now ? time() : (int) $now;

		if ( ! $this->is_showing( get_current_user_id(), $now ) ) {
			return null;
		}

		$phase   = $this->get_phase( $now );
		$content = $this->get_content( $phase );

		return [
			'id'          => self::ID,
			'phase'       => $phase,
			'ends_at'     => (int) strtotime( self::ENDS_AT . ' UTC' ),
			'timer_label' => __( 'Sale ends in', 'suredonation' ),
			'items'       => $content['items'],
			'cta'         => [
				'label' => $content['cta'],
				'url'   => add_query_arg(
					[
						'utm_source'   => 'suredonation_plugin',
						'utm_medium'   => 'top-bar',
						'utm_campaign' => 'bfcm-2026',
						'utm_content'  => $phase,
					],
					'https://suredonation.com/pricing/'
				),
			],
		];
	}

	/**
	 * Count the bar as shown to a user, once per user.
	 *
	 * @since 1.7.3
	 * @param int      $user_id User ID.
	 * @param int|null $now     Unix timestamp. Defaults to now.
	 * @return bool Whether it was counted.
	 */
	public function record_shown( $user_id, $now = null ) {
		if ( ! $user_id || get_user_meta( $user_id, self::SEEN_META, true ) ) {
			return false;
		}

		update_user_meta( $user_id, self::SEEN_META, '1' );

		return $this->record( 'shown', $now );
	}

	/**
	 * Count a click on the bar's button. Counted only while the bar is
	 * showing to that user.
	 *
	 * @since 1.7.3
	 * @param int      $user_id User ID.
	 * @param int|null $now     Unix timestamp. Defaults to now.
	 * @return bool Whether it was counted.
	 */
	public function record_click( $user_id, $now = null ) {
		$now = null === $now ? time() : (int) $now;

		if ( ! $this->is_showing( $user_id, $now ) ) {
			return false;
		}

		return $this->record( 'click', $now );
	}

	/**
	 * Add one to an analytics count for the running sale period.
	 *
	 * Read-modify-write, so two requests in the same instant can lose a
	 * count; fine for marketing totals.
	 *
	 * @since 1.7.3
	 * @param string   $action One of self::ACTIONS.
	 * @param int|null $now    Unix timestamp. Defaults to now.
	 * @return bool Whether it was counted.
	 */
	public function record( $action, $now = null ) {
		$phase = $this->get_phase( $now );

		if ( '' === $phase || ! in_array( $action, self::ACTIONS, true ) ) {
			return false;
		}

		$stats                      = $this->get_stats();
		$stats[ $action ][ $phase ] = $stats[ $action ][ $phase ] + 1;

		return update_option( self::STATS_OPTION, $stats, false );
	}

	/**
	 * Analytics counts: every action and sale period present, zero when unset.
	 *
	 * @since 1.7.3
	 * @return array<string, array<string, int>>
	 */
	public function get_stats() {
		$stored = get_option( self::STATS_OPTION, [] );
		$stats  = [];

		foreach ( self::ACTIONS as $action ) {
			foreach ( array_keys( self::PHASES ) as $phase ) {
				$value                      = is_array( $stored ) && is_array( $stored[ $action ] ?? null ) ? ( $stored[ $action ][ $phase ] ?? 0 ) : 0;
				$stats[ $action ][ $phase ] = is_numeric( $value ) ? (int) $value : 0;
			}
		}

		return $stats;
	}

	/**
	 * Whether the counts are still reported to analytics: through the sale
	 * and for REPORTING_GRACE after it ends.
	 *
	 * @since 1.7.3
	 * @param int|null $now Unix timestamp. Defaults to now.
	 * @return bool
	 */
	public function is_reporting( $now = null ) {
		$now = null === $now ? time() : (int) $now;

		return $now < strtotime( self::ENDS_AT . ' UTC' ) + self::REPORTING_GRACE;
	}

	/**
	 * Key of the running sale period, or an empty string outside the sale.
	 *
	 * @since 1.7.3
	 * @param int|null $now Unix timestamp. Defaults to now.
	 * @return string
	 */
	public function get_phase( $now = null ) {
		$now = null === $now ? time() : (int) $now;

		if ( ! $this->is_live( $now ) ) {
			return '';
		}

		$running = '';
		foreach ( self::PHASES as $phase => $starts_at ) {
			if ( $now >= strtotime( $starts_at . ' UTC' ) ) {
				$running = $phase;
			}
		}

		return $running;
	}

	/**
	 * Whether the sale window is open.
	 *
	 * @since 1.7.3
	 * @param int|null $now Unix timestamp. Defaults to now.
	 * @return bool
	 */
	public function is_live( $now = null ) {
		$now = null === $now ? time() : (int) $now;

		return $now >= strtotime( self::STARTS_AT . ' UTC' ) && $now < strtotime( self::ENDS_AT . ' UTC' );
	}

	/**
	 * Record that a user dismissed the promotion, and count the first
	 * dismissal for analytics.
	 *
	 * @since 1.7.3
	 * @param int      $user_id User ID.
	 * @param int|null $now     Unix timestamp. Defaults to now.
	 * @return bool
	 */
	public function dismiss( $user_id, $now = null ) {
		$dismissed = $this->get_dismissed( $user_id );

		if ( in_array( self::ID, $dismissed, true ) ) {
			return true;
		}

		$dismissed[] = self::ID;

		if ( ! update_user_meta( $user_id, self::DISMISSED_META, $dismissed ) ) {
			return false;
		}

		$this->record( 'dismiss', $now );

		return true;
	}

	/**
	 * Whether the bar shows to a user at a given time.
	 *
	 * @since 1.7.3
	 * @param int $user_id User ID.
	 * @param int $now     Unix timestamp.
	 * @return bool
	 */
	private function is_showing( $user_id, $now ) {
		return $user_id
			&& current_user_can( 'manage_options' )
			&& ! $this->is_pro_active()
			&& $this->is_live( $now )
			&& ! in_array( self::ID, $this->get_dismissed( $user_id ), true );
	}

	/**
	 * Whether SureDonation Pro is active. Pro users already have the plan, so
	 * they never see the sale.
	 *
	 * @since 1.7.3
	 * @return bool
	 */
	protected function is_pro_active() {
		return defined( 'SUREDONATION_PRO_VER' );
	}

	/**
	 * Promotion ids the user has dismissed.
	 *
	 * @since 1.7.3
	 * @param int $user_id User ID.
	 * @return array<int, string>
	 */
	private function get_dismissed( $user_id ) {
		$dismissed = get_user_meta( $user_id, self::DISMISSED_META, true );

		return is_array( $dismissed ) ? array_values( array_filter( $dismissed, 'is_string' ) ) : [];
	}

	/**
	 * Scrolling segments and button label for a sale period. Each segment is
	 * a list of text parts with a style: plain, bold or accent. Same structure
	 * and periods as the SureForms sale bar; prices match
	 * suredonation.com/pricing (the entry price is the Pro plan's first year).
	 *
	 * @since 1.7.3
	 * @param string $phase Sale period key from self::PHASES.
	 * @return array{items: array<int, array<int, array{text: string, style: string}>>, cta: string}
	 */
	private function get_content( $phase ) {
		$part = static function ( $text, $style = 'plain' ) {
			return [
				'text'  => $text,
				'style' => $style,
			];
		};

		$from_79 = [ $part( __( 'Plans start at', 'suredonation' ) ), $part( '$79', 'accent' ) ];

		switch ( $phase ) {
			case 'final-hours':
				return [
					'items' => [
						[ $part( __( 'Final hours', 'suredonation' ), 'bold' ) ],
						[ $part( __( 'Save', 'suredonation' ) ), $part( __( 'up to 47%', 'suredonation' ), 'accent' ) ],
						$from_79,
					],
					'cta'   => __( 'Get the deal before it ends', 'suredonation' ),
				];
			case 'after-cyber-monday':
				return [
					'items' => [
						[ $part( __( 'Missed Cyber Monday?', 'suredonation' ), 'bold' ) ],
						[ $part( __( 'You can still save', 'suredonation' ) ), $part( __( 'up to 47%', 'suredonation' ), 'accent' ) ],
						$from_79,
					],
					'cta'   => __( 'Pick a plan and save', 'suredonation' ),
				];
			case 'cyber-monday':
				return [
					'items' => [
						[ $part( __( 'Cyber Monday Sale', 'suredonation' ), 'bold' ) ],
						[ $part( __( 'Pay yearly or pay once.', 'suredonation' ) ), $part( __( 'Save up to 47%', 'suredonation' ), 'accent' ) ],
						[ $part( __( 'Save up to $100', 'suredonation' ), 'accent' ) ],
					],
					'cta'   => __( 'View Cyber Monday deals', 'suredonation' ),
				];
			default:
				return [
					'items' => [
						[ $part( __( 'Black Friday Sale', 'suredonation' ), 'bold' ) ],
						[ $part( __( 'Up to 47% off', 'suredonation' ), 'accent' ) ],
						$from_79,
						[ $part( __( 'Lifetime plans from', 'suredonation' ) ), $part( '$299', 'accent' ) ],
					],
					'cta'   => __( 'View Black Friday deals', 'suredonation' ),
				];
		}
	}
}
