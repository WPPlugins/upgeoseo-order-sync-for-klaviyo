<?php

namespace UPGeoSEO\Klaviyo\Cli;

use ActionScheduler;
use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Consent\Subscription;
use UPGeoSEO\Klaviyo\Events\Metrics;
use UPGeoSEO\Klaviyo\Events\Triggers;
use UPGeoSEO\Klaviyo\Queue\Queue;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Command {

	/**
	 * @var Output
	 */
	private $out;

	public function __construct( Output $out ) {
		$this->out = $out;
	}

	/**
	 * @param array<int, string>   $args       Positional arguments (none).
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function status( $args, $assoc_args ): void {
		$order = $this->order( $assoc_args );
		if ( null === $order ) {
			return;
		}
		$rows = array();
		foreach ( array_merge( array_keys( Metrics::ORDER_METRICS ), array( Consent::MOMENT ) ) as $moment ) {
			$state  = State::get( $order, $moment );
			$rows[] = array(
				'event'    => $moment,
				'state'    => '' === $state['state'] ? 'none' : $state['state'],
				'attempts' => $state['attempts'],
				'updated'  => $state['updated_at'],
				'reason'   => $state['reason'],
				'error'    => isset( $state['error']['detail'] ) ? (string) $state['error']['detail'] : '',
			);
		}
		$this->out->table( $rows, array( 'event', 'state', 'attempts', 'updated', 'reason', 'error' ) );

		$consent = Consent::get( $order );
		if ( null !== $consent ) {
			$this->out->line( sprintf( 'Email marketing consent: %1$s from %2$s, list %3$s.', $consent['at'], $consent['source'], $consent['list_id'] ) );
		}
	}

	/**
	 * @param array<int, string>   $args       Positional arguments (none).
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function resend( $args, $assoc_args ): void {
		$order = $this->order( $assoc_args );
		if ( null === $order ) {
			return;
		}
		if ( KeyStore::CONNECTED !== KeyStore::status() ) {
			$this->out->error( 'The plugin is not connected to Klaviyo. Connect a key under WooCommerce → Order Sync for Klaviyo first.' );
			return;
		}

		if ( isset( $assoc_args['event'] ) && Consent::MOMENT === (string) $assoc_args['event'] ) {
			$this->resend_consent( $order, ! empty( $assoc_args['now'] ) );
			return;
		}

		$moments = Triggers::applicable( $order );
		if ( isset( $assoc_args['event'] ) ) {
			$event = (string) $assoc_args['event'];
			if ( ! Metrics::is_moment( $event ) ) {
				$this->out->error( sprintf( 'Unknown event "%s". Use placed, fulfilled, canceled, refunded or subscribe.', $event ) );
				return;
			}
			if ( ! isset( $moments[ $event ] ) ) {
				$this->out->error( sprintf( 'The %1$s event does not apply to order %2$d (status %3$s).', $event, $order->get_id(), $order->get_status() ) );
				return;
			}
			$moments = array( $event => $moments[ $event ] );
		}
		if ( array() === $moments ) {
			$this->out->error( sprintf( 'No event applies to order %1$d (status %2$s).', $order->get_id(), $order->get_status() ) );
			return;
		}

		$now = ! empty( $assoc_args['now'] );
		foreach ( $moments as $moment => $time ) {
			$action_id = Triggers::queue( $order, $moment, $time, true );
			if ( $now && $action_id > 0 ) {
				ActionScheduler::runner()->process_action( $action_id, 'upgeoseo-kl wp-cli' );
				$order = wc_get_order( $order->get_id() );
				if ( ! $order instanceof WC_Order ) {
					return;
				}
			}
			$state = State::get( $order, $moment );
			$line  = $moment . ': ' . $state['state'];
			if ( '' !== $state['reason'] ) {
				$line .= ' (' . $state['reason'] . ')';
			}
			if ( ! $now && $action_id > 0 ) {
				$line .= ' (action ' . $action_id . ')';
			}
			$this->out->line( $line );
		}
		Queue::take_queued_in_request();
	}

	/**
	 * @param bool     $now   Send at once instead of queueing.
	 */
	private function resend_consent( WC_Order $order, bool $now ): void {
		if ( null === Consent::get( $order ) ) {
			$this->out->error( sprintf( 'Order %d has no email marketing consent.', $order->get_id() ) );
			return;
		}
		if ( State::ACCEPTED === State::get( $order, Consent::MOMENT )['state'] ) {
			$this->out->error( sprintf( 'Klaviyo already accepted the consent of order %d. It is not sent again, because a subscription would lift a later unsubscribe.', $order->get_id() ) );
			return;
		}
		$action_id = Subscription::queue( $order, true );
		if ( $now && $action_id > 0 ) {
			ActionScheduler::runner()->process_action( $action_id, 'upgeoseo-kl wp-cli' );
			$fresh = wc_get_order( $order->get_id() );
			$order = $fresh instanceof WC_Order ? $fresh : $order;
		}
		$state = State::get( $order, Consent::MOMENT );
		$line  = Consent::MOMENT . ': ' . $state['state'];
		if ( '' !== $state['reason'] ) {
			$line .= ' (' . $state['reason'] . ')';
		}
		if ( ! $now && $action_id > 0 ) {
			$line .= ' (action ' . $action_id . ')';
		}
		$this->out->line( $line );
		Queue::take_queued_in_request();
	}

	/**
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	private function order( array $assoc_args ): ?WC_Order {
		$id    = isset( $assoc_args['order'] ) ? absint( $assoc_args['order'] ) : 0;
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order ) {
			$this->out->error( sprintf( 'Order %d does not exist.', $id ) );
			return null;
		}
		return $order;
	}
}
