<?php

namespace UPGeoSEO\Klaviyo\Connection;

use UPGeoSEO\Klaviyo\Api\Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Connector {

	const CHECK_LOCK = 'upgeoseo_kl_check_lock';

	const LOCK_SECONDS = 10;

	/**
	 * @return array<string, mixed>|WP_Error KeyStore::view(), or why nothing was stored.
	 */
	public static function connect( string $key ) {
		$key   = trim( $key );
		$error = ConnectionCheck::validate_format( $key );
		if ( null !== $error ) {
			return $error;
		}
		$result = ( new ConnectionCheck() )->run( new Client( $key ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		KeyStore::save( $key, $result );
		set_transient( self::CHECK_LOCK, 1, self::LOCK_SECONDS );
		return KeyStore::view();
	}

	/**
	 * @return array<string, mixed>|WP_Error KeyStore::view(), or why the check did not run or failed.
	 */
	public static function recheck() {
		$key = KeyStore::key();
		if ( null === $key ) {
			return new WP_Error(
				'upgeoseo_kl_not_connected',
				__( 'No key is stored. Connect a private API key first.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 400 )
			);
		}
		if ( false !== get_transient( self::CHECK_LOCK ) ) {
			return new WP_Error(
				'upgeoseo_kl_check_too_soon',
				sprintf(
					/* translators: %d: seconds to wait. */
					__( 'The connection was just checked. Please wait %d seconds before checking again.', 'upgeoseo-order-sync-for-klaviyo' ),
					self::LOCK_SECONDS
				),
				array(
					'status'      => 429,
					'retry_after' => self::LOCK_SECONDS,
				)
			);
		}
		set_transient( self::CHECK_LOCK, 1, self::LOCK_SECONDS );

		$result = ( new ConnectionCheck() )->run( new Client( $key ) );
		if ( is_wp_error( $result ) ) {
			if ( 'upgeoseo_kl_invalid_key' === $result->get_error_code() ) {
				KeyStore::mark_rejected( $key );
				return new WP_Error(
					'upgeoseo_kl_key_rejected',
					__( 'Klaviyo no longer accepts the stored key. It may have been revoked: enter a new private API key.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 400 )
				);
			}
			return $result;
		}
		KeyStore::update_check( $result );
		return KeyStore::view();
	}

	/**
	 * @return array<string, mixed> KeyStore::view().
	 */
	public static function disconnect(): array {
		KeyStore::forget();
		delete_transient( self::CHECK_LOCK );
		return KeyStore::view();
	}
}
