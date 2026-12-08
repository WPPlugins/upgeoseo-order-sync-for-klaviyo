<?php

namespace UPGeoSEO\Klaviyo\Admin;

use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Events\Metrics;
use UPGeoSEO\Klaviyo\Events\Triggers;
use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class OrderBox {

	const ACTION = 'upgeoseo_kl_resend';

	public static function hook(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	public static function add(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'upgeoseo-kl-order', __( 'Klaviyo', 'upgeoseo-order-sync-for-klaviyo' ), array( self::class, 'render' ), $screen, 'side', 'default' );
	}

	/**
	 * @param mixed $subject The order, or its post when HPOS is off.
	 */
	public static function render( $subject ): void {
		$order = $subject instanceof WC_Order ? $subject : ( $subject instanceof WP_Post ? wc_get_order( $subject->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( array_merge( array_keys( Metrics::ORDER_METRICS ), array( Consent::MOMENT ) ) as $moment ) {
			$state = State::get( $order, $moment );
			if ( '' === $state['state'] ) {
				continue;
			}
			$details = array_filter(
				array(
					Labels::datetime( $state['updated_at'] ),
					$state['attempts'] > 1
						/* translators: %d: number of attempts, 2 or more. */
						? sprintf( _n( '%d attempt', '%d attempts', $state['attempts'], 'upgeoseo-order-sync-for-klaviyo' ), $state['attempts'] )
						: '',
					$state['reason'],
				)
			);
			printf(
				'<tr><td>%1$s</td><td>%2$s%3$s</td></tr>',
				esc_html( Labels::moment( $moment ) ),
				esc_html( OrdersColumn::label( $state['state'] ) ),
				array() === $details ? '' : '<br><small>' . esc_html( implode( ' · ', $details ) ) . '</small>'
			);
		}
		echo '</tbody></table>';

		$consent = Consent::get( $order );
		if ( null !== $consent ) {
			printf(
				'<p><small>%s</small></p>',
				esc_html(
					sprintf(
						/* translators: 1: date and time, 2: "classic checkout" or "block checkout", 3: Klaviyo list ID. */
						__( 'Email marketing consent: %1$s, %2$s, list %3$s.', 'upgeoseo-order-sync-for-klaviyo' ),
						Labels::datetime( $consent['at'] ),
						Labels::source( $consent['source'] ),
						$consent['list_id']
					)
				)
			);
		}
		if ( self::can_send() ) {
			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url( self::url( $order ) ),
				esc_html__( 'Send again', 'upgeoseo-order-sync-for-klaviyo' )
			);
		}
	}

	public static function url( WC_Order $order ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&order_id=' . $order->get_id() ), self::ACTION . '_' . $order->get_id() );
	}

	public static function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- process() verifies the nonce. #75
		$result = self::process( wp_unslash( $_GET ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( $result );
		exit;
	}

	/**
	 * @param array<string, mixed> $request The request's parameters.
	 * @return string|WP_Error Where to go next.
	 */
	public static function process( array $request ) {
		$order_id = isset( $request['order_id'] ) ? absint( $request['order_id'] ) : 0;
		$nonce    = isset( $request['_wpnonce'] ) ? sanitize_text_field( (string) $request['_wpnonce'] ) : '';
		if ( 0 === $order_id || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $order_id ) ) {
			return new WP_Error( 'upgeoseo_kl_bad_nonce', __( 'The link has expired. Go back to the order and try again.', 'upgeoseo-order-sync-for-klaviyo' ) );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error( 'upgeoseo_kl_forbidden', __( 'You may not manage this store.', 'upgeoseo-order-sync-for-klaviyo' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'upgeoseo_kl_no_order', __( 'The order does not exist.', 'upgeoseo-order-sync-for-klaviyo' ) );
		}
		$back = $order->get_edit_order_url();
		if ( ! self::can_send() ) {
			return add_query_arg( 'upgeoseo_kl_resend_error', 'not_connected', $back );
		}
		self::resend( $order );
		return add_query_arg( 'upgeoseo_kl_resent', 1, $back );
	}

	public static function can_send(): bool {
		return KeyStore::CONNECTED === KeyStore::status();
	}

	public static function resend( WC_Order $order ): int {
		$queued = 0;
		foreach ( Triggers::applicable( $order ) as $moment => $time ) {
			if ( Triggers::queue( $order, $moment, $time, true ) > 0 ) {
				++$queued;
			}
		}
		return $queued;
	}
}
