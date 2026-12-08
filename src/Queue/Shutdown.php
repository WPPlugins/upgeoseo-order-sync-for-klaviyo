<?php

namespace UPGeoSEO\Klaviyo\Queue;

use ActionScheduler;

defined( 'ABSPATH' ) || exit;

final class Shutdown {

	const PRIORITY = 100;

	public static function hook(): void {
		add_action( 'shutdown', array( self::class, 'send_queued' ), self::PRIORITY );
	}

	public static function send_queued(): void {
		$ids = Queue::take_queued_in_request();
		if ( array() === $ids || ! class_exists( ActionScheduler::class ) ) {
			return;
		}
		/**
		 * @param mixed $send Default true.
		 */
		if ( true !== apply_filters( 'upgeoseo_kl_send_at_shutdown', true ) ) {
			return;
		}
		$finisher = self::finisher();
		if ( null === $finisher ) {
			return;
		}

		$claim = null;
		try {
			call_user_func( $finisher );
			$claim   = self::claim( $ids );
			$runner  = ActionScheduler::runner();
			$budget  = Sender::time_budget();
			$started = microtime( true );
			$ran     = 0;
			foreach ( array_intersect( $ids, array_map( 'intval', $claim->get_actions() ) ) as $id ) {
				if ( $ran > 0 && microtime( true ) - $started >= $budget ) {
					break;
				}
				$runner->process_action( $id, 'upgeoseo-kl shutdown' );
				++$ran;
			}
		} catch ( \Throwable $e ) {
			return;
		} finally {
			self::release( $claim );
		}
	}

	/**
	 * @param int[] $ids Action ids queued in this request.
	 */
	private static function claim( array $ids ): \ActionScheduler_ActionClaim {
		$order = static function () use ( $ids ): string {
			return 'ORDER BY action_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ') DESC, priority ASC, attempts ASC, scheduled_date_gmt ASC, action_id ASC';
		};
		add_filter( 'action_scheduler_claim_actions_order_by', $order );
		try {
			return ActionScheduler::store()->stake_claim( count( $ids ), null, array( Queue::HOOK ) );
		} finally {
			remove_filter( 'action_scheduler_claim_actions_order_by', $order );
		}
	}

	/**
	 * @param \ActionScheduler_ActionClaim|null $claim The claim, or null when none was staked.
	 */
	private static function release( $claim ): void {
		if ( ! $claim instanceof \ActionScheduler_ActionClaim ) {
			return;
		}
		try {
			ActionScheduler::store()->release_claim( $claim );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * @return callable|null
	 */
	public static function finisher() {
		$default = null;
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			$default = 'fastcgi_finish_request';
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			$default = 'litespeed_finish_request';
		}
		/**
		 * @param mixed $finisher A callable, or null for none.
		 */
		$finisher = apply_filters( 'upgeoseo_kl_request_finisher', $default );
		return is_callable( $finisher ) ? $finisher : null;
	}
}
