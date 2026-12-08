<?php

namespace UPGeoSEO\Klaviyo\Import;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit;

final class OrderIds {

	/**
	 * @param int      $after    Highest order ID already read.
	 * @param string[] $statuses Order statuses to include.
	 * @return int[]
	 */
	public static function after( int $after, int $limit, array $statuses ): array {
		global $wpdb;
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$sql   = "SELECT id FROM %i WHERE type = %s AND status IN ($placeholders) AND id > %d ORDER BY id ASC LIMIT %d";
			$table = OrderUtil::get_table_for_orders();
		} else {
			$sql   = "SELECT ID FROM %i WHERE post_type = %s AND post_status IN ($placeholders) AND ID > %d ORDER BY ID ASC LIMIT %d";
			$table = $wpdb->posts;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- A background batch's keyset read of order IDs; the statement has only placeholders, filled by prepare(). #75
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $table, 'shop_order' ), $statuses, array( $after, $limit ) ) ) );
		return array_map( 'intval', $ids );
	}
}
