<?php

namespace UPGeoSEO\Klaviyo\Queue;

use UPGeoSEO\Klaviyo\Api\Client;
use UPGeoSEO\Klaviyo\Api\Response;
use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Consent\Subscription;
use UPGeoSEO\Klaviyo\Events\Metrics;
use UPGeoSEO\Klaviyo\Events\Payload;
use UPGeoSEO\Klaviyo\Log\Context;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Sender {

	const MAX_ATTEMPTS = 5;

	const BACKOFF = array(
		2 => 60,
		3 => 300,
		4 => 1800,
		5 => 1800,
	);

	const TIME_BUDGET = 20;

	const RETRYABLE = array( Response::RATE_LIMITED, Response::SERVER_ERROR, Response::NETWORK_ERROR );

	public static function hook(): void {
		add_action( Queue::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * @param mixed $args `{order_id, event, time, attempt}`.
	 */
	public static function run( $args ): void {
		if ( ! is_array( $args ) || ! isset( $args['order_id'], $args['event'], $args['time'], $args['attempt'] ) ) {
			return;
		}
		$moment = (string) $args['event'];
		$order  = wc_get_order( (int) $args['order_id'] );
		if ( ! $order instanceof WC_Order || ( ! Metrics::is_moment( $moment ) && Consent::MOMENT !== $moment ) ) {
			return;
		}
		$time    = (int) $args['time'];
		$attempt = max( 1, (int) $args['attempt'] );
		Context::with(
			$order->get_id(),
			$moment,
			static function () use ( $order, $moment, $time, $attempt ) {
				return self::send( $order, $moment, $time, $attempt );
			}
		);
	}

	/**
	 * @return array<string, mixed> The moment's state afterwards.
	 */
	public static function send( WC_Order $order, string $moment, int $time, int $attempt ): array {
		$key = KeyStore::CONNECTED === KeyStore::status() ? KeyStore::key() : null;
		if ( null === $key ) {
			return self::needs_attention( $order, $moment, $attempt, 'not_connected' );
		}
		if ( Consent::MOMENT === $moment ) {
			return self::subscribe( $order, $key, $time, $attempt );
		}
		$bodies = Payload::build( $order, $moment, $time );
		if ( array() === $bodies ) {
			return State::set(
				$order,
				$moment,
				array(
					'state'  => State::SKIPPED,
					'reason' => 'no_identifier',
				)
			);
		}

		return self::send_events( $order, $moment, $time, $attempt, $key, $bodies );
	}

	/**
	 * @param array<int, array<string, mixed>> $bodies
	 * @return array<string, mixed>
	 */
	private static function send_events( WC_Order $order, string $moment, int $time, int $attempt, string $key, array $bodies ): array {
		$client     = new Client( $key );
		$accepted   = State::get( $order, $moment )['accepted_ids'];
		$started    = microtime( true );
		$budget     = self::time_budget();
		$sent       = 0;
		$drop_phone = false;
		$rejected   = null;

		foreach ( $bodies as $body ) {
			$unique_id = Payload::unique_id( $body );
			if ( in_array( $unique_id, $accepted, true ) ) {
				continue;
			}
			if ( $sent > 0 && microtime( true ) - $started >= $budget ) {
				return State::in_flight(
					$order,
					$moment,
					State::QUEUED,
					Queue::enqueue( $order->get_id(), $moment, $time, $attempt ),
					array( 'accepted_ids' => $accepted )
				);
			}

			$response = self::post_event( $client, $body, $drop_phone );
			++$sent;

			if ( $response->is_ok() ) {
				$accepted[] = $unique_id;
				continue;
			}
			if ( in_array( $response->kind(), self::RETRYABLE, true ) ) {
				return self::retry( $order, $moment, $time, $attempt, $response, $accepted );
			}
			if ( Response::INVALID_KEY === $response->kind() ) {
				KeyStore::mark_rejected( $key );
				return self::needs_attention( $order, $moment, $attempt, 'key_rejected', $response, $accepted );
			}
			if ( Response::MISSING_SCOPE === $response->kind() ) {
				return self::needs_attention( $order, $moment, $attempt, 'missing_scope', $response, $accepted );
			}
			$rejected = null === $rejected ? $response : $rejected;
		}

		if ( null !== $rejected ) {
			return self::needs_attention( $order, $moment, $attempt, 'invalid_request', $rejected, $accepted );
		}
		return State::set(
			$order,
			$moment,
			array(
				'state'          => State::ACCEPTED,
				'attempts'       => $attempt,
				'reason'         => '',
				'error'          => array(),
				'missing_scopes' => array(),
				'accepted_ids'   => $accepted,
			)
		);
	}

	/**
	 * @param array<string, mixed> $body Create Event body.
	 */
	private static function post_event( Client $client, array $body, bool &$drop_phone ): Response {
		if ( $drop_phone ) {
			$body = self::without_phone( $body );
		}
		$response = $client->create_event( $body );
		if ( self::is_phone_error( $response ) && self::has_phone( $body ) ) {
			$drop_phone = true;
			$response   = $client->create_event( self::without_phone( $body ) );
		}
		return $response;
	}

	/**
	 * @param int      $time    Unix time the moment was queued.
	 * @return array<string, mixed>
	 */
	private static function subscribe( WC_Order $order, string $key, int $time, int $attempt ): array {
		$record = Consent::get( $order );
		$body   = null !== $record ? Subscription::body( $order, $record ) : null;
		if ( null === $body ) {
			return State::set(
				$order,
				Consent::MOMENT,
				array(
					'state'  => State::SKIPPED,
					'reason' => null === $record ? 'no_consent' : 'no_identifier',
				)
			);
		}

		$response = ( new Client( $key ) )->bulk_subscribe( $body );
		if ( $response->is_ok() ) {
			return State::set(
				$order,
				Consent::MOMENT,
				array(
					'state'          => State::ACCEPTED,
					'attempts'       => $attempt,
					'reason'         => '',
					'error'          => array(),
					'missing_scopes' => array(),
				)
			);
		}
		if ( in_array( $response->kind(), self::RETRYABLE, true ) ) {
			return self::retry( $order, Consent::MOMENT, $time, $attempt, $response, array() );
		}
		if ( Response::INVALID_KEY === $response->kind() ) {
			KeyStore::mark_rejected( $key );
			return self::needs_attention( $order, Consent::MOMENT, $attempt, 'key_rejected', $response );
		}
		if ( Response::MISSING_SCOPE === $response->kind() ) {
			return self::needs_attention( $order, Consent::MOMENT, $attempt, 'missing_scope', $response );
		}
		return self::needs_attention( $order, Consent::MOMENT, $attempt, 'invalid_request', $response );
	}

	/**
	 * @param string[] $accepted unique_ids Klaviyo accepted so far.
	 * @return array<string, mixed>
	 */
	private static function retry( WC_Order $order, string $moment, int $time, int $attempt, Response $response, array $accepted ): array {
		if ( $attempt >= self::MAX_ATTEMPTS ) {
			return self::needs_attention( $order, $moment, $attempt, 'retries_exhausted', $response, $accepted );
		}
		$next  = $attempt + 1;
		$delay = max( self::BACKOFF[ $next ], (int) $response->retry_after() );
		return State::in_flight(
			$order,
			$moment,
			State::RETRYING,
			Queue::enqueue( $order->get_id(), $moment, $time, $next, $delay ),
			array(
				'attempts'     => $attempt,
				'reason'       => '',
				'error'        => State::error( $response ),
				'accepted_ids' => $accepted,
			)
		);
	}

	/**
	 * @param string[]|null $accepted unique_ids accepted so far; null keeps the stored ones.
	 * @return array<string, mixed>
	 */
	private static function needs_attention( WC_Order $order, string $moment, int $attempt, string $reason, ?Response $response = null, ?array $accepted = null ): array {
		$changes = array(
			'state'          => State::NEEDS_ATTENTION,
			'attempts'       => $attempt,
			'reason'         => $reason,
			'error'          => null !== $response ? State::error( $response ) : array(),
			'missing_scopes' => null !== $response ? $response->missing_scopes() : array(),
		);
		if ( null !== $accepted ) {
			$changes['accepted_ids'] = $accepted;
		}
		return State::set( $order, $moment, $changes );
	}

	public static function time_budget(): float {
		/**
		 * @param mixed $seconds Default 20.
		 */
		$seconds = apply_filters( 'upgeoseo_kl_send_time_budget', self::TIME_BUDGET );
		return is_numeric( $seconds ) ? max( 0.0, (float) $seconds ) : (float) self::TIME_BUDGET;
	}

	private static function is_phone_error( Response $response ): bool {
		return Response::INVALID_REQUEST === $response->kind() && '/phone_number' === substr( $response->error_pointer(), -13 );
	}

	/**
	 * @param array<string, mixed> $body Create Event body.
	 */
	private static function has_phone( array $body ): bool {
		$profile = $body['data']['attributes']['profile']['data']['attributes'];
		return isset( $profile['phone_number'], $profile['email'] );
	}

	/**
	 * @param array<string, mixed> $body Create Event body.
	 * @return array<string, mixed>
	 */
	private static function without_phone( array $body ): array {
		unset( $body['data']['attributes']['profile']['data']['attributes']['phone_number'] );
		return $body;
	}
}
