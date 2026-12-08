<?php

namespace UPGeoSEO\Klaviyo\Connection;

use UPGeoSEO\Klaviyo\Api\Client;
use UPGeoSEO\Klaviyo\Api\Response;
use UPGeoSEO\Klaviyo\Log\Context;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class ConnectionCheck {

	const PRESENT   = 'present';
	const MISSING   = 'missing';
	const UNCHECKED = 'unchecked';

	const MAX_KEY_LENGTH = 200;

	const PRESENT_STATUSES = array( 400, 404, 409, 422 );

	const REQUIRED_SCOPES = array( 'accounts:read', 'events:write', 'profiles:write', 'lists:write', 'subscriptions:write' );

	const PROBES = array(
		'events:write'        => array( 'POST', 'events/' ),
		'profiles:write'      => array( 'POST', 'profile-import/' ),
		'lists:write'         => array( 'PATCH', 'lists/upgeoseo-kl-scope-check/' ),
		'subscriptions:write' => array( 'POST', 'profile-suppression-bulk-delete-jobs/' ),
	);

	/**
	 * @return WP_Error|null Null when the format is acceptable.
	 */
	public static function validate_format( string $key ): ?WP_Error {
		$key = trim( $key );
		if ( 1 === preg_match( '/^[A-Za-z0-9]{6}$/', $key ) ) {
			return new WP_Error(
				'upgeoseo_kl_public_key',
				__( 'This is your public API key (site ID). The plugin needs a private API key: in Klaviyo, open Settings → API keys and create a private key. It starts with pk_.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 400 )
			);
		}
		if ( '' === $key || strlen( $key ) > self::MAX_KEY_LENGTH || 0 !== strpos( $key, 'pk_' ) || 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $key ) ) {
			return new WP_Error(
				'upgeoseo_kl_key_format',
				__( 'A Klaviyo private API key starts with pk_. Copy the whole key from Klaviyo → Settings → API keys.', 'upgeoseo-order-sync-for-klaviyo' ),
				array( 'status' => 400 )
			);
		}
		return null;
	}

	/**
	 * @return string[]
	 */
	public static function required_scopes(): array {
		/**
		 * @param mixed $scopes A list of scopes such as "events:write". Anything that is not a string is ignored.
		 */
		$scopes = apply_filters( 'upgeoseo_kl_required_scopes', self::REQUIRED_SCOPES );
		if ( ! is_array( $scopes ) ) {
			return self::REQUIRED_SCOPES;
		}
		return array_values( array_unique( array_filter( $scopes, 'is_string' ) ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}> Scope => [method, path under /api/].
	 */
	private static function probes(): array {
		/**
		 * @param mixed $probes Scope => [method, path under /api/]. Malformed entries are ignored.
		 */
		$filtered = apply_filters( 'upgeoseo_kl_scope_probes', self::PROBES );
		$probes   = array();
		foreach ( is_array( $filtered ) ? $filtered : self::PROBES as $scope => $probe ) {
			if ( ! is_string( $scope ) || ! is_array( $probe ) || 2 !== count( $probe ) ) {
				continue;
			}
			list( $method, $path ) = array_values( $probe );
			if ( is_string( $method ) && is_string( $path ) ) {
				$probes[ $scope ] = array( $method, $path );
			}
		}
		return $probes;
	}

	/**
	 * @param array<string, string> $scopes Scope => status.
	 * @return string[]
	 */
	public static function missing( array $scopes ): array {
		return array_keys(
			array_filter(
				$scopes,
				static function ( string $status ): bool {
					return self::MISSING === $status;
				}
			)
		);
	}

	/**
	 * @return array{account: array{id: string, name: string}, scopes: array<string, string>}|WP_Error
	 */
	public function run( Client $client ) {
		$accounts = $client->get_accounts();
		if ( ! $accounts->is_ok() ) {
			return self::accounts_error( $accounts );
		}

		$scopes = array();
		$probes = self::probes();
		foreach ( self::required_scopes() as $scope ) {
			if ( 'accounts:read' === $scope ) {
				$scopes[ $scope ] = self::PRESENT;
				continue;
			}
			if ( ! isset( $probes[ $scope ] ) ) {
				$scopes[ $scope ] = self::UNCHECKED;
				continue;
			}
			list( $method, $path ) = $probes[ $scope ];
			$scopes[ $scope ]      = self::verdict(
				Context::with(
					0,
					Context::SCOPE_CHECK,
					static function () use ( $client, $method, $path ) {
						return $client->request( $method, $path, array( 'data' => new \stdClass() ) );
					}
				)
			);
		}

		return array(
			'account' => self::account( $accounts->body() ),
			'scopes'  => $scopes,
		);
	}

	private static function verdict( Response $probe ): string {
		if ( in_array( $probe->status(), self::PRESENT_STATUSES, true ) ) {
			return self::PRESENT;
		}
		if ( 403 === $probe->status() ) {
			return self::MISSING;
		}
		return self::UNCHECKED;
	}

	/**
	 * @param array<mixed> $body Get Accounts' body.
	 * @return array{id: string, name: string}
	 */
	private static function account( array $body ): array {
		$first   = isset( $body['data'][0] ) && is_array( $body['data'][0] ) ? $body['data'][0] : array();
		$contact = isset( $first['attributes']['contact_information'] ) && is_array( $first['attributes']['contact_information'] )
			? $first['attributes']['contact_information'] : array();
		return array(
			'id'   => isset( $first['id'] ) && is_scalar( $first['id'] ) ? sanitize_text_field( (string) $first['id'] ) : '',
			'name' => isset( $contact['organization_name'] ) && is_scalar( $contact['organization_name'] ) ? sanitize_text_field( (string) $contact['organization_name'] ) : '',
		);
	}

	private static function accounts_error( Response $accounts ): WP_Error {
		switch ( $accounts->kind() ) {
			case Response::INVALID_KEY:
				return new WP_Error(
					'upgeoseo_kl_invalid_key',
					__( 'Klaviyo did not accept this key. Check that you copied the whole private key, and that it has not been revoked in Klaviyo.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 400 )
				);
			case Response::MISSING_SCOPE:
				return new WP_Error(
					'upgeoseo_kl_missing_accounts_scope',
					__( 'This key cannot read your Klaviyo account (scope accounts:read). Create a private key with Read access to Accounts and the scopes the plugin lists.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 400 )
				);
			case Response::RATE_LIMITED:
				$seconds = (int) $accounts->retry_after();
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
					__( 'Klaviyo could not be reached, so the key was not checked. Please try again in a minute.', 'upgeoseo-order-sync-for-klaviyo' ),
					array( 'status' => 502 )
				);
		}
	}
}
