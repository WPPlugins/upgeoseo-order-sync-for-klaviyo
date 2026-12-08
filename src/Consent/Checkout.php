<?php

namespace UPGeoSEO\Klaviyo\Consent;

use UPGeoSEO\Klaviyo\Queue\State;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Checkout {

	const CLASSIC_FIELD = 'upgeoseo_kl_email_marketing_consent';

	const CLASSIC_PRIORITY = 115;

	const BLOCK_FIELD = 'upgeoseo-kl/email-marketing-consent';

	const BLOCK_META = '_wc_other/' . self::BLOCK_FIELD;

	public static function hook(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'classic_field' ) );
		add_action( 'woocommerce_init', array( self::class, 'register_block_field' ) );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'classic_order_processed' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'block_order_processed' ) );
	}

	/**
	 * @param mixed $fields Checkout fields by group.
	 * @return mixed
	 */
	public static function classic_field( $fields ) {
		if ( ! is_array( $fields ) || ! Consent::enabled() ) {
			return $fields;
		}
		$fields['billing']                        = isset( $fields['billing'] ) && is_array( $fields['billing'] ) ? $fields['billing'] : array();
		$fields['billing'][ self::CLASSIC_FIELD ] = array(
			'type'     => 'checkbox',
			'label'    => Consent::label(),
			'required' => false,
			'class'    => array( 'form-row-wide' ),
			'priority' => self::CLASSIC_PRIORITY,
		);
		return $fields;
	}

	public static function register_block_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! Consent::enabled() ) {
			return;
		}
		$label = Consent::label();
		try {
			woocommerce_register_additional_checkout_field(
				array(
					'id'                         => self::BLOCK_FIELD,
					'label'                      => $label,
					'optionalLabel'              => $label,
					'location'                   => 'order',
					'type'                       => 'checkbox',
					'required'                   => false,
					'show_in_order_confirmation' => false,
				)
			);
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * @param int|string $order_id    Order ID.
	 * @param mixed      $posted_data The checkout's posted data, as WooCommerce cleaned it.
	 * @param mixed      $order       The order.
	 */
	public static function classic_order_processed( $order_id, $posted_data, $order = null ): void {
		$ticked = is_array( $posted_data ) && ! empty( $posted_data[ self::CLASSIC_FIELD ] );
		$order  = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( $ticked ) {
			self::consented( $order, Consent::SOURCE_CLASSIC );
			return;
		}
		self::unticked( $order );
	}

	/**
	 * @param mixed $order The order.
	 */
	public static function block_order_processed( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( '1' === (string) $order->get_meta( self::BLOCK_META ) ) {
			self::consented( $order, Consent::SOURCE_BLOCK );
			return;
		}
		self::unticked( $order );
	}

	/**
	 * @param string   $source Consent::SOURCE_CLASSIC or Consent::SOURCE_BLOCK.
	 */
	private static function consented( WC_Order $order, string $source ): void {
		if ( ! Consent::enabled() ) {
			return;
		}
		Consent::record( $order, $source );
		Subscription::queue( $order, false );
	}

	private static function unticked( WC_Order $order ): void {
		if ( ! Consent::enabled() || null === Consent::get( $order ) || State::ACCEPTED === State::get( $order, Consent::MOMENT )['state'] ) {
			return;
		}
		Consent::forget( $order );
		State::set(
			$order,
			Consent::MOMENT,
			array(
				'state'  => State::SKIPPED,
				'reason' => 'no_consent',
			)
		);
	}
}
