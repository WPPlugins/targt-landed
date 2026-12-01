<?php
defined( 'ABSPATH' ) || exit;

/**
 * Sales queries. Reads WooCommerce Analytics lookup tables (wc_order_stats, wc_order_product_lookup),
 * which work with both HPOS and legacy order storage.
 */
class Landed_Data {

	public static function t_stats() {
		global $wpdb;
		return $wpdb->prefix . 'wc_order_stats';
	}

	public static function t_lookup() {
		global $wpdb;
		return $wpdb->prefix . 'wc_order_product_lookup';
	}

	public static function t_meta() {
		global $wpdb;
		return $wpdb->prefix . 'wc_product_meta_lookup';
	}

	/**
	 * Order statuses that count as sales, e.g. array( 'wc-completed', 'wc-processing' ).
	 * Only known WooCommerce statuses are returned. Pass them to $wpdb->prepare() as values.
	 */
	public static function statuses() {
		$st    = array_map( 'sanitize_key', array_filter( (array) Landed_Settings::get( 'statuses' ) ) );
		$known = function_exists( 'wc_get_order_statuses' ) ? array_keys( wc_get_order_statuses() ) : array();
		if ( $known ) {
			$st = array_intersect( $st, $known );
		}
		$st = array_values( array_unique( $st ) );
		return $st ? $st : array( 'wc-completed', 'wc-processing' );
	}

	/** Are WooCommerce Analytics tables present and populated? */
	public static function health() {
		global $wpdb;
		$stats  = self::t_stats();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $stats ) ) ) === $stats;
		// phpcs:enable
		if ( ! $exists ) {
			return array( 'ok' => false, 'reason' => 'missing' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$n_stats = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $stats ) );
		// phpcs:enable
		if ( 0 === $n_stats ) {
			// Check if the store has orders at all.
			$has_orders = function_exists( 'wc_get_orders' ) ? (bool) wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'type' => 'shop_order' ) ) : false;
			return array( 'ok' => ! $has_orders, 'reason' => $has_orders ? 'not_imported' : 'no_orders' );
		}
		return array( 'ok' => true, 'reason' => '' );
	}

	/* ------------------------------------------------------------------ Periods */

	/**
	 * @return array{key:string,label:string,from:string,to:string,cmp_from:string,cmp_to:string,cmp_label:string,bucket:string}
	 */
	public static function period( $key ) {
		$today = Landed_Util::today();
		$y     = (int) substr( $today, 0, 4 );
		switch ( $key ) {
			case 'today':
				// Compare against yesterday up to the same time of day, so a half-day isn't judged against a full one.
				$yday = Landed_Util::days_ago( 1 );
				return array( 'key' => 'today', 'label' => __( 'Today', 'targt-landed' ), 'from' => $today, 'to' => $today, 'cmp_from' => $yday, 'cmp_to' => $yday, 'cmp_until' => $yday . ' ' . wp_date( 'H:i:s' ), 'cmp_label' => __( 'vs yesterday, same time', 'targt-landed' ), 'bucket' => 'hour' );
			case '7d':
				$from = Landed_Util::days_ago( 6 );
				return array( 'key' => '7d', 'label' => __( '7 days', 'targt-landed' ), 'from' => $from, 'to' => $today, 'cmp_from' => Landed_Util::days_ago( 13 ), 'cmp_to' => Landed_Util::days_ago( 7 ), 'cmp_label' => __( 'vs previous 7 days', 'targt-landed' ), 'bucket' => 'day' );
			case '30d':
				$from = Landed_Util::days_ago( 29 );
				return array( 'key' => '30d', 'label' => __( '30 days', 'targt-landed' ), 'from' => $from, 'to' => $today, 'cmp_from' => Landed_Util::days_ago( 59 ), 'cmp_to' => Landed_Util::days_ago( 30 ), 'cmp_label' => __( 'vs previous 30 days', 'targt-landed' ), 'bucket' => 'day' );
			case '90d':
				$from = Landed_Util::days_ago( 89 );
				return array( 'key' => '90d', 'label' => __( '90 days', 'targt-landed' ), 'from' => $from, 'to' => $today, 'cmp_from' => Landed_Util::add_days( $from, -364 ), 'cmp_to' => Landed_Util::add_days( $today, -364 ), 'cmp_label' => __( 'vs same period last year', 'targt-landed' ), 'bucket' => 'week' );
			case 'ytd':
			default:
				return array( 'key' => 'ytd', 'label' => __( 'Year to date', 'targt-landed' ), 'from' => $y . '-01-01', 'to' => $today, 'cmp_from' => ( $y - 1 ) . '-01-01', 'cmp_to' => ( $y - 1 ) . substr( $today, 4 ), 'cmp_label' => __( 'vs same period last year', 'targt-landed' ), 'bucket' => 'month' );
		}
	}

	/* ------------------------------------------------------------------ Sales */

	/**
	 * @param string|null $until Optional 'Y-m-d H:i:s' upper bound (exclusive) instead of the end of $to.
	 */
	public static function totals( $from, $to, $until = null ) {
		global $wpdb;
		$t   = self::t_stats();
		$st  = self::statuses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(net_total),0) revenue,
				        COALESCE(SUM(CASE WHEN parent_id = 0 THEN 1 ELSE 0 END),0) orders,
				        COALESCE(SUM(num_items_sold),0) units
				 FROM %i WHERE status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND date_created >= %s AND date_created < %s',
				array_merge(
					array( $t ),
					$st,
					array( $from . ' 00:00:00', $until ? $until : Landed_Util::add_days( $to, 1 ) . ' 00:00:00' )
				)
			)
		);
		// phpcs:enable
		$rev    = (float) $row->revenue;
		$orders = (int) $row->orders;
		return array(
			'revenue' => $rev,
			'orders'  => $orders,
			'units'   => (float) $row->units,
			'aov'     => $orders ? $rev / $orders : 0,
		);
	}

	/** Revenue per day between two dates (inclusive): [ 'Y-m-d' => revenue ]. */
	public static function daily_revenue( $from, $to ) {
		global $wpdb;
		$t    = self::t_stats();
		$st   = self::statuses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(date_created) d, SUM(net_total) r FROM %i
				 WHERE status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND date_created >= %s AND date_created < %s GROUP BY DATE(date_created)',
				array_merge( array( $t ), $st, array( $from . ' 00:00:00', Landed_Util::add_days( $to, 1 ) . ' 00:00:00' ) )
			)
		);
		// phpcs:enable
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r->d ] = (float) $r->r;
		}
		return $out;
	}

	/**
	 * Chart series for a period: labels, current, comparison.
	 */
	/** Revenue per hour for one day: [ 0..23 => revenue ]. */
	public static function hourly_revenue( $day ) {
		global $wpdb;
		$t    = self::t_stats();
		$st   = self::statuses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT HOUR(date_created) h, SUM(net_total) r FROM %i
				 WHERE status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND date_created >= %s AND date_created < %s GROUP BY HOUR(date_created)',
				array_merge( array( $t ), $st, array( $day . ' 00:00:00', Landed_Util::add_days( $day, 1 ) . ' 00:00:00' ) )
			)
		);
		// phpcs:enable
		$out = array_fill( 0, 24, 0.0 );
		foreach ( $rows as $r ) {
			$out[ (int) $r->h ] = (float) $r->r;
		}
		return $out;
	}

	public static function series( array $p ) {
		if ( 'hour' === $p['bucket'] ) {
			$a      = self::hourly_revenue( $p['from'] );
			$b      = self::hourly_revenue( $p['cmp_from'] );
			$labels = array();
			for ( $h = 0; $h < 24; $h++ ) {
				$labels[] = sprintf( '%02d:00', $h );
			}
			return compact( 'labels', 'a', 'b' );
		}
		$cur = self::daily_revenue( $p['from'], $p['to'] );
		$cmp = self::daily_revenue( $p['cmp_from'], $p['cmp_to'] );

		$labels = array();
		$a      = array();
		$b      = array();

		if ( 'month' === $p['bucket'] ) {
			$y = (int) substr( $p['from'], 0, 4 );
			for ( $m = 1; $m <= 12; $m++ ) {
				$labels[] = wp_date( 'M', mktime( 12, 0, 0, $m, 15, $y ) );
				$a[]      = self::sum_prefix( $cur, sprintf( '%04d-%02d', $y, $m ) );
				$b[]      = self::sum_prefix( $cmp, sprintf( '%04d-%02d', $y - 1, $m ) );
			}
			// Show last year's full-year months too (comparison runs only to same day; extend for context).
			$full = self::daily_revenue( ( $y - 1 ) . '-01-01', ( $y - 1 ) . '-12-31' );
			$today_m = (int) substr( $p['to'], 5, 2 );
			for ( $m = $today_m + 1; $m <= 12; $m++ ) {
				$b[ $m - 1 ] = self::sum_prefix( $full, sprintf( '%04d-%02d', $y - 1, $m ) );
			}
			return compact( 'labels', 'a', 'b' );
		}

		$days      = (int) round( ( strtotime( $p['to'] ) - strtotime( $p['from'] ) ) / DAY_IN_SECONDS ) + 1;
		$step      = 'week' === $p['bucket'] ? 7 : 1;
		$cmp_shift = (int) round( ( strtotime( $p['from'] ) - strtotime( $p['cmp_from'] ) ) / DAY_IN_SECONDS );

		for ( $i = 0; $i < $days; $i += $step ) {
			$d0       = Landed_Util::add_days( $p['from'], $i );
			$labels[] = 1 === $step ? wp_date( $days > 7 ? 'j M' : 'D', strtotime( $d0 . ' 12:00' ) ) : wp_date( 'j M', strtotime( $d0 . ' 12:00' ) );
			$sa       = 0;
			$sb       = 0;
			for ( $k = 0; $k < $step && ( $i + $k ) < $days; $k++ ) {
				$d   = Landed_Util::add_days( $p['from'], $i + $k );
				$sa += $cur[ $d ] ?? 0;
				$dc  = Landed_Util::add_days( $d, -$cmp_shift );
				$sb += $cmp[ $dc ] ?? 0;
			}
			$a[] = $sa;
			$b[] = $sb;
		}
		return compact( 'labels', 'a', 'b' );
	}

	private static function sum_prefix( array $daily, $prefix ) {
		$s = 0;
		foreach ( $daily as $d => $v ) {
			if ( 0 === strpos( $d, $prefix ) ) {
				$s += $v;
			}
		}
		return $s;
	}

	/** Top products (parent level) by net revenue. */
	public static function top_products( $from, $to, $limit = 5 ) {
		global $wpdb;
		$l  = self::t_lookup();
		$s  = self::t_stats();
		$st = self::statuses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.product_id, p.post_title name, SUM(l.product_qty) units, SUM(l.product_net_revenue) revenue
				 FROM %i l
				 JOIN %i s ON s.order_id = l.order_id
				 LEFT JOIN %i p ON p.ID = l.product_id
				 WHERE s.status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND l.date_created >= %s AND l.date_created < %s
				 GROUP BY l.product_id ORDER BY revenue DESC LIMIT %d',
				array_merge(
					array( $l, $s, $wpdb->posts ),
					$st,
					array( $from . ' 00:00:00', Landed_Util::add_days( $to, 1 ) . ' 00:00:00', absint( $limit ) )
				)
			)
		);
		// phpcs:enable
	}

	/**
	 * @param string|null $day Optional 'Y-m-d' – only orders created on that day.
	 */
	public static function recent_orders( $limit = 6, $day = null ) {
		$q = array(
			'limit'   => $limit,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);
		if ( $day ) {
			$q['date_created'] = $day;
		}
		$orders = wc_get_orders( $q );
		$out = array();
		foreach ( $orders as $o ) {
			$name = trim( $o->get_billing_company() );
			if ( '' === $name ) {
				$name = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
			}
			$out[] = array(
				'id'     => $o->get_id(),
				'number' => $o->get_order_number(),
				'name'   => '' !== $name ? $name : __( 'Guest', 'targt-landed' ),
				'items'  => $o->get_item_count(),
				'date'   => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'j M, H:i' ) : '',
				'total'  => (float) $o->get_total(),
				'status' => $o->get_status(),
				'label'  => wc_get_order_status_name( $o->get_status() ),
				'url'    => $o->get_edit_order_url(),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Forecast table reads */

	/**
	 * Rows from the forecast table. Every filter is a fixed clause that switches itself off when its value is empty,
	 * so the SQL never changes shape and every value goes through $wpdb->prepare().
	 *
	 * @param array $args abc, status (string[]), supplier_id (int|'none'), search, dead, suggest, tracked, orderby, limit, offset.
	 */
	public static function forecast_rows( array $args = array() ) {
		global $wpdb;
		$abc      = isset( $args['abc'] ) && in_array( $args['abc'], array( 'A', 'B', 'C' ), true ) ? $args['abc'] : '';
		$statuses = implode( ',', array_filter( array_map( 'sanitize_key', (array) ( $args['status'] ?? array() ) ) ) );
		$supplier = '';
		if ( isset( $args['supplier_id'] ) && '' !== $args['supplier_id'] ) {
			$supplier = 'none' === $args['supplier_id'] ? 'none' : (string) absint( $args['supplier_id'] );
		}
		$search  = isset( $args['search'] ) ? (string) $args['search'] : '';
		$like    = '%' . $wpdb->esc_like( $search ) . '%';
		$orderby = isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'revenue', 'units', 'days_left', 'name', 'trend', 'value', 'order_by' ), true ) ? $args['orderby'] : 'revenue';
		$limit   = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 500;
		$offset  = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table; nothing to cache between screens.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				 WHERE ( %s = '' OR abc = %s )
				   AND ( %s = '' OR FIND_IN_SET( status, %s ) > 0 )
				   AND ( %s = '' OR ( %s = 'none' AND supplier_id IS NULL ) OR supplier_id = %d )
				   AND ( %s = '' OR name LIKE %s OR sku LIKE %s )
				   AND ( %d = 0 OR dead = 1 )
				   AND ( %d = 0 OR suggest_qty > 0 )
				   AND ( %d = 0 OR stock IS NOT NULL )
				 ORDER BY
				   CASE WHEN %s = 'revenue' THEN rev90 END DESC,
				   CASE WHEN %s = 'units' THEN q90 END DESC,
				   CASE WHEN %s = 'days_left' THEN days_left IS NULL END ASC,
				   CASE WHEN %s = 'days_left' THEN days_left END ASC,
				   CASE WHEN %s = 'name' THEN name END ASC,
				   CASE WHEN %s = 'trend' THEN trend END DESC,
				   CASE WHEN %s = 'value' THEN stock_value END DESC,
				   CASE WHEN %s = 'order_by' THEN order_by IS NULL END ASC,
				   CASE WHEN %s = 'order_by' THEN order_by END ASC
				 LIMIT %d OFFSET %d",
				Landed_Install::table( 'forecast' ),
				$abc,
				$abc,
				$statuses,
				$statuses,
				$supplier,
				$supplier,
				'none' === $supplier ? 0 : (int) $supplier,
				$search,
				$like,
				$like,
				empty( $args['dead'] ) ? 0 : 1,
				empty( $args['suggest'] ) ? 0 : 1,
				empty( $args['tracked'] ) ? 0 : 1,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$orderby,
				$limit,
				$offset
			)
		);
		// phpcs:enable
	}

	public static function forecast_count( array $args = array() ) {
		$args['limit']  = 100000;
		$args['offset'] = 0;
		return count( self::forecast_rows( $args ) );
	}

	/** Aggregates for KPI cards. */
	public static function stock_summary() {
		global $wpdb;
		$t   = Landed_Install::table( 'forecast' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$r   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
				COALESCE(SUM(CASE WHEN stock > 0 THEN stock_value ELSE 0 END),0) value,
				COALESCE(SUM(CASE WHEN stock > 0 THEN stock ELSE 0 END),0) units,
				SUM(CASE WHEN status = 'out' THEN 1 ELSE 0 END) out_n,
				SUM(CASE WHEN status = 'out' AND abc = 'A' THEN 1 ELSE 0 END) out_a,
				SUM(CASE WHEN status IN ('urgent','soon','gap') THEN 1 ELSE 0 END) low_n,
				SUM(CASE WHEN status = 'over' THEN stock_value ELSE 0 END) over_value,
				SUM(CASE WHEN dead = 1 THEN stock_value ELSE 0 END) dead_value,
				SUM(CASE WHEN dead = 1 THEN 1 ELSE 0 END) dead_n,
				SUM(out_days * daily * COALESCE(price,0)) lost,
				SUM(CASE WHEN stock > 0 AND unit_landed IS NULL THEN 1 ELSE 0 END) uncosted,
				SUM(CASE WHEN stock IS NOT NULL THEN 1 ELSE 0 END) tracked,
				COUNT(*) total,
				SUM(CASE WHEN suggest_qty > 0 THEN 1 ELSE 0 END) suggest_n,
				SUM(CASE WHEN suggest_qty > 0 THEN suggest_qty * COALESCE(unit_landed,0) ELSE 0 END) suggest_value,
				MAX(updated_at) updated
			 FROM %i",
				$t
			)
		);
		// phpcs:enable
		return $r;
	}

	public static function abc_summary() {
		global $wpdb;
		$t    = Landed_Install::table( 'forecast' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT abc, COUNT(*) n, SUM(rev90) rev FROM %i GROUP BY abc', $t ) );
		// phpcs:enable
		$out  = array( 'A' => array( 0, 0 ), 'B' => array( 0, 0 ), 'C' => array( 0, 0 ) );
		$tot  = 0;
		foreach ( $rows as $r ) {
			$out[ $r->abc ] = array( (int) $r->n, (float) $r->rev );
			$tot           += (float) $r->rev;
		}
		$out['total_rev'] = $tot;
		return $out;
	}

	public static function movers( $dir = 'up', $limit = 5 ) {
		global $wpdb;
		$t     = Landed_Install::table( 'forecast' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		if ( 'up' === $dir ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, trend, q30 FROM %i WHERE trend IS NOT NULL AND trend >= 0.05 AND q90 >= 15 AND status <> 'out' AND out_days < 7 ORDER BY trend DESC LIMIT %d", $t, absint( $limit ) ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, trend, q30 FROM %i WHERE trend IS NOT NULL AND trend <= -0.05 AND q90 >= 15 AND status <> 'out' AND out_days < 7 ORDER BY trend ASC LIMIT %d", $t, absint( $limit ) ) );
		}
		// phpcs:enable
		return $rows;
	}
}
