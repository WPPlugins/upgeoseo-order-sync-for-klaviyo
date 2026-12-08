<?php

namespace UPGeoSEO\Klaviyo\Rest;

use UPGeoSEO\Klaviyo\Connection\Connector;
use UPGeoSEO\Klaviyo\Connection\KeyStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class ConnectionController {

	const ROUTE_NAMESPACE = 'upgeoseo-kl/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/connection',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'connect' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => array(
						'private_key' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => array( self::class, 'sanitize_key' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'disconnect' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/connection/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'recheck' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * @param mixed $value The parameter.
	 */
	public static function sanitize_key( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	public static function get(): WP_REST_Response {
		return new WP_REST_Response( KeyStore::view() );
	}

	/**
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect( WP_REST_Request $request ) {
		$key = $request->get_param( 'private_key' );
		return self::respond(
			static function () use ( $key ) {
				return Connector::connect( is_string( $key ) ? $key : '' );
			}
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function recheck() {
		return self::respond( array( Connector::class, 'recheck' ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function disconnect() {
		return self::respond( array( Connector::class, 'disconnect' ) );
	}

	/**
	 * @param callable $action Returns KeyStore::view() or a WP_Error.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function respond( callable $action ) {
		try {
			$result = $action();
		} catch ( \Throwable $e ) {
			return new WP_Error(
				'upgeoseo_kl_unexpected',
				__( 'Something went wrong while talking to Klaviyo. Please try again.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 500 )
			);
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result );
	}
}
