<?php

namespace UPGeoSEO\Klaviyo\Rest;

use UPGeoSEO\Klaviyo\Api\Client;
use UPGeoSEO\Klaviyo\Api\Response;
use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Consent\Lists;
use UPGeoSEO\Klaviyo\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class SettingsController {

	const LIST_ID_PATTERN = '/^[A-Za-z0-9]{1,64}$/';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			ConnectionController::ROUTE_NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get' ),
					'permission_callback' => array( ConnectionController::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save' ),
					'permission_callback' => array( ConnectionController::class, 'can_manage' ),
					'args'                => array(
						'consent_list_id' => array(
							'type'              => 'string',
							'sanitize_callback' => array( self::class, 'trim' ),
						),
						'consent_label'   => array(
							'type'              => 'string',
							'sanitize_callback' => array( self::class, 'sanitize_label' ),
						),
						'log_bodies'      => array(
							'type' => 'boolean',
						),
					),
				),
			)
		);
		register_rest_route(
			ConnectionController::ROUTE_NAMESPACE,
			'/lists',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'lists' ),
				'permission_callback' => array( ConnectionController::class, 'can_manage' ),
			)
		);
	}

	/**
	 * @param mixed $value The parameter.
	 */
	public static function trim( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * @param mixed $value The parameter.
	 */
	public static function sanitize_label( $value ): string {
		return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, Consent::LABEL_LIMIT ) : '';
	}

	public static function get(): WP_REST_Response {
		return new WP_REST_Response( self::view() );
	}

	/**
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		$changes = array();
		if ( null !== $request->get_param( 'log_bodies' ) ) {
			$changes['log_bodies'] = (bool) $request->get_param( 'log_bodies' );
		}
		if ( null !== $request->get_param( 'consent_label' ) ) {
			$changes['consent_label'] = (string) $request->get_param( 'consent_label' );
		}

		$list_id = $request->get_param( 'consent_list_id' );
		if ( null !== $list_id ) {
			$list_id = (string) $list_id;
			if ( '' === $list_id ) {
				$changes['consent_list_id']   = '';
				$changes['consent_list_name'] = '';
			} else {
				$list = self::confirm_list( $list_id );
				if ( is_wp_error( $list ) ) {
					return $list;
				}
				$changes['consent_list_id']   = $list['id'];
				$changes['consent_list_name'] = $list['name'];
			}
		}

		Settings::update( $changes );
		return new WP_REST_Response( self::view() );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function lists() {
		$key = self::key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$result = Lists::load( new Client( $key ) );
		if ( $result instanceof Response ) {
			return self::klaviyo_error( $result, $key );
		}
		return new WP_REST_Response( $result );
	}

	/**
	 * @return array{consent_list_id: string, consent_list_name: string, consent_label: string, default_label: string, log_bodies: bool}
	 */
	private static function view(): array {
		$settings = Settings::get();
		return array(
			'consent_list_id'   => (string) $settings['consent_list_id'],
			'consent_list_name' => (string) $settings['consent_list_name'],
			'consent_label'     => (string) $settings['consent_label'],
			'default_label'     => Consent::default_label(),
			'log_bodies'        => (bool) $settings['log_bodies'],
		);
	}

	/**
	 * @return array{id: string, name: string, opt_in_process: string}|WP_Error
	 */
	private static function confirm_list( string $list_id ) {
		if ( 1 !== preg_match( self::LIST_ID_PATTERN, $list_id ) ) {
			return new WP_Error(
				'upgeoseo_kl_invalid_list',
				__( 'That is not a Klaviyo list ID. Choose a list, or copy the ID from the list\'s settings in Klaviyo.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 400 )
			);
		}
		$key = self::key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$response = ( new Client( $key ) )->get_list( $list_id );
		if ( 404 === $response->status() ) {
			return new WP_Error(
				'upgeoseo_kl_list_not_found',
				__( 'Klaviyo has no list with that ID in the connected account.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 400 )
			);
		}
		if ( ! $response->is_ok() ) {
			return self::klaviyo_error( $response, $key );
		}
		$body  = $response->body();
		$entry = Lists::entry( isset( $body['data'] ) ? $body['data'] : null );
		if ( null === $entry ) {
			return self::klaviyo_error( $response, $key );
		}
		return $entry;
	}

	/**
	 * @return string|WP_Error
	 */
	private static function key() {
		$key = KeyStore::CONNECTED === KeyStore::status() ? KeyStore::key() : null;
		if ( null === $key ) {
			return new WP_Error(
				'upgeoseo_kl_not_connected',
				__( 'Connect a working Klaviyo key first.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 409 )
			);
		}
		return $key;
	}

	private static function klaviyo_error( Response $response, string $key ): WP_Error {
		switch ( $response->kind() ) {
			case Response::INVALID_KEY:
				KeyStore::mark_rejected( $key );
				return new WP_Error(
					'upgeoseo_kl_key_rejected',
					__( 'Klaviyo no longer accepts the stored key. Enter a new private API key.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 409 )
				);
			case Response::MISSING_SCOPE:
				return new WP_Error(
					'upgeoseo_kl_missing_scope',
					sprintf(
						/* translators: %s: comma-separated scopes, such as lists:read. */
						__( 'The key lacks %s. Give the key these scopes in Klaviyo, then click Recheck.', 'upgeoseo-order-sync-for-klaviyo' ),
						implode( ', ', array() !== $response->missing_scopes() ? $response->missing_scopes() : array( 'lists:read' ) )
					),
					array( 'status' => 400 )
				);
			case Response::RATE_LIMITED:
				$seconds = (int) $response->retry_after();
				return new WP_Error(
					'upgeoseo_kl_rate_limited',
					sprintf(
						/* translators: %d: seconds to wait. */
						_n( 'Klaviyo asked to slow down. Please try again in %d second.', 'Klaviyo asked to slow down. Please try again in %d seconds.', $seconds, 'upgeoseo-order-sync-for-klaviyo' ),
						$seconds
					),
					array(
						'status'      => 429,
						'retry_after' => $seconds,
					)
				);
			default:
				return new WP_Error(
					'upgeoseo_kl_unreachable',
					__( 'Klaviyo could not be reached. Please try again in a minute.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 502 )
				);
		}
	}
}
