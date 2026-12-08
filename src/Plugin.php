<?php

namespace UPGeoSEO\Klaviyo;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use UPGeoSEO\Klaviyo\Admin\OrderBox;
use UPGeoSEO\Klaviyo\Admin\OrdersColumn;
use UPGeoSEO\Klaviyo\Admin\Privacy;
use UPGeoSEO\Klaviyo\Admin\SettingsPage;
use UPGeoSEO\Klaviyo\Admin\SystemReport;
use UPGeoSEO\Klaviyo\Cli\Command;
use UPGeoSEO\Klaviyo\Cli\WpCliOutput;
use UPGeoSEO\Klaviyo\Consent\Checkout;
use UPGeoSEO\Klaviyo\Events\Triggers;
use UPGeoSEO\Klaviyo\Import\Import;
use UPGeoSEO\Klaviyo\Log\CallLog;
use UPGeoSEO\Klaviyo\Log\Health;
use UPGeoSEO\Klaviyo\Queue\Sender;
use UPGeoSEO\Klaviyo\Queue\Shutdown;
use UPGeoSEO\Klaviyo\Rest\ConnectionController;
use UPGeoSEO\Klaviyo\Rest\HealthController;
use UPGeoSEO\Klaviyo\Rest\SettingsController;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * @var bool
	 */
	private static $booted = false;

	public static function boot(): void {
		if ( self::$booted || ! self::woocommerce_active() ) {
			return;
		}
		self::$booted = true;
		ConnectionController::register();
		SettingsController::register();
		HealthController::register();
		SettingsPage::hook();
		OrdersColumn::hook();
		OrderBox::hook();
		SystemReport::hook();
		Privacy::hook();
		Checkout::hook();
		Triggers::hook();
		Sender::hook();
		Shutdown::hook();
		CallLog::hook();
		Health::hook();
		Import::hook();
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'upgeoseo-kl', new Command( new WpCliOutput() ) );
		}
	}

	public static function woocommerce_active(): bool {
		return class_exists( 'WooCommerce', false );
	}

	public static function is_booted(): bool {
		return self::$booted;
	}

	public static function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}
		FeaturesUtil::declare_compatibility( 'custom_order_tables', UPGEOSEO_KL_FILE, true );
		FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', UPGEOSEO_KL_FILE, true );
	}
}
