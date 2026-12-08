<?php

namespace UPGeoSEO\Klaviyo\Admin;

use UPGeoSEO\Klaviyo\Consent\Consent;
use UPGeoSEO\Klaviyo\Events\Metrics;

defined( 'ABSPATH' ) || exit;

final class Labels {

	public static function moment( string $moment ): string {
		if ( isset( Metrics::ORDER_METRICS[ $moment ] ) ) {
			return Metrics::ORDER_METRICS[ $moment ];
		}
		if ( Consent::MOMENT === $moment ) {
			return __( 'Email subscription', 'upgeoseo-order-sync-for-klaviyo' );
		}
		return $moment;
	}

	/**
	 * @param string $source Consent::SOURCE_CLASSIC or Consent::SOURCE_BLOCK.
	 */
	public static function source( string $source ): string {
		if ( Consent::SOURCE_CLASSIC === $source ) {
			return __( 'classic checkout', 'upgeoseo-order-sync-for-klaviyo' );
		}
		if ( Consent::SOURCE_BLOCK === $source ) {
			return __( 'block checkout', 'upgeoseo-order-sync-for-klaviyo' );
		}
		return $source;
	}

	public static function datetime( string $iso ): string {
		$timestamp = '' === $iso ? false : strtotime( $iso );
		if ( false === $timestamp ) {
			return '';
		}
		$formatted = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
		return false === $formatted ? '' : $formatted;
	}
}
