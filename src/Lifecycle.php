<?php

namespace UPGeoSEO\Klaviyo;

defined( 'ABSPATH' ) || exit;

final class Lifecycle {

	const PREFIX = 'upgeoseo_kl_';

	const HIDDEN_PREFIX = '_upgeoseo_kl_';

	const BLOCK_FIELD_PREFIX = '_wc_other/upgeoseo-kl/';

	const GROUP = 'upgeoseo-kl';

	public static function activate(): void {
		add_option( Settings::OPTION, Settings::defaults() );
	}

	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
		foreach ( self::scheduled_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/**
	 * @return string[]
	 */
	public static function scheduled_hooks(): array {
		$hooks = array();
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				$hook = (string) $hook;
				if ( 0 === strncmp( $hook, self::PREFIX, strlen( self::PREFIX ) ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}
		return array_keys( $hooks );
	}
}
