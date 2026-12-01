<?php
defined( 'ABSPATH' ) || exit;

class Landed_Settings {

	const OPTION = 'landed_settings';

	public static function defaults() {
		/** Add-ons add defaults for their own settings here. */
		return (array) apply_filters( 'landed_settings_defaults', array(
			'statuses'          => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
			'default_lead_days' => 14,
			'default_review'    => 30,
			'default_safety'    => 7,
			'dead_days'         => 120,
			'soon_buffer_days'  => 14,
			'fx_rates'          => array( 'USD' => 18.00, 'EUR' => 19.50, 'GBP' => 23.00, 'CNY' => 2.50 ),
			'fx_updated'        => '',
			'delete_on_uninstall' => 0,
		) );
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		$all = array_merge( self::all(), $values );
		update_option( self::OPTION, $all, false );
	}

	/** Store (base) currency, e.g. ZAR. */
	public static function base_currency() {
		return function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'ZAR';
	}

	/**
	 * Rate to convert 1 unit of $currency into store currency.
	 */
	public static function fx( $currency ) {
		$currency = strtoupper( (string) $currency );
		if ( '' === $currency || self::base_currency() === $currency ) {
			return 1.0;
		}
		$rates = (array) self::get( 'fx_rates' );
		return isset( $rates[ $currency ] ) && $rates[ $currency ] > 0 ? (float) $rates[ $currency ] : 1.0;
	}

	public static function currencies() {
		return array( 'ZAR', 'USD', 'EUR', 'GBP', 'CNY', 'INR', 'AUD', 'AED', 'KES', 'NGN', 'BWP', 'NAD' );
	}
}
