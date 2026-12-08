<?php

namespace UPGeoSEO\Klaviyo\Log;

use UPGeoSEO\Klaviyo\Api\Response;

defined( 'ABSPATH' ) || exit;

final class Health {

	const OPTION = 'upgeoseo_kl_health';

	const HOURS = 24;

	public static function hook(): void {
		add_action( 'upgeoseo_kl_api_call', array( self::class, 'record' ), 10, 4 );
	}

	/**
	 * @param mixed $method       HTTP method.
	 * @param mixed $path         Path.
	 * @param mixed $request_body Request body.
	 * @param mixed $response     The result.
	 */
	public static function record( $method, $path, $request_body, $response ): void {
		if ( ! $response instanceof Response ) {
			return;
		}
		$ok = $response->is_ok();
		if ( ! $ok && Context::SCOPE_CHECK === Context::current()['moment'] ) {
			return;
		}
		$health = self::get();
		$now    = gmdate( 'Y-m-d\TH:i:s+00:00' );
		$hour   = gmdate( 'Y-m-d\TH' );
		$bucket = isset( $health['hours'][ $hour ] ) ? $health['hours'][ $hour ] : array(
			'ok'     => 0,
			'failed' => 0,
		);
		if ( $ok ) {
			++$bucket['ok'];
			$health['last_ok_at'] = $now;
		} else {
			++$bucket['failed'];
			$health['last_failure'] = array(
				'at'     => $now,
				'kind'   => $response->kind(),
				'status' => $response->status(),
				'detail' => mb_substr( $response->error_detail(), 0, 300 ),
			);
		}
		$health['hours'][ $hour ] = $bucket;
		$health['hours']          = self::recent( $health['hours'] );
		update_option( self::OPTION, $health, false );
	}

	/**
	 * @return array{last_ok_at: string, last_failure: array<string, mixed>, hours: array<string, array{ok: int, failed: int}>}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$hours  = array();
		foreach ( isset( $stored['hours'] ) && is_array( $stored['hours'] ) ? $stored['hours'] : array() as $hour => $counts ) {
			$hours[ (string) $hour ] = array(
				'ok'     => isset( $counts['ok'] ) ? (int) $counts['ok'] : 0,
				'failed' => isset( $counts['failed'] ) ? (int) $counts['failed'] : 0,
			);
		}
		return array(
			'last_ok_at'   => isset( $stored['last_ok_at'] ) ? (string) $stored['last_ok_at'] : '',
			'last_failure' => isset( $stored['last_failure'] ) && is_array( $stored['last_failure'] ) ? $stored['last_failure'] : array(),
			'hours'        => self::recent( $hours ),
		);
	}

	/**
	 * @return array{ok: int, failed: int}
	 */
	public static function totals(): array {
		$totals = array(
			'ok'     => 0,
			'failed' => 0,
		);
		foreach ( self::get()['hours'] as $counts ) {
			$totals['ok']     += $counts['ok'];
			$totals['failed'] += $counts['failed'];
		}
		return $totals;
	}

	/**
	 * @param array<string, array{ok: int, failed: int}> $hours Buckets by hour (Y-m-d\TH, UTC).
	 * @return array<string, array{ok: int, failed: int}>
	 */
	private static function recent( array $hours ): array {
		$oldest = gmdate( 'Y-m-d\TH', time() - ( self::HOURS - 1 ) * HOUR_IN_SECONDS );
		return array_filter(
			$hours,
			static function ( $hour ) use ( $oldest ): bool {
				return strcmp( (string) $hour, $oldest ) >= 0;
			},
			ARRAY_FILTER_USE_KEY
		);
	}
}
