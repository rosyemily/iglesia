<?php
/**
 * Promotion REST endpoints.
 *
 * Routes (under `suredonation/v1`):
 *  - POST /promotion/dismiss — hide the admin sale bar for the current user, for good
 *  - POST /promotion/click   — count a click on the sale bar's button for analytics
 *
 * @package SureDonation
 * @since 1.7.3
 */

namespace SureDonation\Inc\API;

use SureDonation\Inc\Admin\Promotion;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Promotion REST API endpoints.
 *
 * @since 1.7.3
 */
class Promotion_API {
	/**
	 * Return endpoint definitions for Rest_Api to register.
	 *
	 * @return array<string,mixed>
	 * @since 1.7.3
	 */
	public function get_endpoints() {
		$args = [
			'id' => [
				'type'     => 'string',
				'required' => true,
				'enum'     => [ Promotion::ID ],
			],
		];

		return [
			'/promotion/dismiss' => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'dismiss' ],
				'permission_callback' => [ $this, 'check_permissions' ],
				'args'                => $args,
			],
			'/promotion/click'   => [
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'click' ],
				'permission_callback' => [ $this, 'check_permissions' ],
				'args'                => $args,
			],
		];
	}

	/**
	 * Permission gate: manage_options plus a valid wp_rest nonce, since the
	 * only route here is a write.
	 *
	 * @param WP_REST_Request<array<string,mixed>> $request Current request.
	 * @return bool|WP_Error
	 * @since 1.7.3
	 */
	public function check_permissions( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Invalid or missing nonce.', 'suredonation' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * POST /promotion/dismiss.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.7.3
	 */
	public function dismiss() {
		if ( ! Promotion::get_instance()->dismiss( get_current_user_id() ) ) {
			return new WP_Error(
				'suredonation_promotion_dismiss_failed',
				__( 'Could not dismiss the promotion. Please try again.', 'suredonation' ),
				[ 'status' => 500 ]
			);
		}

		return new WP_REST_Response( [ 'success' => true ] );
	}

	/**
	 * POST /promotion/click.
	 *
	 * Counts a click on the sale bar's button for analytics, only while the
	 * bar is showing to the current user.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.7.3
	 */
	public function click() {
		if ( ! Promotion::get_instance()->record_click( get_current_user_id() ) ) {
			return new WP_Error(
				'suredonation_promotion_hidden',
				__( 'The promotion is not showing.', 'suredonation' ),
				[ 'status' => 400 ]
			);
		}

		return new WP_REST_Response( [ 'success' => true ] );
	}
}
