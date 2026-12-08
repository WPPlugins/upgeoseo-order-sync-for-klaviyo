<?php

namespace UPGeoSEO\Klaviyo\Rest;

use UPGeoSEO\Klaviyo\Admin\Labels;
use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Events\Metrics;
use UPGeoSEO\Klaviyo\Import\Import;
use UPGeoSEO\Klaviyo\Lifecycle;
use UPGeoSEO\Klaviyo\Log\Health;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class HealthController {

	const LIST_LIMIT = 20;

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			ConnectionController::ROUTE_NAMESPACE,
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'health' ),
				'permission_callback' => array( ConnectionController::class, 'can_manage' ),
			)
		);
		register_rest_route(
			ConnectionController::ROUTE_NAMESPACE,
			'/import',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'import_state' ),
					'permission_callback' => array( ConnectionController::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'import_action' ),
					'permission_callback' => array( ConnectionController::class, 'can_manage' ),
					'args'                => array(
						'action' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'start', 'pause', 'resume' ),
						),
					),
				),
			)
		);
	}

	public static function health(): WP_REST_Response {
		$stored = Health::get();
		$totals = Health::totals();
		$calls  = $totals['ok'] + $totals['failed'];
		return new WP_REST_Response(
			array(
				'last_ok_at'      => $stored['last_ok_at'],
				'last_failure'    => array() === $stored['last_failure'] ? null : $stored['last_failure'],
				'calls_24h'       => array(
					'ok'         => $totals['ok'],
					'failed'     => $totals['failed'],
					'error_rate' => $calls > 0 ? round( $totals['failed'] / $calls, 4 ) : 0,
				),
				'queue'           => self::queue(),
				'needs_attention' => self::needs_attention(),
				'recent'          => self::recent(),
				'import'          => Import::state(),
			)
		);
	}

	public static function import_state(): WP_REST_Response {
		return new WP_REST_Response( Import::state() );
	}

	/**
	 * @param WP_REST_Request<array<string, mixed>> $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import_action( WP_REST_Request $request ) {
		switch ( (string) $request->get_param( 'action' ) ) {
			case 'start':
				$result = Import::start();
				break;
			case 'pause':
				$result = Import::pause();
				break;
			default:
				$result = Import::resume();
		}
		return is_wp_error( $result ) ? $result : new WP_REST_Response( Import::state() );
	}

	/**
	 * @return array{pending: int, failed: int}
	 */
	private static function queue(): array {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return array(
				'pending' => 0,
				'failed'  => 0,
			);
		}
		$count = static function ( string $status ): int {
			return count(
				as_get_scheduled_actions(
					array(
						'group'    => Lifecycle::GROUP,
						'status'   => $status,
						'per_page' => 1000,
					),
					'ids'
				)
			);
		};
		return array(
			'pending' => $count( \ActionScheduler_Store::STATUS_PENDING ),
			'failed'  => $count( \ActionScheduler_Store::STATUS_FAILED ),
		);
	}

	/**
	 * @return array<int, array{id: int, number: string, edit_url: string, moment: string, moment_label: string, reason: string, updated_at: string}>
	 */
	private static function needs_attention(): array {
		$orders = array();
		foreach ( self::moments() as $moment ) {
			foreach ( array( State::NEEDS_ATTENTION, State::QUEUED, State::RETRYING ) as $stored ) {
				foreach ( self::orders( State::META_PREFIX . $moment, '"' . $stored . '"', 'LIKE' ) as $order ) {
					$orders[ $order->get_id() ] = $order;
				}
			}
		}
		krsort( $orders );
		$rows = array();
		foreach ( $orders as $order ) {
			foreach ( self::moments() as $moment ) {
				$state = State::get( $order, $moment );
				if ( State::NEEDS_ATTENTION === $state['state'] ) {
					$rows[] = array(
						'id'           => $order->get_id(),
						'number'       => (string) $order->get_order_number(),
						'edit_url'     => $order->get_edit_order_url(),
						'moment'       => $moment,
						'moment_label' => Labels::moment( $moment ),
						'reason'       => $state['reason'],
						'updated_at'   => $state['updated_at'],
					);
				}
			}
		}
		return array_slice( $rows, 0, self::LIST_LIMIT );
	}

	/**
	 * @return array<int, array{id: int, number: string, edit_url: string, states: array<string, string>}>
	 */
	private static function recent(): array {
		$rows = array();
		foreach ( self::orders( State::META_PREFIX . Metrics::PLACED, null, 'EXISTS' ) as $order ) {
			$states = array();
			foreach ( self::moments() as $moment ) {
				$states[ $moment ] = State::get( $order, $moment )['state'];
			}
			$rows[] = array(
				'id'       => $order->get_id(),
				'number'   => (string) $order->get_order_number(),
				'edit_url' => $order->get_edit_order_url(),
				'states'   => $states,
			);
		}
		return $rows;
	}

	/**
	 * @return WC_Order[]
	 */
	private static function orders( string $key, ?string $value, string $compare ): array {
		$args = array(
			'limit'        => self::LIST_LIMIT,
			'orderby'      => 'ID',
			'order'        => 'DESC',
			'type'         => 'shop_order',
			'status'       => array_keys( wc_get_order_statuses() ),
			'meta_key'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the health card's bounded lists. #75
			'meta_compare' => $compare,
		);
		if ( null !== $value ) {
			$args['meta_value'] = $value; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- the health card's bounded lists. #75
		}
		$orders = wc_get_orders( $args );
		return is_array( $orders ) ? array_values( $orders ) : array();
	}

	/**
	 * @return string[]
	 */
	private static function moments(): array {
		return array_merge( array_keys( Metrics::ORDER_METRICS ), array( Consent::MOMENT ) );
	}
}
