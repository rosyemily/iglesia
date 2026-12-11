<?php
/**
 * Caching plugin detection for the Donation Checks card.
 *
 * A page cache or a script optimizer is the most common reason a donation form
 * stops working without anything in SureDonation changing: the cached page
 * carries an old copy of the form, or the payment scripts are combined,
 * deferred or delayed until the payment step cannot build. Naming the plugin
 * on the dashboard, with the exclusion guide one click away, answers most of
 * those tickets before they are written.
 *
 * @package SureDonation
 * @since 1.7.3
 */

namespace SureDonation\Inc\Admin;

use SureDonation\Inc\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects an active caching or optimization plugin.
 *
 * @since 1.7.3
 */
class Caching_Plugins {
	/**
	 * Key inside the main SureDonation option holding dismissed checks.
	 *
	 * Shape: [ check id => what was dismissed ]. For the caching check the value
	 * is the plugin path, so the dismissal covers that plugin only and the row
	 * comes back if a different one is activated.
	 *
	 * @since 1.7.3
	 */
	public const DISMISSED_OPTION_KEY = 'dismissed_checks';

	/**
	 * The exclusion guide every caching row links to.
	 *
	 * @since 1.7.3
	 */
	public const DOC_URL = 'https://suredonation.com/docs/ensure-secure-donations-by-excluding-from-caching-plugins/';

	/**
	 * Known caching and optimization plugins, by path.
	 *
	 * The same list and order SureForms detects with ([sureforms]
	 * inc/helper.php, get_known_caching_plugins()), so the two plugins name the
	 * same culprit on a site that runs both. Order is precedence: on a site
	 * running two, the first one listed is the one named.
	 *
	 * @since 1.7.3
	 * @return array<string,string> Plugin path => display name.
	 */
	public static function get_known() {
		return [
			'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
			'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'            => 'SiteGround Optimizer',
			'autoptimize/autoptimize.php'                => 'Autoptimize',
			'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
			'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
			'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
			'comet-cache/comet-cache.php'                => 'Comet Cache',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'breeze/breeze.php'                          => 'Breeze',
			'nitropack/main.php'                         => 'NitroPack',
			'swift-performance-lite/performance.php'     => 'Swift Performance Lite',
			'wp-cloudflare-page-cache/wp-cloudflare-page-cache.php' => 'Super Page Cache',
			'flying-press/flying-press.php'              => 'FlyingPress',
			'redis-cache/redis-cache.php'                => 'Redis Object Cache',
			'powered-cache/powered-cache.php'            => 'Powered Cache',
			'docket-cache/docket-cache.php'              => 'Docket Cache',
			'seraphinite-accelerator/plugin_root.php'    => 'Seraphinite Accelerator',
		];
	}

	/**
	 * The active caching plugin, if there is one.
	 *
	 * @since 1.7.3
	 * @return array{path:string,name:string}|array{} Empty when none is active.
	 */
	public static function get_active() {
		$active = Helper::get_active_plugin_paths();

		foreach ( self::get_known() as $path => $name ) {
			if ( in_array( $path, $active, true ) ) {
				return [
					'path' => $path,
					'name' => $name,
				];
			}
		}

		return [];
	}

	/**
	 * The active caching plugin, unless the site owner dismissed it.
	 *
	 * @since 1.7.3
	 * @return array{path:string,name:string}|array{} Empty when none is active or it was dismissed.
	 */
	public static function get_active_undismissed() {
		$active = self::get_active();

		if ( empty( $active ) || self::get_dismissed_path() === $active['path'] ) {
			return [];
		}

		return $active;
	}

	/**
	 * Dismiss the caching check for whichever plugin is active now.
	 *
	 * Keyed to the plugin rather than stored as a flag, so a site that moves to
	 * a different caching plugin hears about the new one.
	 *
	 * @since 1.7.3
	 * @return bool True when there was an active plugin to dismiss.
	 */
	public static function dismiss() {
		$active = self::get_active();

		if ( empty( $active ) ) {
			return false;
		}

		$dismissed                   = self::get_dismissed();
		$dismissed['caching_plugin'] = $active['path'];

		Helper::update_suredonation_option( self::DISMISSED_OPTION_KEY, $dismissed );

		return true;
	}

	/**
	 * The guide to excluding donation pages from caching and optimization.
	 *
	 * @param string $medium Where the link is shown, for the campaign tag.
	 * @since 1.7.3
	 * @return string
	 */
	public static function get_doc_url( $medium = 'donation_checks' ) {
		$url = add_query_arg(
			[
				'utm_source'   => 'dashboard',
				'utm_medium'   => sanitize_key( $medium ),
				'utm_campaign' => 'caching_plugin',
			],
			self::DOC_URL
		);

		/**
		 * Filters the caching exclusion guide URL shown on the dashboard.
		 *
		 * @param string $url    Guide URL.
		 * @param string $medium Where the link is shown.
		 * @since 1.7.3
		 */
		return Helper::get_string_value( apply_filters( 'suredonation_caching_plugin_doc_url', $url, $medium ) );
	}

	/**
	 * Every dismissed check.
	 *
	 * @since 1.7.3
	 * @return array<string,string>
	 */
	private static function get_dismissed() {
		$stored = Helper::get_array_value( Helper::get_suredonation_option( self::DISMISSED_OPTION_KEY, [] ) );
		$clean  = [];

		foreach ( $stored as $id => $value ) {
			if ( is_string( $id ) && is_string( $value ) ) {
				$clean[ $id ] = $value;
			}
		}

		return $clean;
	}

	/**
	 * The plugin path the caching check was dismissed for, or ''.
	 *
	 * @since 1.7.3
	 * @return string
	 */
	private static function get_dismissed_path() {
		return self::get_dismissed()['caching_plugin'] ?? '';
	}
}
