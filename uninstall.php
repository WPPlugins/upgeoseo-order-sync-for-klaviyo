<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Settings.php';
require_once __DIR__ . '/src/Lifecycle.php';
require_once __DIR__ . '/src/Consent/Consent.php';
require_once __DIR__ . '/src/Consent/Checkout.php';
require_once __DIR__ . '/src/Log/CallLog.php';
require_once __DIR__ . '/src/Uninstaller.php';

UPGeoSEO\Klaviyo\Uninstaller::run();
