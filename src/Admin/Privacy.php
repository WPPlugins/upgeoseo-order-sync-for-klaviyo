<?php

namespace UPGeoSEO\Klaviyo\Admin;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	public static function hook(): void {
		add_action( 'admin_init', array( self::class, 'add_policy_content' ) );
	}

	public static function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'This plugin sends order and customer data to the store\'s own Klaviyo account once a Klaviyo key is connected. Adapt the suggested text below to how you use Klaviyo.', 'upgeoseo-order-sync-for-klaviyo' ) . '</p>';
		$text .= '<p class="privacy-policy-tutorial">' . esc_html__( 'The plugin logs each call to Klaviyo in WooCommerce\'s log. If you turn on "Log request and response bodies", that log also keeps the data sent, email addresses included, until WooCommerce deletes old logs.', 'upgeoseo-order-sync-for-klaviyo' ) . '</p>';
		$text .= '<p class="privacy-policy-tutorial">' . esc_html__( 'When the plugin is deleted, it keeps each order\'s record of the customer\'s marketing consent, as your proof of consent. It stays with the order until the order is deleted or erased.', 'upgeoseo-order-sync-for-klaviyo' ) . '</p>';
		$text .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'upgeoseo-order-sync-for-klaviyo' ) . ' </strong>';
		$text .= '<p>' . esc_html__( 'We use Klaviyo, Inc. to send you emails and text messages about your orders and, if you agreed to it, marketing. When you place, cancel or receive a refund for an order, we send Klaviyo your email address, phone number, name, billing and shipping address, and the order\'s details: order number, date, totals, coupon codes and the products you bought.', 'upgeoseo-order-sync-for-klaviyo' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If you tick the box at checkout to receive our marketing emails, we also send Klaviyo your email address and that consent, and Klaviyo adds you to our mailing list. Each marketing email has a link to unsubscribe.', 'upgeoseo-order-sync-for-klaviyo' ) . '</p>';
		$text .= '<p>' . sprintf(
			/* translators: %s: link to Klaviyo's privacy notice. */
			esc_html__( 'Klaviyo processes this data under its privacy notice: %s', 'upgeoseo-order-sync-for-klaviyo' ),
			'<a href="https://www.klaviyo.com/legal/privacy-notice">https://www.klaviyo.com/legal/privacy-notice</a>'
		) . '</p>';

		wp_add_privacy_policy_content( 'UPGeoSEO Order Sync for Klaviyo', wp_kses_post( $text ) );
	}
}
