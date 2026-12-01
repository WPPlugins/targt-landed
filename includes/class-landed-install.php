<?php
defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades Landed's own tables. Never touches WooCommerce tables.
 */
class Landed_Install {

	public static function activate() {
		self::create_tables();
		update_option( 'landed_db_version', LANDED_DB_VERSION );
		Landed_Cron::schedule();
		// First forecast run shortly after activation so the dashboards have data.
		if ( ! wp_next_scheduled( 'landed_recalculate_once' ) ) {
			wp_schedule_single_event( time() + 30, 'landed_recalculate_once' );
		}
	}

	public static function deactivate() {
		Landed_Cron::unschedule();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'landed_db_version' ) !== LANDED_DB_VERSION ) {
			self::create_tables();
			update_option( 'landed_db_version', LANDED_DB_VERSION );
		}
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'landed_' . $name;
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$sql = array();

		$sql[] = 'CREATE TABLE ' . self::table( 'suppliers' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(190) NOT NULL,
			email VARCHAR(190) NULL,
			contact VARCHAR(190) NULL,
			phone VARCHAR(60) NULL,
			currency CHAR(3) NOT NULL DEFAULT 'ZAR',
			lead_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
			review_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
			safety_days SMALLINT UNSIGNED NOT NULL DEFAULT 7,
			duty_pct DECIMAL(6,2) NOT NULL DEFAULT 0,
			freight_pct DECIMAL(6,2) NOT NULL DEFAULT 0,
			clearing_pct DECIMAL(6,2) NOT NULL DEFAULT 0,
			container_m3 DECIMAL(8,2) NULL,
			deposit_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
			balance_days SMALLINT UNSIGNED NULL,
			notes TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'products' ) . " (
			product_id BIGINT UNSIGNED NOT NULL,
			supplier_id BIGINT UNSIGNED NULL,
			moq INT UNSIGNED NOT NULL DEFAULT 0,
			carton_qty INT UNSIGNED NOT NULL DEFAULT 1,
			unit_cost DECIMAL(14,4) NULL,
			duty_pct DECIMAL(6,2) NULL,
			freight_per_unit DECIMAL(14,4) NULL,
			unit_m3 DECIMAL(10,5) NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (product_id),
			KEY supplier_id (supplier_id)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'forecast' ) . " (
			product_id BIGINT UNSIGNED NOT NULL,
			parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			name VARCHAR(255) NOT NULL DEFAULT '',
			sku VARCHAR(100) NULL,
			supplier_id BIGINT UNSIGNED NULL,
			stock DECIMAL(14,2) NULL,
			on_order INT NOT NULL DEFAULT 0,
			q7 DECIMAL(14,2) NOT NULL DEFAULT 0,
			q30 DECIMAL(14,2) NOT NULL DEFAULT 0,
			q90 DECIMAL(14,2) NOT NULL DEFAULT 0,
			rev90 DECIMAL(16,2) NOT NULL DEFAULT 0,
			daily DECIMAL(14,4) NOT NULL DEFAULT 0,
			trend DECIMAL(8,4) NULL,
			seasonal DECIMAL(6,3) NOT NULL DEFAULT 1,
			days_left INT NULL,
			lead_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			reorder_point DECIMAL(14,2) NOT NULL DEFAULT 0,
			suggest_qty INT NOT NULL DEFAULT 0,
			order_by DATE NULL,
			status VARCHAR(12) NOT NULL DEFAULT 'ok',
			abc CHAR(1) NOT NULL DEFAULT 'C',
			last_sale DATE NULL,
			unit_landed DECIMAL(14,4) NULL,
			price DECIMAL(14,4) NULL,
			stock_value DECIMAL(16,2) NOT NULL DEFAULT 0,
			dead TINYINT(1) NOT NULL DEFAULT 0,
			out_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (product_id),
			KEY status (status),
			KEY supplier_id (supplier_id),
			KEY abc (abc)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'stock_log' ) . " (
			product_id BIGINT UNSIGNED NOT NULL,
			day DATE NOT NULL,
			stock DECIMAL(14,2) NOT NULL,
			PRIMARY KEY  (product_id,day),
			KEY day (day)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'pos' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			number VARCHAR(40) NOT NULL,
			supplier_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'draft',
			currency CHAR(3) NOT NULL DEFAULT 'ZAR',
			fx_rate DECIMAL(14,6) NOT NULL DEFAULT 1,
			total_foreign DECIMAL(16,2) NOT NULL DEFAULT 0,
			total_landed DECIMAL(16,2) NOT NULL DEFAULT 0,
			eta DATE NULL,
			deposit_pct DECIMAL(5,2) NULL,
			balance_days SMALLINT UNSIGNED NULL,
			paid_deposit DATETIME NULL,
			paid_balance DATETIME NULL,
			paid_import DATETIME NULL,
			notes TEXT NULL,
			created_at DATETIME NOT NULL,
			sent_at DATETIME NULL,
			received_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY supplier_id (supplier_id),
			KEY status (status)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'po_items' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			po_id BIGINT UNSIGNED NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL,
			qty INT UNSIGNED NOT NULL DEFAULT 0,
			unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
			unit_landed DECIMAL(14,4) NOT NULL DEFAULT 0,
			received_qty INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY po_id (po_id),
			KEY product_id (product_id)
		) $c;";

		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
	}
}
