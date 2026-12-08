<?php

namespace UPGeoSEO\Klaviyo\Events;

use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Profile {

	const E164 = '/^\+[1-9]\d{6,14}$/';

	const KEEP_TRUNK_ZERO = array( 'IT', 'SM' );

	/**
	 * @return array<string, mixed>|null
	 */
	public static function from_order( WC_Order $order ): ?array {
		$email = sanitize_email( $order->get_billing_email() );
		$phone = self::e164( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' === $email && '' === $phone ) {
			return null;
		}

		$countries = WC()->countries;
		$country   = $order->get_billing_country();
		$state     = $order->get_billing_state();
		$states    = '' !== $country ? $countries->get_states( $country ) : array();
		$location  = array_filter(
			array(
				'address1' => $order->get_billing_address_1(),
				'address2' => $order->get_billing_address_2(),
				'city'     => $order->get_billing_city(),
				'region'   => is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( $states[ $state ], ENT_QUOTES ) : $state,
				'zip'      => $order->get_billing_postcode(),
				'country'  => '' !== $country && isset( $countries->countries[ $country ] ) ? html_entity_decode( $countries->countries[ $country ], ENT_QUOTES ) : $country,
			),
			array( self::class, 'filled' )
		);

		$profile = array_filter(
			array(
				'email'        => $email,
				'phone_number' => $phone,
				'first_name'   => $order->get_billing_first_name(),
				'last_name'    => $order->get_billing_last_name(),
			),
			array( self::class, 'filled' )
		);
		if ( array() !== $location ) {
			$profile['location'] = $location;
		}
		return $profile;
	}

	private static function filled( string $value ): bool {
		return '' !== $value;
	}

	/**
	 * @param string $raw     The phone as the customer typed it.
	 */
	public static function e164( string $raw, string $country ): string {
		$phone = (string) preg_replace( '/[\s.\-()\/]/', '', trim( $raw ) );
		if ( '' === $phone ) {
			return '';
		}
		if ( 0 === strpos( $phone, '00' ) ) {
			$phone = '+' . substr( $phone, 2 );
		} elseif ( '+' !== $phone[0] ) {
			$code = '' !== $country ? WC()->countries->get_country_calling_code( $country ) : '';
			if ( ! is_string( $code ) || '' === $code ) {
				return '';
			}
			$national = in_array( strtoupper( $country ), self::KEEP_TRUNK_ZERO, true ) ? $phone : ltrim( $phone, '0' );
			$phone    = '+' . ltrim( $code, '+' ) . $national;
		}
		return 1 === preg_match( self::E164, $phone ) ? $phone : '';
	}
}
