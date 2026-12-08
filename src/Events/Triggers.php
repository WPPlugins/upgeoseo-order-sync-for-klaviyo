<?php

namespace UPGeoSEO\Klaviyo\Events;

use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Queue\Queue;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Triggers {

	public static function hook(): void {
		add_action( 'woocommerce_order_status_changed', array( self::class, 'status_changed' ), 10, 4 );
	}

	/**
	 * @param int|string $order_id Order id.
	 * @param string     $from     Previous status, without wc-.
	 * @param string     $to       New status, without wc-.
	 * @param mixed      $order    The order, when WooCommerce passes it.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ): void {
		if ( KeyStore::NOT_CONNECTED === KeyStore::status() ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( self::moments( $order, (string) $to ) as $moment => $time ) {
			self::queue( $order, $moment, $time, false );
		}
	}

	/**
	 * @return string[]
	 */
	public static function placed_statuses(): array {
		/**
		 * @param mixed $statuses Default: processing and completed.
		 */
		$statuses = apply_filters( 'upgeoseo_kl_placed_statuses', array( 'processing', 'completed' ) );
		return is_array( $statuses ) ? array_values( array_filter( $statuses, 'is_string' ) ) : array( 'processing', 'completed' );
	}

	/**
	 * @return array<string, int>
	 */
	public static function moments( WC_Order $order, string $to ): array {
		$moments = array();
		$paid    = null !== $order->get_date_paid();
		if ( in_array( $to, self::placed_statuses(), true ) || ( $paid && in_array( $to, array( 'cancelled', 'refunded' ), true ) ) ) {
			$moments[ Metrics::PLACED ] = self::placed_time( $order );
		}
		if ( 'completed' === $to ) {
			$completed                     = $order->get_date_completed();
			$moments[ Metrics::FULFILLED ] = null !== $completed ? $completed->getTimestamp() : time();
		}
		if ( 'cancelled' === $to && $paid ) {
			$moments[ Metrics::CANCELED ] = time();
		}
		if ( 'refunded' === $to ) {
			$moments[ Metrics::REFUNDED ] = time();
		}
		return $moments;
	}

	/**
	 * @return array<string, int>
	 */
	public static function applicable( WC_Order $order ): array {
		$moments = self::moments( $order, $order->get_status() );
		if ( ! isset( $moments[ Metrics::PLACED ] ) && null !== $order->get_date_paid() ) {
			$moments = array( Metrics::PLACED => self::placed_time( $order ) ) + $moments;
		}
		return $moments;
	}

	/**
	 * @param bool     $force  Queue even when queued or accepted.
	 * @return int The action id, or 0 when nothing was queued.
	 */
	public static function queue( WC_Order $order, string $moment, int $time, bool $force ): int {
		if ( ! $force && ! State::may_queue( $order, $moment ) ) {
			return 0;
		}
		if ( KeyStore::CONNECTED !== KeyStore::status() ) {
			State::set(
				$order,
				$moment,
				array(
					'state'  => State::NEEDS_ATTENTION,
					'reason' => 'not_connected',
				)
			);
			return 0;
		}
		if ( null === Profile::from_order( $order ) ) {
			State::set(
				$order,
				$moment,
				array(
					'state'  => State::SKIPPED,
					'reason' => 'no_identifier',
				)
			);
			return 0;
		}

		$id = Queue::enqueue( $order->get_id(), $moment, $time );
		State::in_flight(
			$order,
			$moment,
			State::QUEUED,
			$id,
			array(
				'attempts'       => 0,
				'reason'         => '',
				'error'          => array(),
				'missing_scopes' => array(),
				'accepted_ids'   => $force ? array() : State::get( $order, $moment )['accepted_ids'],
			)
		);
		return $id;
	}

	private static function placed_time( WC_Order $order ): int {
		$paid    = $order->get_date_paid();
		$created = $order->get_date_created();
		if ( null !== $paid ) {
			return $paid->getTimestamp();
		}
		return null !== $created ? $created->getTimestamp() : time();
	}
}
