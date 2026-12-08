<?php

namespace UPGeoSEO\Klaviyo\Consent;

use UPGeoSEO\Klaviyo\Connection\KeyStore;
use UPGeoSEO\Klaviyo\Settings;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class Consent {

	const MOMENT = 'subscribe';

	const META = '_upgeoseo_kl_email_consent';

	const SOURCE_CLASSIC = 'classic_checkout';
	const SOURCE_BLOCK   = 'block_checkout';

	const LABEL_LIMIT = 200;

	public static function default_label(): string {
		return __( 'Email me news and offers.', 'upgeoseo-order-sync-for-klaviyo' );
	}

	public static function label(): string {
		$label = (string) Settings::get()['consent_label'];
		return '' === $label ? self::default_label() : $label;
	}

	public static function list_id(): string {
		return (string) Settings::get()['consent_list_id'];
	}

	public static function enabled(): bool {
		return '' !== self::list_id() && KeyStore::CONNECTED === KeyStore::status();
	}

	/**
	 * @param string   $source SOURCE_CLASSIC or SOURCE_BLOCK.
	 * @return array{at: string, source: string, label: string, list_id: string}
	 */
	public static function record( WC_Order $order, string $source ): array {
		$record = array(
			'at'      => gmdate( 'Y-m-d\TH:i:s+00:00' ),
			'source'  => $source,
			'label'   => self::label(),
			'list_id' => self::list_id(),
		);
		$order->update_meta_data( self::META, $record );
		$order->save_meta_data();
		return $record;
	}

	public static function forget( WC_Order $order ): void {
		$order->delete_meta_data( self::META );
		$order->save_meta_data();
	}

	/**
	 * @return array{at: string, source: string, label: string, list_id: string}|null
	 */
	public static function get( WC_Order $order ): ?array {
		$stored = $order->get_meta( self::META );
		if ( ! is_array( $stored ) || empty( $stored['list_id'] ) ) {
			return null;
		}
		return array(
			'at'      => isset( $stored['at'] ) ? (string) $stored['at'] : '',
			'source'  => isset( $stored['source'] ) ? (string) $stored['source'] : '',
			'label'   => isset( $stored['label'] ) ? (string) $stored['label'] : '',
			'list_id' => (string) $stored['list_id'],
		);
	}
}
