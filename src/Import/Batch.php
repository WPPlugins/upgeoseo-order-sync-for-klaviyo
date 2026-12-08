<?php

namespace UPGeoSEO\Klaviyo\Import;

use UPGeoSEO\Klaviyo\Events\Payload;
use UPGeoSEO\Klaviyo\Events\Triggers;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Batch {

	const MAX_EVENTS = 1000;

	/**
	 * @param WC_Order[] $orders Orders, oldest first.
	 * @return array{requests: array<int, array{entries: array<int, array{order_id: int, profile: array<string, mixed>, events: array<int, array<string, mixed>>, moments: array<string, string[]>, last: bool}>}>, skipped: array<int, string[]>}
	 *         The requests' entries, and per order the moments skipped for lack of an identifier.
	 */
	public static function plan( array $orders ): array {
		$max      = self::max_events();
		$requests = array();
		$current  = array();
		$count    = 0;
		$skipped  = array();

		foreach ( $orders as $order ) {
			$built = self::order_events( $order );
			if ( array() !== $built['skipped'] ) {
				$skipped[ $order->get_id() ] = $built['skipped'];
			}
			if ( array() === $built['events'] ) {
				continue;
			}
			$chunks = array_chunk( $built['events'], $max );
			foreach ( $chunks as $index => $chunk ) {
				if ( $count > 0 && $count + count( $chunk ) > $max ) {
					$requests[] = array( 'entries' => $current );
					$current    = array();
					$count      = 0;
				}
				$current[] = array(
					'order_id' => $order->get_id(),
					'profile'  => $built['profile'],
					'events'   => $chunk,
					'moments'  => $built['moments'],
					'last'     => count( $chunks ) - 1 === $index,
				);
				$count    += count( $chunk );
			}
		}
		if ( array() !== $current ) {
			$requests[] = array( 'entries' => $current );
		}
		return array(
			'requests' => $requests,
			'skipped'  => $skipped,
		);
	}

	/**
	 * @param array<int, array{order_id: int, profile: array<string, mixed>, events: array<int, array<string, mixed>>}> $entries Entries.
	 * @return array<string, mixed>
	 */
	public static function body( array $entries ): array {
		$data = array();
		foreach ( $entries as $entry ) {
			$data[] = array(
				'type'       => 'event-bulk-create',
				'attributes' => array(
					'profile' => array(
						'data' => array(
							'type'       => 'profile',
							'attributes' => $entry['profile'],
						),
					),
					'events'  => array( 'data' => $entry['events'] ),
				),
			);
		}
		return array(
			'data' => array(
				'type'       => 'event-bulk-create-job',
				'attributes' => array(
					'events-bulk-create' => array( 'data' => $data ),
				),
			),
		);
	}

	/**
	 * @return int<1, 1000>
	 */
	private static function max_events(): int {
		/**
		 * @param mixed $max Default 1000, Klaviyo's limit.
		 */
		$max = (int) apply_filters( 'upgeoseo_kl_import_max_events', self::MAX_EVENTS );
		return max( 1, min( self::MAX_EVENTS, $max ) );
	}

	/**
	 * @return array{events: array<int, array<string, mixed>>, profile: array<string, mixed>, moments: array<string, string[]>, skipped: string[]}
	 */
	private static function order_events( WC_Order $order ): array {
		$events  = array();
		$profile = array();
		$moments = array();
		$skipped = array();
		$seen    = array();
		foreach ( Triggers::applicable( $order ) as $moment => $time ) {
			if ( ! State::may_queue( $order, $moment ) ) {
				continue;
			}
			$bodies = Payload::build( $order, $moment, $time );
			if ( array() === $bodies ) {
				$skipped[] = $moment;
				continue;
			}
			foreach ( $bodies as $body ) {
				$attributes = $body['data']['attributes'];
				$metric     = (string) $attributes['metric']['data']['attributes']['name'];
				$unique_id  = (string) $attributes['unique_id'];
				if ( isset( $seen[ $metric . "\n" . $unique_id ] ) ) {
					continue;
				}
				$seen[ $metric . "\n" . $unique_id ] = true;

				$profile = array() === $profile ? $attributes['profile']['data']['attributes'] : $profile;
				unset( $attributes['profile'] );
				$attributes['backfill'] = true;
				$events[]               = array(
					'type'       => 'event',
					'attributes' => $attributes,
				);
				$moments[ $moment ][]   = $unique_id;
			}
		}
		return array(
			'events'  => $events,
			'profile' => $profile,
			'moments' => $moments,
			'skipped' => $skipped,
		);
	}
}
