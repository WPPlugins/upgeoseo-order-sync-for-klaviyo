<?php

namespace UPGeoSEO\Klaviyo\Admin;

use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Events\Metrics;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class OrdersColumn {

	const COLUMN = 'upgeoseo_kl';
	const ACTION = 'upgeoseo_kl_resend';

	const BULK_LIMIT = 100;

	public static function hook(): void {
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'render_hpos' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'render_legacy' ), 10, 2 );
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( self::class, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-' . $screen, array( self::class, 'handle_bulk' ), 10, 3 );
		}
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public static function columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		$label = __( 'Klaviyo', 'upgeoseo-order-sync-for-klaviyo' );
		if ( ! isset( $columns['wc_actions'] ) ) {
			$columns[ self::COLUMN ] = $label;
			return $columns;
		}
		$result = array();
		foreach ( $columns as $key => $name ) {
			if ( 'wc_actions' === $key ) {
				$result[ self::COLUMN ] = $label;
			}
			$result[ $key ] = $name;
		}
		return $result;
	}

	/**
	 * @param mixed $column Column key.
	 * @param mixed $order  The row's order.
	 */
	public static function render_hpos( $column, $order ): void {
		if ( self::COLUMN === $column && $order instanceof WC_Order ) {
			echo wp_kses_post( self::cell( $order ) );
		}
	}

	/**
	 * @param mixed $column  Column key.
	 * @param mixed $post_id The row's order ID.
	 */
	public static function render_legacy( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$order = wc_get_order( (int) $post_id );
		if ( $order instanceof WC_Order ) {
			echo wp_kses_post( self::cell( $order ) );
		}
	}

	public static function cell( WC_Order $order ): string {
		$html = esc_html( self::label( State::get( $order, Metrics::PLACED )['state'] ) );
		if ( State::ACCEPTED === State::get( $order, Consent::MOMENT )['state'] ) {
			$html .= '<br><small>' . esc_html__( 'subscribed', 'upgeoseo-order-sync-for-klaviyo' ) . '</small>';
		}
		return $html;
	}

	public static function label( string $state ): string {
		switch ( $state ) {
			case State::ACCEPTED:
				return __( 'Sent', 'upgeoseo-order-sync-for-klaviyo' );
			case State::QUEUED:
				return __( 'Queued', 'upgeoseo-order-sync-for-klaviyo' );
			case State::RETRYING:
				return __( 'Retrying', 'upgeoseo-order-sync-for-klaviyo' );
			case State::NEEDS_ATTENTION:
				return __( 'Needs attention', 'upgeoseo-order-sync-for-klaviyo' );
			case State::SKIPPED:
				return __( 'Skipped', 'upgeoseo-order-sync-for-klaviyo' );
			default:
				return '—';
		}
	}

	/**
	 * @param mixed $actions Bulk actions.
	 * @return mixed
	 */
	public static function bulk_actions( $actions ) {
		if ( is_array( $actions ) ) {
			$actions[ self::ACTION ] = __( 'Send to Klaviyo again', 'upgeoseo-order-sync-for-klaviyo' );
		}
		return $actions;
	}

	/**
	 * @param mixed $redirect Where to go afterwards.
	 * @param mixed $action   The bulk action.
	 * @param mixed $ids      Selected order IDs.
	 * @return mixed The redirect URL.
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::ACTION !== $action || ! is_string( $redirect ) ) {
			return $redirect;
		}
		$redirect = remove_query_arg( array( 'upgeoseo_kl_resent', 'upgeoseo_kl_resend_error' ), $redirect );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return add_query_arg( 'upgeoseo_kl_resend_error', 'capability', $redirect );
		}
		if ( ! OrderBox::can_send() ) {
			return add_query_arg( 'upgeoseo_kl_resend_error', 'not_connected', $redirect );
		}
		$count = 0;
		foreach ( array_slice( array_map( 'absint', is_array( $ids ) ? $ids : array() ), 0, self::BULK_LIMIT ) as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order && OrderBox::resend( $order ) > 0 ) {
				++$count;
			}
		}
		return add_query_arg( 'upgeoseo_kl_resent', $count, $redirect );
	}

	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ), true ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: the action that set these was checked. #75
		if ( isset( $_GET['upgeoseo_kl_resent'] ) ) {
			$count = absint( $_GET['upgeoseo_kl_resent'] );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of orders. */
						_n( '%d order is queued to be sent to Klaviyo again.', '%d orders are queued to be sent to Klaviyo again.', $count, 'upgeoseo-order-sync-for-klaviyo' ),
						$count
					)
				)
			);
		} elseif ( isset( $_GET['upgeoseo_kl_resend_error'] ) ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html__( 'Nothing was sent to Klaviyo: the plugin is not connected, or you may not manage the store.', 'upgeoseo-order-sync-for-klaviyo' )
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
}
