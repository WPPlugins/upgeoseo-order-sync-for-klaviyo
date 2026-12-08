<?php

namespace UPGeoSEO\Klaviyo;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'upgeoseo_kl_settings';

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'log_bodies'        => false,
			'consent_list_id'   => '',
			'consent_list_name' => '',
			'consent_label'     => '',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed> The settings afterwards.
	 */
	public static function update( array $changes ): array {
		$settings = array_merge( self::get(), array_intersect_key( $changes, self::defaults() ) );
		update_option( self::OPTION, $settings );
		return $settings;
	}
}
