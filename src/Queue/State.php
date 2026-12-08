<?php

namespace UPGeoSEO\Klaviyo\Queue;

use UPGeoSEO\Klaviyo\Api\Response;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class State {

	const META_PREFIX = '_upgeoseo_kl_sync_';

	const QUEUED          = 'queued';
	const RETRYING        = 'retrying';
	const ACCEPTED        = 'accepted';
	const NEEDS_ATTENTION = 'needs_attention';
	const SKIPPED         = 'skipped';

	const IN_FLIGHT_OR_DONE = array( self::QUEUED, self::RETRYING, self::ACCEPTED );

	const DETAIL_LIMIT = 300;

	/**
	 * @return array{state: string, attempts: int, updated_at: string, reason: string, error: array<string, mixed>, missing_scopes: string[], accepted_ids: string[], action_id: int}
	 */
	public static function get( WC_Order $order, string $moment ): array {
		$stored = $order->get_meta( self::META_PREFIX . $moment );
		$stored = is_array( $stored ) ? $stored : array();
		$state  = array(
			'state'          => isset( $stored['state'] ) ? (string) $stored['state'] : '',
			'attempts'       => isset( $stored['attempts'] ) ? (int) $stored['attempts'] : 0,
			'updated_at'     => isset( $stored['updated_at'] ) ? (string) $stored['updated_at'] : '',
			'reason'         => isset( $stored['reason'] ) ? (string) $stored['reason'] : '',
			'error'          => isset( $stored['error'] ) && is_array( $stored['error'] ) ? $stored['error'] : array(),
			'missing_scopes' => isset( $stored['missing_scopes'] ) && is_array( $stored['missing_scopes'] ) ? array_values( array_map( 'strval', $stored['missing_scopes'] ) ) : array(),
			'accepted_ids'   => isset( $stored['accepted_ids'] ) && is_array( $stored['accepted_ids'] ) ? array_values( array_map( 'strval', $stored['accepted_ids'] ) ) : array(),
			'action_id'      => isset( $stored['action_id'] ) ? (int) $stored['action_id'] : 0,
		);
		if ( in_array( $state['state'], array( self::QUEUED, self::RETRYING ), true ) ) {
			$gone = Queue::gone( $state['action_id'] );
			if ( '' !== $gone ) {
				$state['state']  = self::NEEDS_ATTENTION;
				$state['reason'] = $gone;
			}
		}
		return $state;
	}

	/**
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed> The new state.
	 */
	public static function set( WC_Order $order, string $moment, array $changes ): array {
		$state               = array_merge( self::get( $order, $moment ), $changes );
		$state['updated_at'] = gmdate( 'Y-m-d\TH:i:s+00:00' );
		if ( isset( $state['error']['detail'] ) ) {
			$state['error']['detail'] = self::truncate( (string) $state['error']['detail'] );
		}
		$order->update_meta_data( self::META_PREFIX . $moment, $state );
		$order->save_meta_data();
		return $state;
	}

	/**
	 * @param int                  $action_id What Queue::enqueue() returned.
	 * @param array<string, mixed> $changes   Other fields to change.
	 * @return array<string, mixed> The new state.
	 */
	public static function in_flight( WC_Order $order, string $moment, string $state, int $action_id, array $changes ): array {
		if ( $action_id <= 0 ) {
			$changes['state']     = self::NEEDS_ATTENTION;
			$changes['reason']    = 'queue_failed';
			$changes['action_id'] = 0;
			return self::set( $order, $moment, $changes );
		}
		$changes['state']     = $state;
		$changes['action_id'] = $action_id;
		return self::set( $order, $moment, $changes );
	}

	public static function may_queue( WC_Order $order, string $moment ): bool {
		return ! in_array( self::get( $order, $moment )['state'], self::IN_FLIGHT_OR_DONE, true );
	}

	/**
	 * @return array{kind: string, status: int, code: string, detail: string}
	 */
	public static function error( Response $response ): array {
		return array(
			'kind'   => $response->kind(),
			'status' => $response->status(),
			'code'   => $response->error_code(),
			'detail' => self::truncate( $response->error_detail() ),
		);
	}

	private static function truncate( string $detail ): string {
		return mb_substr( $detail, 0, self::DETAIL_LIMIT );
	}
}
