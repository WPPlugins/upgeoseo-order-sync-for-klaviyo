<?php

namespace UPGeoSEO\Klaviyo\Connection;

use UPGeoSEO\Klaviyo\Api\Client;

defined( 'ABSPATH' ) || exit;

final class KeyStore {

	const OPTION = 'upgeoseo_kl_connection';

	const CONSTANT = 'UPGEOSEO_KL_ENCRYPTION_KEY';

	const MIN_CONSTANT_LENGTH = 32;

	const SCHEME = 'v1:';

	const MASK = '••••';

	const NOT_CONNECTED   = 'not_connected';
	const CONNECTED       = 'connected';
	const NEEDS_RECONNECT = 'needs_reconnect';

	/**
	 * @param array{account: array{id: string, name: string}, scopes: array<string, string>} $check ConnectionCheck::run().
	 */
	public static function save( string $key, array $check ): void {
		self::write(
			array(
				'key'        => self::encrypt( $key ),
				'key_last4'  => substr( $key, -4 ),
				'account'    => $check['account'],
				'scopes'     => $check['scopes'],
				'checked_at' => time(),
				'revision'   => Client::REVISION,
				'rejected'   => false,
			)
		);
	}

	/**
	 * @param array{account: array{id: string, name: string}, scopes: array<string, string>} $check ConnectionCheck::run().
	 */
	public static function update_check( array $check ): void {
		$stored = self::stored();
		if ( null === $stored ) {
			return;
		}
		$stored['account']    = $check['account'];
		$stored['scopes']     = $check['scopes'];
		$stored['checked_at'] = time();
		$stored['revision']   = Client::REVISION;
		$stored['rejected']   = false;
		self::write( $stored );
	}

	/**
	 * @param string $key The key the rejected request carried.
	 */
	public static function mark_rejected( string $key ): void {
		$stored = self::stored();
		if ( null === $stored ) {
			return;
		}
		$current = self::decrypt( $stored['key'] );
		if ( null === $current || ! hash_equals( $current, $key ) ) {
			return;
		}
		$stored['rejected']   = true;
		$stored['checked_at'] = time();
		self::write( $stored );
	}

	public static function forget(): void {
		delete_option( self::OPTION );
	}

	public static function key(): ?string {
		$stored = self::stored();
		return null === $stored ? null : self::decrypt( $stored['key'] );
	}

	public static function status(): string {
		return self::view()['status'];
	}

	/**
	 * @return array{status: string, reason: string, account: array{id: string, name: string}|null, key_mask: string|null, scopes: array<string, string>, missing_scopes: string[], checked_at: string|null, revision: string}
	 */
	public static function view(): array {
		$stored = self::stored();
		if ( null === $stored ) {
			return array(
				'status'         => self::NOT_CONNECTED,
				'reason'         => '',
				'account'        => null,
				'key_mask'       => null,
				'scopes'         => array(),
				'missing_scopes' => array(),
				'checked_at'     => null,
				'revision'       => Client::REVISION,
			);
		}
		$reason = '';
		if ( null === self::decrypt( $stored['key'] ) ) {
			$reason = 'undecryptable';
		} elseif ( $stored['rejected'] ) {
			$reason = 'rejected';
		}
		return array(
			'status'         => '' === $reason ? self::CONNECTED : self::NEEDS_RECONNECT,
			'reason'         => $reason,
			'account'        => $stored['account'],
			'key_mask'       => self::MASK . $stored['key_last4'],
			'scopes'         => $stored['scopes'],
			'missing_scopes' => ConnectionCheck::missing( $stored['scopes'] ),
			'checked_at'     => $stored['checked_at'] > 0 ? gmdate( 'c', $stored['checked_at'] ) : null,
			'revision'       => $stored['revision'],
		);
	}

	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext stored as text, not obfuscation. #75
		return self::SCHEME . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::secret() ) );
	}

	public static function decrypt( string $stored ): ?string {
		if ( 0 !== strpos( $stored, self::SCHEME ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext stored as text, not obfuscation. #75
		$raw = base64_decode( substr( $stored, strlen( self::SCHEME ) ), true );
		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		try {
			$plain = sodium_crypto_secretbox_open(
				substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
				self::secret()
			);
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_string( $plain ) ? $plain : null;
	}

	private static function secret(): string {
		$material = wp_salt( 'auth' );
		if ( defined( self::CONSTANT ) ) {
			$constant = constant( self::CONSTANT );
			if ( is_string( $constant ) && strlen( $constant ) >= self::MIN_CONSTANT_LENGTH ) {
				$material = $constant;
			}
		}
		return sodium_crypto_generichash( 'upgeoseo-kl-key|v1|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * @return array{key: string, key_last4: string, account: array{id: string, name: string}, scopes: array<string, string>, checked_at: int, revision: string, rejected: bool}|null
	 */
	private static function stored(): ?array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || ! isset( $stored['key'] ) || ! is_string( $stored['key'] ) ) {
			return null;
		}
		$account = isset( $stored['account'] ) && is_array( $stored['account'] ) ? $stored['account'] : array();
		$scopes  = isset( $stored['scopes'] ) && is_array( $stored['scopes'] ) ? $stored['scopes'] : array();
		return array(
			'key'        => $stored['key'],
			'key_last4'  => isset( $stored['key_last4'] ) && is_string( $stored['key_last4'] ) ? $stored['key_last4'] : '',
			'account'    => array(
				'id'   => isset( $account['id'] ) && is_string( $account['id'] ) ? $account['id'] : '',
				'name' => isset( $account['name'] ) && is_string( $account['name'] ) ? $account['name'] : '',
			),
			'scopes'     => array_filter( $scopes, 'is_string' ),
			'checked_at' => isset( $stored['checked_at'] ) ? (int) $stored['checked_at'] : 0,
			'revision'   => isset( $stored['revision'] ) && is_string( $stored['revision'] ) ? $stored['revision'] : Client::REVISION,
			'rejected'   => ! empty( $stored['rejected'] ),
		);
	}

	/**
	 * @param array<string, mixed> $value The connection.
	 */
	private static function write( array $value ): void {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, $value, '', false );
			return;
		}
		update_option( self::OPTION, $value, false );
	}
}
