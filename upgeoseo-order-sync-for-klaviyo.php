<?php
/**
 * Plugin Name:          UPGeoSEO Order Sync for Klaviyo
 * Description:          Sends WooCommerce orders and customers to your Klaviyo account from the server, through a queue that retries, with a log of every call and no scripts on your storefront. Makes no external request until you add your Klaviyo key.
 * Version:              1.0.2
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.1
 * WC tested up to:      11.3
 * Author:               UPGeoSEO
 * Author URI:           https://upgeoseo.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          upgeoseo-order-sync-for-klaviyo
 *
 * @package UPGeoSEO\Klaviyo
 */

defined( 'ABSPATH' ) || exit;

define( 'UPGEOSEO_KL_VERSION', '1.0.2' );
define( 'UPGEOSEO_KL_FILE', __FILE__ );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'UPGeoSEO\\Klaviyo\\';
		if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'UPGeoSEO\\Klaviyo\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'UPGeoSEO\\Klaviyo\\Lifecycle', 'deactivate' ) );

add_action( 'before_woocommerce_init', array( 'UPGeoSEO\\Klaviyo\\Plugin', 'declare_compatibility' ) );
add_action( 'plugins_loaded', array( 'UPGeoSEO\\Klaviyo\\Plugin', 'boot' ) );
