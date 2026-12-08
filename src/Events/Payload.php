<?php

namespace UPGeoSEO\Klaviyo\Events;

use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

defined( 'ABSPATH' ) || exit;

final class Payload {

	const PROPERTY_FILTERS = true;

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function build( WC_Order $order, string $moment, int $time ): array {
		$profile = Profile::from_order( $order );
		if ( null === $profile || ! Metrics::is_moment( $moment ) ) {
			return array();
		}

		$number     = (string) $order->get_order_number();
		$lines      = self::lines( $order );
		$properties = self::order_properties( $order, $number, $lines );
		$value      = Metrics::REFUNDED === $moment ? (float) $order->get_total_refunded() : (float) $order->get_total();
		if ( Metrics::CANCELED === $moment || Metrics::REFUNDED === $moment ) {
			$properties['Reason'] = Metrics::REFUNDED === $moment ? self::refund_reason( $order ) : '';
		}
		/**
		 * @param mixed    $add   Properties to add, as an array; starts empty.
		 * @param WC_Order             $order The order.
		 */
		$add = apply_filters( 'upgeoseo_kl_order_properties', array(), $order );
		if ( is_array( $add ) ) {
			$properties += $add;
		}

		$events   = array();
		$events[] = self::body( Metrics::ORDER_METRICS[ $moment ], $number, $value, $order, $time, $properties, $profile );
		if ( Metrics::PLACED !== $moment ) {
			return $events;
		}

		foreach ( $lines as $line ) {
			$unique_id = $number . '-' . $line['item_id'];
			$events[]  = self::body(
				Metrics::ORDERED_PRODUCT,
				$unique_id,
				$line['RowTotal'],
				$order,
				$time,
				array(
					'OrderId'      => $number,
					'ProductID'    => $line['ProductID'],
					'SKU'          => $line['SKU'],
					'ProductName'  => $line['ProductName'],
					'Quantity'     => $line['Quantity'],
					'ProductURL'   => $line['ProductURL'],
					'ImageURL'     => $line['ImageURL'],
					'Categories'   => $line['Categories'],
					'ProductBrand' => $line['Brand'],
				) + $line['add'],
				$profile
			);
		}
		return $events;
	}

	/**
	 * @param array<string, mixed> $body Create Event body from build().
	 */
	public static function unique_id( array $body ): string {
		return (string) $body['data']['attributes']['unique_id'];
	}

	/**
	 * @param array<string, mixed> $properties Event properties.
	 * @param array<string, mixed> $profile    Profile attributes.
	 * @return array<string, mixed>
	 */
	private static function body( string $metric, string $unique_id, float $value, WC_Order $order, int $time, array $properties, array $profile ): array {
		return array(
			'data' => array(
				'type'       => 'event',
				'attributes' => array(
					'properties'     => $properties,
					'time'           => gmdate( 'Y-m-d\TH:i:s+00:00', $time ),
					'value'          => self::amount( $value ),
					'value_currency' => $order->get_currency(),
					'unique_id'      => $unique_id,
					'metric'         => array(
						'data' => array(
							'type'       => 'metric',
							'attributes' => array( 'name' => $metric ),
						),
					),
					'profile'        => array(
						'data' => array(
							'type'       => 'profile',
							'attributes' => $profile,
						),
					),
				),
			),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $lines  Lines from lines().
	 * @return array<string, mixed>
	 */
	private static function order_properties( WC_Order $order, string $number, array $lines ): array {
		$categories = array();
		$brands     = array();
		$items      = array();
		foreach ( $lines as $line ) {
			$categories = array_merge( $categories, $line['Categories'] );
			if ( '' !== $line['Brand'] ) {
				$brands = array_merge( $brands, array_map( 'trim', explode( ',', $line['Brand'] ) ) );
			}
			$add = $line['add'];
			unset( $line['item_id'], $line['add'] );
			$items[] = $line + $add;
		}

		return array(
			'OrderId'         => $number,
			'Categories'      => array_values( array_unique( $categories ) ),
			'ItemNames'       => array_column( $lines, 'ProductName' ),
			'Brands'          => array_values( array_unique( $brands ) ),
			'DiscountCode'    => implode( ', ', $order->get_coupon_codes() ),
			'DiscountValue'   => self::amount( (float) $order->get_total_discount( false ) ),
			'Items'           => $items,
			'BillingAddress'  => self::address( $order, 'billing' ),
			'ShippingAddress' => self::address( $order, 'shipping' ),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function lines( WC_Order $order ): array {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product    = $item->get_product();
			$product_id = $item->get_product_id();
			$image_id   = $product instanceof WC_Product ? (int) $product->get_image_id() : 0;
			$image_url  = $image_id ? wp_get_attachment_url( $image_id ) : '';
			$exists     = $product instanceof WC_Product;

			/**
			 * @param mixed                 $add   Properties to add, as an array; starts empty.
			 * @param WC_Order_Item_Product $item  The line.
			 * @param WC_Order              $order The order.
			 */
			$add = apply_filters( 'upgeoseo_kl_line_properties', array(), $item, $order );

			$lines[] = array(
				'item_id'     => $item->get_id(),
				'add'         => is_array( $add ) ? $add : array(),
				'ProductID'   => $product_id,
				'SKU'         => $exists ? (string) $product->get_sku() : '',
				'ProductName' => $item->get_name(),
				'Quantity'    => (int) $item->get_quantity(),
				'ItemPrice'   => self::amount( (float) $order->get_item_subtotal( $item, true ) ),
				'RowTotal'    => self::amount( (float) $order->get_line_subtotal( $item, true ) ),
				'ProductURL'  => $exists ? (string) $product->get_permalink() : '',
				'ImageURL'    => is_string( $image_url ) ? $image_url : '',
				'Categories'  => $exists ? self::terms( $product_id, 'product_cat' ) : array(),
				'Brand'       => $exists ? implode( ', ', self::terms( $product_id, 'product_brand' ) ) : '',
			);
		}
		return $lines;
	}

	/**
	 * @param int    $product_id Product (the parent, for a variation).
	 * @return string[]
	 */
	private static function terms( int $product_id, string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$names = wc_get_product_terms( $product_id, $taxonomy, array( 'fields' => 'names' ) );
		return array_values( array_map( 'html_entity_decode', array_map( 'strval', $names ) ) );
	}

	/**
	 * @return array<string, string>
	 */
	private static function address( WC_Order $order, string $type ): array {
		$countries = WC()->countries;
		$country   = 'billing' === $type ? $order->get_billing_country() : $order->get_shipping_country();
		$state     = 'billing' === $type ? $order->get_billing_state() : $order->get_shipping_state();
		$states    = '' !== $country ? $countries->get_states( $country ) : array();

		return array(
			'FirstName'   => 'billing' === $type ? $order->get_billing_first_name() : $order->get_shipping_first_name(),
			'LastName'    => 'billing' === $type ? $order->get_billing_last_name() : $order->get_shipping_last_name(),
			'Company'     => 'billing' === $type ? $order->get_billing_company() : $order->get_shipping_company(),
			'Address1'    => 'billing' === $type ? $order->get_billing_address_1() : $order->get_shipping_address_1(),
			'Address2'    => 'billing' === $type ? $order->get_billing_address_2() : $order->get_shipping_address_2(),
			'City'        => 'billing' === $type ? $order->get_billing_city() : $order->get_shipping_city(),
			'Region'      => is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( $states[ $state ], ENT_QUOTES ) : $state,
			'RegionCode'  => $state,
			'Country'     => '' !== $country && isset( $countries->countries[ $country ] ) ? html_entity_decode( $countries->countries[ $country ], ENT_QUOTES ) : $country,
			'CountryCode' => $country,
			'Zip'         => 'billing' === $type ? $order->get_billing_postcode() : $order->get_shipping_postcode(),
			'Phone'       => 'billing' === $type ? $order->get_billing_phone() : $order->get_shipping_phone(),
		);
	}

	private static function refund_reason( WC_Order $order ): string {
		$reasons = array();
		foreach ( array_reverse( $order->get_refunds() ) as $refund ) {
			if ( '' !== $refund->get_reason() ) {
				$reasons[] = $refund->get_reason();
			}
		}
		return implode( '; ', $reasons );
	}

	private static function amount( float $amount ): float {
		return round( $amount, wc_get_price_decimals() );
	}
}
