<?php

namespace UPGeoSEO\Klaviyo\Admin;

use UPGeoSEO\Klaviyo\Connection\KeyStore;

defined( 'ABSPATH' ) || exit;

final class SystemReport {

	const SECTION = 'upgeoseo-order-sync-for-klaviyo';

	public static function hook(): void {
		add_action( 'woocommerce_system_status_report', array( self::class, 'render_woocommerce' ) );
		add_filter( 'debug_information', array( self::class, 'site_health' ) );
	}

	/**
	 * @return array<string, array{label: string, value: string, debug: string}>
	 */
	private static function rows(): array {
		$view = KeyStore::view();
		$rows = array(
			'status' => array(
				'label' => __( 'Connection', 'upgeoseo-order-sync-for-klaviyo' ),
				'value' => self::status_label( $view['status'], $view['reason'] ),
				'debug' => $view['status'] . ( '' === $view['reason'] ? '' : ' (' . $view['reason'] . ')' ),
			),
		);
		if ( KeyStore::NOT_CONNECTED !== $view['status'] ) {
			$account         = null === $view['account'] ? '' : ( '' !== $view['account']['name'] ? $view['account']['name'] : $view['account']['id'] );
			$missing         = implode( ', ', $view['missing_scopes'] );
			$rows['account'] = array(
				'label' => __( 'Klaviyo account', 'upgeoseo-order-sync-for-klaviyo' ),
				'value' => $account,
				'debug' => $account,
			);
			$rows['key']     = array(
				'label' => __( 'Private API key', 'upgeoseo-order-sync-for-klaviyo' ),
				'value' => (string) $view['key_mask'],
				'debug' => (string) $view['key_mask'],
			);
			$rows['missing'] = array(
				'label' => __( 'Missing scopes', 'upgeoseo-order-sync-for-klaviyo' ),
				'value' => '' === $missing ? __( 'None', 'upgeoseo-order-sync-for-klaviyo' ) : $missing,
				'debug' => '' === $missing ? 'none' : $missing,
			);
			$rows['checked'] = array(
				'label' => __( 'Last checked', 'upgeoseo-order-sync-for-klaviyo' ),
				'value' => (string) $view['checked_at'],
				'debug' => (string) $view['checked_at'],
			);
		}
		$rows['revision'] = array(
			'label' => __( 'Klaviyo API revision', 'upgeoseo-order-sync-for-klaviyo' ),
			'value' => $view['revision'],
			'debug' => $view['revision'],
		);
		return $rows;
	}

	/**
	 * @param string $reason Why it needs reconnection, if it does.
	 */
	private static function status_label( string $status, string $reason ): string {
		if ( KeyStore::CONNECTED === $status ) {
			return __( 'Connected', 'upgeoseo-order-sync-for-klaviyo' );
		}
		if ( KeyStore::NEEDS_RECONNECT === $status ) {
			return 'rejected' === $reason
				? __( 'Needs reconnection: Klaviyo no longer accepts the key', 'upgeoseo-order-sync-for-klaviyo' )
				: __( 'Needs reconnection: the stored key can no longer be read', 'upgeoseo-order-sync-for-klaviyo' );
		}
		return __( 'Not connected', 'upgeoseo-order-sync-for-klaviyo' );
	}

	public static function render_woocommerce(): void {
		echo '<table class="wc_status_table widefat" cellspacing="0"><thead><tr><th colspan="3" data-export-label="UPGeoSEO Order Sync for Klaviyo"><h2>'
			. esc_html__( 'UPGeoSEO Order Sync for Klaviyo', 'upgeoseo-order-sync-for-klaviyo' )
			. '</h2></th></tr></thead><tbody>';
		foreach ( self::rows() as $row ) {
			printf(
				'<tr><td data-export-label="%1$s">%2$s:</td><td class="help">&nbsp;</td><td>%3$s</td></tr>',
				esc_attr( $row['label'] ),
				esc_html( $row['label'] ),
				esc_html( $row['value'] )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * @param mixed $info Site Health sections.
	 * @return mixed
	 */
	public static function site_health( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'UPGeoSEO Order Sync for Klaviyo', 'upgeoseo-order-sync-for-klaviyo' ),
			'fields' => self::rows(),
		);
		return $info;
	}
}
