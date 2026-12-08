<?php

namespace UPGeoSEO\Klaviyo\Import;

use UPGeoSEO\Klaviyo\Api\Client;
use UPGeoSEO\Klaviyo\Api\Response;
use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Events\Triggers;
use UPGeoSEO\Klaviyo\Lifecycle;
use UPGeoSEO\Klaviyo\Log\Context;
use UPGeoSEO\Klaviyo\Queue\Queue;
use UPGeoSEO\Klaviyo\Queue\Sender;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Import {

	const OPTION = 'upgeoseo_kl_import';
	const HOOK   = 'upgeoseo_kl_import_batch';

	const IDLE    = 'idle';
	const RUNNING = 'running';
	const PAUSED  = 'paused';
	const DONE    = 'done';

	const BATCH_SIZE = 100;

	const MAX_DROPS = 10;

	const MIN_RATE_WAIT = 10;

	public static function hook(): void {
		add_action( self::HOOK, array( self::class, 'run_batch' ) );
	}

	/**
	 * @return string[] With the wc- prefix.
	 */
	public static function statuses(): array {
		$statuses = array_unique( array_merge( array( 'processing', 'completed', 'cancelled', 'refunded' ), Triggers::placed_statuses() ) );
		return array_values(
			array_map(
				static function ( string $status ): string {
					return 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;
				},
				$statuses
			)
		);
	}

	/**
	 * @return array{status: string, offset: int, last_id: int, total: int, events_sent: int, orders_done: int, attempt: int, started_at: string, finished_at: string, last_error: array<string, mixed>, action_id: int}
	 */
	public static function state(): array {
		$state = self::stored();
		if ( self::RUNNING === $state['status'] ) {
			$gone = Queue::gone( $state['action_id'] );
			if ( '' !== $gone ) {
				$state['status']     = self::PAUSED;
				$state['last_error'] = array(
					'kind'   => $gone,
					'status' => 0,
					'code'   => '',
					'detail' => '',
				);
			}
		}
		return $state;
	}

	/**
	 * @return array{status: string, offset: int, last_id: int, total: int, events_sent: int, orders_done: int, attempt: int, started_at: string, finished_at: string, last_error: array<string, mixed>, action_id: int}
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'status'      => isset( $stored['status'] ) ? (string) $stored['status'] : self::IDLE,
			'offset'      => isset( $stored['offset'] ) ? (int) $stored['offset'] : 0,
			'last_id'     => isset( $stored['last_id'] ) ? (int) $stored['last_id'] : 0,
			'total'       => isset( $stored['total'] ) ? (int) $stored['total'] : 0,
			'events_sent' => isset( $stored['events_sent'] ) ? (int) $stored['events_sent'] : 0,
			'orders_done' => isset( $stored['orders_done'] ) ? (int) $stored['orders_done'] : 0,
			'attempt'     => isset( $stored['attempt'] ) ? max( 1, (int) $stored['attempt'] ) : 1,
			'started_at'  => isset( $stored['started_at'] ) ? (string) $stored['started_at'] : '',
			'finished_at' => isset( $stored['finished_at'] ) ? (string) $stored['finished_at'] : '',
			'last_error'  => isset( $stored['last_error'] ) && is_array( $stored['last_error'] ) ? $stored['last_error'] : array(),
			'action_id'   => isset( $stored['action_id'] ) ? (int) $stored['action_id'] : 0,
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error The progress.
	 */
	public static function start() {
		if ( KeyStore::CONNECTED !== KeyStore::status() ) {
			return self::not_connected();
		}
		if ( self::RUNNING === self::state()['status'] ) {
			return new WP_Error( 'upgeoseo_kl_import_running', __( 'An import is already running.', 'upgeoseo-order-sync-for-klaviyo' ), array( 'status' => 409 ) );
		}
		$count = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'status'   => self::statuses(),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);
		$state = array(
			'status'      => self::RUNNING,
			'offset'      => 0,
			'last_id'     => 0,
			'total'       => is_object( $count ) && isset( $count->total ) ? (int) $count->total : 0,
			'events_sent' => 0,
			'orders_done' => 0,
			'attempt'     => 1,
			'started_at'  => gmdate( 'Y-m-d\TH:i:s+00:00' ),
			'finished_at' => '',
			'last_error'  => array(),
			'action_id'   => 0,
		);
		self::save( $state );
		self::schedule();
		return self::stored();
	}

	/**
	 * @return array<string, mixed>|WP_Error The progress.
	 */
	public static function pause() {
		$state = self::state();
		if ( self::RUNNING !== $state['status'] ) {
			return new WP_Error( 'upgeoseo_kl_import_not_running', __( 'No import is running.', 'upgeoseo-order-sync-for-klaviyo' ), array( 'status' => 409 ) );
		}
		return self::stop( $state, array() );
	}

	/**
	 * @return array<string, mixed>|WP_Error The progress.
	 */
	public static function resume() {
		if ( KeyStore::CONNECTED !== KeyStore::status() ) {
			return self::not_connected();
		}
		$state = self::state();
		if ( self::PAUSED !== $state['status'] ) {
			return new WP_Error( 'upgeoseo_kl_import_not_paused', __( 'No import is paused.', 'upgeoseo-order-sync-for-klaviyo' ), array( 'status' => 409 ) );
		}
		$state['status']     = self::RUNNING;
		$state['attempt']    = 1;
		$state['last_error'] = array();
		self::save( $state );
		self::schedule();
		return self::stored();
	}

	public static function run_batch(): void {
		$state = self::stored();
		if ( self::RUNNING !== $state['status'] ) {
			return;
		}
		$key = KeyStore::CONNECTED === KeyStore::status() ? KeyStore::key() : null;
		if ( null === $key ) {
			self::stop(
				$state,
				array(
					'kind'   => 'not_connected',
					'status' => 0,
					'code'   => '',
					'detail' => '',
				)
			);
			return;
		}

		$ids    = OrderIds::after( $state['last_id'], self::batch_size(), self::statuses() );
		$orders = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( (int) $id );
			if ( $order instanceof WC_Order ) {
				$orders[] = $order;
			}
		}

		$outcome = Context::with(
			0,
			Context::IMPORT,
			static function () use ( $orders, $key ) {
				return self::send( $orders, new Client( $key ) );
			}
		);

		$state = self::stored();
		if ( $outcome['failure'] instanceof Response ) {
			self::failed( $state, $outcome['failure'], $outcome['events'], $key );
			return;
		}
		$state['events_sent'] += $outcome['events'];
		$state['offset']      += count( $ids );
		$state['last_id']      = array() === $ids ? $state['last_id'] : max( $state['last_id'], max( $ids ) );
		$state['orders_done'] += count( $ids );
		$state['attempt']      = 1;
		$state['last_error']   = array();
		if ( count( $ids ) < self::batch_size() ) {
			$state['status']      = self::DONE;
			$state['finished_at'] = gmdate( 'Y-m-d\TH:i:s+00:00' );
			self::save( $state );
			return;
		}
		self::save( $state );
		self::schedule( $outcome['wait'] );
	}

	/**
	 * @param WC_Order[] $orders Orders.
	 * @return array{events: int, wait: int, failure: Response|null}
	 */
	private static function send( array $orders, Client $client ): array {
		$plan = Batch::plan( $orders );
		foreach ( $plan['skipped'] as $order_id => $moments ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			foreach ( $moments as $moment ) {
				State::set(
					$order,
					$moment,
					array(
						'state'  => State::SKIPPED,
						'reason' => 'no_identifier',
					)
				);
			}
		}

		$events = 0;
		$wait   = 0;
		foreach ( $plan['requests'] as $request ) {
			$entries = $request['entries'];
			for ( $drops = 0; array() !== $entries; ) {
				$response = $client->bulk_create_events( Batch::body( $entries ) );
				if ( $response->is_ok() ) {
					foreach ( $entries as $entry ) {
						$events += count( $entry['events'] );
						if ( $entry['last'] ) {
							self::accepted( $entry );
						}
					}
					$wait = max( $wait, self::rate_wait( $response ) );
					break;
				}
				$index = self::named_entry( $response );
				if ( null === $index || ! isset( $entries[ $index ] ) || $drops >= self::MAX_DROPS ) {
					return array(
						'events'  => $events,
						'wait'    => 0,
						'failure' => $response,
					);
				}
				self::rejected( $entries[ $index ], $response );
				array_splice( $entries, $index, 1 );
				++$drops;
			}
		}
		return array(
			'events'  => $events,
			'wait'    => $wait,
			'failure' => null,
		);
	}

	/**
	 * @param array<string, mixed> $state    Progress.
	 * @param string               $key      The key the batch was sent with.
	 */
	private static function failed( array $state, Response $response, int $events, string $key ): void {
		$state['events_sent'] += $events;
		$error                 = State::error( $response ) + array( 'missing_scopes' => $response->missing_scopes() );
		switch ( $response->kind() ) {
			case Response::RATE_LIMITED:
				self::save( $state );
				self::schedule( max( self::MIN_RATE_WAIT, (int) $response->retry_after() ) );
				return;
			case Response::SERVER_ERROR:
			case Response::NETWORK_ERROR:
				if ( $state['attempt'] >= Sender::MAX_ATTEMPTS ) {
					self::stop( $state, $error );
					return;
				}
				++$state['attempt'];
				$state['last_error'] = $error;
				self::save( $state );
				self::schedule( Sender::BACKOFF[ $state['attempt'] ] );
				return;
			case Response::INVALID_KEY:
				KeyStore::mark_rejected( $key );
				self::stop( $state, $error );
				return;
			default:
				self::stop( $state, $error );
		}
	}

	/**
	 * @param array<string, mixed> $state Progress.
	 * @param array<string, mixed> $error The error, or an empty array.
	 * @return array<string, mixed> The progress.
	 */
	private static function stop( array $state, array $error ): array {
		$state['status']     = self::PAUSED;
		$state['last_error'] = $error;
		self::save( $state );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), Lifecycle::GROUP );
		}
		return $state;
	}

	/**
	 * @param array{order_id: int, moments: array<string, string[]>} $entry Entry.
	 */
	private static function accepted( array $entry ): void {
		$order = wc_get_order( $entry['order_id'] );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $entry['moments'] as $moment => $unique_ids ) {
			State::set(
				$order,
				$moment,
				array(
					'state'          => State::ACCEPTED,
					'attempts'       => 1,
					'reason'         => '',
					'error'          => array(),
					'missing_scopes' => array(),
					'accepted_ids'   => $unique_ids,
				)
			);
		}
	}

	/**
	 * @param array{order_id: int, moments: array<string, string[]>} $entry    Entry.
	 */
	private static function rejected( array $entry, Response $response ): void {
		$order = wc_get_order( $entry['order_id'] );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( array_keys( $entry['moments'] ) as $moment ) {
			State::set(
				$order,
				$moment,
				array(
					'state'  => State::NEEDS_ATTENTION,
					'reason' => 'invalid_request',
					'error'  => State::error( $response ),
				)
			);
		}
	}

	private static function named_entry( Response $response ): ?int {
		if ( Response::INVALID_REQUEST !== $response->kind() ) {
			return null;
		}
		if ( 1 !== preg_match( '#^/data/attributes/events-bulk-create/data/(\d+)(/|$)#', $response->error_pointer(), $match ) ) {
			return null;
		}
		return (int) $match[1];
	}

	private static function rate_wait( Response $response ): int {
		$rate = $response->rate_limit();
		if ( null === $rate || null === $rate['remaining'] || $rate['remaining'] > 0 ) {
			return 0;
		}
		return max( 1, (int) $rate['reset'] );
	}

	/**
	 * @param int $delay Seconds to wait; 0 runs as soon as Action Scheduler can.
	 */
	private static function schedule( int $delay = 0 ): void {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return;
		}
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'group'    => Lifecycle::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( array() !== $pending ) {
			$id = (int) reset( $pending );
		} elseif ( $delay > 0 ) {
			$id = (int) as_schedule_single_action( time() + $delay, self::HOOK, array(), Lifecycle::GROUP );
		} else {
			$id = (int) as_enqueue_async_action( self::HOOK, array(), Lifecycle::GROUP );
		}
		$state              = self::stored();
		$state['action_id'] = $id;
		self::save( $state );
	}

	private static function batch_size(): int {
		/**
		 * @param mixed $size Default 100.
		 */
		return max( 1, (int) apply_filters( 'upgeoseo_kl_import_batch_size', self::BATCH_SIZE ) );
	}

	/**
	 * @param array<string, mixed> $state Progress.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	private static function not_connected(): WP_Error {
		return new WP_Error( 'upgeoseo_kl_not_connected', __( 'Connect a working Klaviyo key first.', 'upgeoseo-order-sync-for-klaviyo' ), array( 'status' => 409 ) );
	}
}
