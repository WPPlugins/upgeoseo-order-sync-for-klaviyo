<?php

namespace UPGeoSEO\Klaviyo\Log;

use UPGeoSEO\Klaviyo\Api\Response;
use UPGeoSEO\Klaviyo\Settings;

defined( 'ABSPATH' ) || exit;

final class CallLog {

	const SOURCE = 'upgeoseo-order-sync-for-klaviyo';

	const BODY_LIMIT = 8192;

	public static function hook(): void {
		add_action( 'upgeoseo_kl_api_call', array( self::class, 'record' ), 10, 6 );
	}

	/**
	 * @param mixed $method        HTTP method.
	 * @param mixed $path          Path under /api/.
	 * @param mixed $request_body  Request body as JSON, key masked.
	 * @param mixed $response      The result.
	 * @param mixed $response_body Response body as JSON, key masked.
	 * @param mixed $duration_ms   Milliseconds.
	 */
	public static function record( $method, $path, $request_body, $response, $response_body = '', $duration_ms = 0 ): void {
		if ( ! $response instanceof Response || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$where   = Context::current();
		$failed  = ! $response->is_ok() && Context::SCOPE_CHECK !== $where['moment'];
		$message = sprintf( '%1$s %2$s %3$d %4$s %5$d ms', (string) $method, (string) $path, $response->status(), $response->kind(), (int) $duration_ms );
		if ( $where['order_id'] > 0 ) {
			$message .= sprintf( ' (order %1$d, %2$s)', $where['order_id'], $where['moment'] );
		} elseif ( '' !== $where['moment'] ) {
			$message .= ' (' . $where['moment'] . ')';
		}
		$context = array(
			'source'       => self::SOURCE,
			'method'       => (string) $method,
			'path'         => (string) $path,
			'status'       => $response->status(),
			'kind'         => $response->kind(),
			'duration_ms'  => (int) $duration_ms,
			'order_id'     => $where['order_id'],
			'moment'       => $where['moment'],
			'error_code'   => $response->error_code(),
			'error_detail' => $response->error_detail(),
		);

		$logger = wc_get_logger();
		$logger->log( $failed ? 'error' : 'info', $message, $context );
		if ( ! empty( Settings::get()['log_bodies'] ) ) {
			/**
			 * @param string $request_body The request body as JSON.
			 * @param string $path         Path under /api/.
			 */
			$request_body = apply_filters( 'upgeoseo_kl_logged_request_body', (string) $request_body, (string) $path );
			$logger->log(
				'debug',
				$message . ' bodies',
				$context + array(
					'request_body'  => self::cut( (string) $request_body ),
					'response_body' => self::cut( (string) $response_body ),
				)
			);
		}
	}

	private static function cut( string $text ): string {
		if ( strlen( $text ) <= self::BODY_LIMIT ) {
			return $text;
		}
		return function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, self::BODY_LIMIT, 'UTF-8' ) : self::cut_bytes( $text, self::BODY_LIMIT );
	}

	public static function cut_bytes( string $text, int $limit ): string {
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}
		return (string) preg_replace( '/(?:[\xC0-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF7][\x80-\xBF]{0,2})$/', '', substr( $text, 0, $limit ) );
	}
}
