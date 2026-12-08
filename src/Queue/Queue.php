<?php

namespace UPGeoSEO\Klaviyo\Queue;

use ActionScheduler;
use ActionScheduler_Store;
use UPGeoSEO\Klaviyo\Lifecycle;

defined( 'ABSPATH' ) || exit;

final class Queue {

	const HOOK  = 'upgeoseo_kl_send_order_event';
	const GROUP = Lifecycle::GROUP;

	/**
	 * @var int[]
	 */
	private static $queued_in_request = array();

	/**
	 * @param int    $delay    Seconds to wait; 0 runs as soon as Action Scheduler can.
	 * @return int The action id, 0 when Action Scheduler is missing.
	 */
	public static function enqueue( int $order_id, string $moment, int $time, int $attempt = 1, int $delay = 0 ): int {
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_schedule_single_action' ) ) {
			return 0;
		}
		$args = array(
			array(
				'order_id' => $order_id,
				'event'    => $moment,
				'time'     => $time,
				'attempt'  => $attempt,
			),
		);
		$id   = $delay > 0
			? as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP )
			: as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		$id   = (int) $id;
		if ( $id > 0 && 0 === $delay ) {
			self::$queued_in_request[] = $id;
		}
		return $id;
	}

	/**
	 * @return int[]
	 */
	public static function take_queued_in_request(): array {
		$ids                     = self::$queued_in_request;
		self::$queued_in_request = array();
		return $ids;
	}

	public static function gone( int $action_id ): string {
		if ( $action_id <= 0 || ! class_exists( ActionScheduler::class ) ) {
			return '';
		}
		try {
			$status = ActionScheduler::store()->get_status( (string) $action_id );
		} catch ( \InvalidArgumentException $e ) {
			return 'action_lost';
		} catch ( \Throwable $e ) {
			return '';
		}
		switch ( $status ) {
			case ActionScheduler_Store::STATUS_PENDING:
			case ActionScheduler_Store::STATUS_RUNNING:
				return '';
			case ActionScheduler_Store::STATUS_FAILED:
				return 'action_failed';
			case ActionScheduler_Store::STATUS_CANCELED:
				return 'action_canceled';
			default:
				return 'action_lost';
		}
	}
}
