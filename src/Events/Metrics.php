<?php

namespace UPGeoSEO\Klaviyo\Events;

defined( 'ABSPATH' ) || exit;

final class Metrics {

	const PLACED    = 'placed';
	const FULFILLED = 'fulfilled';
	const CANCELED  = 'canceled';
	const REFUNDED  = 'refunded';

	const ORDER_METRICS = array(
		self::PLACED    => 'Placed Order',
		self::FULFILLED => 'Fulfilled Order',
		self::CANCELED  => 'Canceled Order',
		self::REFUNDED  => 'Refunded Order',
	);

	const ORDERED_PRODUCT = 'Ordered Product';

	public static function is_moment( string $moment ): bool {
		return isset( self::ORDER_METRICS[ $moment ] );
	}
}
