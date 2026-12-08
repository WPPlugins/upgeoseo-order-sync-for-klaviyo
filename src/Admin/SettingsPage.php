<?php

namespace UPGeoSEO\Klaviyo\Admin;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	const SLUG = 'upgeoseo-kl';

	const HANDLE = 'upgeoseo-kl-admin';

	const ROOT_ID = 'upgeoseo-kl-settings';

	const CAPABILITY = 'manage_woocommerce';

	public static function hook(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( UPGEOSEO_KL_FILE ), array( self::class, 'action_links' ) );
	}

	public static function add_menu(): void {
		self::register();
	}

	/**
	 * @return string|false The screen's hook suffix, or false when the user may not see it.
	 */
	public static function register() {
		$hook_suffix = add_submenu_page(
			'woocommerce',
			__( 'UPGeoSEO Order Sync for Klaviyo', 'upgeoseo-order-sync-for-klaviyo' ),
			__( 'Order Sync for Klaviyo', 'upgeoseo-order-sync-for-klaviyo' ),
			self::CAPABILITY,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook_suffix ) {
			add_action( 'load-' . $hook_suffix, array( self::class, 'load' ) );
		}
		return $hook_suffix;
	}

	public static function load(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	public static function enqueue(): void {
		$asset_file = dirname( UPGEOSEO_KL_FILE ) . '/build/admin.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		if ( ! is_array( $asset ) || ! isset( $asset['dependencies'], $asset['version'] ) ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'build/admin.js', UPGEOSEO_KL_FILE ),
			(array) $asset['dependencies'],
			(string) $asset['version'],
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::HANDLE, 'upgeoseo-order-sync-for-klaviyo' );
		wp_enqueue_style( 'wp-components' );
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		printf(
			'<div class="wrap"><h1>%1$s</h1><div id="%2$s"></div><noscript><p>%3$s</p></noscript></div>',
			esc_html__( 'UPGeoSEO Order Sync for Klaviyo', 'upgeoseo-order-sync-for-klaviyo' ),
			esc_attr( self::ROOT_ID ),
			esc_html__( 'This screen needs JavaScript.', 'upgeoseo-order-sync-for-klaviyo' )
		);
	}

	/**
	 * @param array<string, string> $links The row's links.
	 * @return array<string, string>
	 */
	public static function action_links( array $links ): array {
		$settings = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			esc_html__( 'Settings', 'upgeoseo-order-sync-for-klaviyo' )
		);
		return array( 'settings' => $settings ) + $links;
	}
}
