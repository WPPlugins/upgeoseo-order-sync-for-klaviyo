<?php

namespace UPGeoSEO\Klaviyo\Log;

defined( 'ABSPATH' ) || exit;

final class Context {

	const SCOPE_CHECK = 'scope_check';

	const IMPORT = 'import';

	/**
	 * @var array<int, array{order_id: int, moment: string}>
	 */
	private static $stack = array();

	/**
	 * @param string   $moment   Moment, or what the calls are for.
	 * @return mixed
	 */
	public static function with( int $order_id, string $moment, callable $callback ) {
		self::$stack[] = array(
			'order_id' => $order_id,
			'moment'   => $moment,
		);
		try {
			return $callback();
		} finally {
			array_pop( self::$stack );
		}
	}

	/**
	 * @return array{order_id: int, moment: string}
	 */
	public static function current(): array {
		$last = end( self::$stack );
		return false === $last ? array(
			'order_id' => 0,
			'moment'   => '',
		) : $last;
	}
}
