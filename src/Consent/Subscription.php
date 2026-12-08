<?php

namespace UPGeoSEO\Klaviyo\Consent;

use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Queue\Queue;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Subscription {

	const CUSTOM_SOURCE = 'WooCommerce checkout';

	/**
	 * @param bool     $force Queue even when queued or retrying.
	 * @return int The action id, or 0 when nothing was queued.
	 */
	public static function queue( WC_Order $order, bool $force ): int {
		if ( ! $force && ! State::may_queue( $order, Consent::MOMENT ) ) {
			return 0;
		}
		if ( KeyStore::CONNECTED !== KeyStore::status() ) {
			State::set(
				$order,
				Consent::MOMENT,
				array(
					'state'  => State::NEEDS_ATTENTION,
					'reason' => 'not_connected',
				)
			);
			return 0;
		}
		$id = Queue::enqueue( $order->get_id(), Consent::MOMENT, time() );
		State::in_flight(
			$order,
			Consent::MOMENT,
			State::QUEUED,
			$id,
			array(
				'attempts'       => 0,
				'reason'         => '',
				'error'          => array(),
				'missing_scopes' => array(),
			)
		);
		return $id;
	}

	/**
	 * @param array{at: string, source: string, label: string, list_id: string} $record The consent record.
	 * @return array<string, mixed>|null Null when the order has no billing email.
	 */
	public static function body( WC_Order $order, array $record ): ?array {
		$email = sanitize_email( $order->get_billing_email() );
		if ( '' === $email || ! is_email( $email ) ) {
			return null;
		}
		return array(
			'data' => array(
				'type'          => 'profile-subscription-bulk-create-job',
				'attributes'    => array(
					'custom_source' => self::CUSTOM_SOURCE,
					'profiles'      => array(
						'data' => array(
							array(
								'type'       => 'profile',
								'attributes' => array(
									'email'         => $email,
									'subscriptions' => array(
										'email' => array(
											'marketing' => array( 'consent' => 'SUBSCRIBED' ),
										),
									),
								),
							),
						),
					),
				),
				'relationships' => array(
					'list' => array(
						'data' => array(
							'type' => 'list',
							'id'   => $record['list_id'],
						),
					),
				),
			),
		);
	}
}
