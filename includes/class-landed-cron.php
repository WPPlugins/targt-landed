<?php
defined( 'ABSPATH' ) || exit;

/**
 * Daily forecast run. Runs on WP-Cron; makes no outside requests.
 */
class Landed_Cron {

	public static function init() {
		add_action( 'landed_daily', array( __CLASS__, 'daily' ) );
		add_action( 'landed_recalculate_once', array( __CLASS__, 'daily' ) );
		// Self-heal if the event was lost.
		if ( ! wp_next_scheduled( 'landed_daily' ) ) {
			self::schedule();
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( 'landed_daily' ) ) {
			$t = new DateTime( 'tomorrow 02:30', wp_timezone() );
			wp_schedule_event( $t->getTimestamp(), 'daily', 'landed_daily' );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( 'landed_daily' );
		wp_clear_scheduled_hook( 'landed_recalculate_once' );
	}

	public static function daily() {
		Landed_Forecast::snapshot_stock();
		Landed_Forecast::run();
	}
}
