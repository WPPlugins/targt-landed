<?php
defined( 'ABSPATH' ) || exit;

/**
 * REST API, used by the admin screens and by the Landed mobile app.
 * Auth: logged-in cookie + nonce, or WordPress Application Passwords (Users → Profile).
 *
 *   GET  /wp-json/landed/v1/summary      sales + stock summary for the app
 *   GET  /wp-json/landed/v1/stock?status=urgent,out&search=&limit=50
 *   POST /wp-json/landed/v1/recalculate  rerun the forecast now
 */
class Landed_REST {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function can() {
		return current_user_can( 'manage_woocommerce' );
	}

	public static function routes() {
		register_rest_route(
			'landed/v1',
			'/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'summary' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
		register_rest_route(
			'landed/v1',
			'/stock',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'stock' ),
				'permission_callback' => array( __CLASS__, 'can' ),
				'args'                => array(
					'status' => array( 'type' => 'string', 'default' => '' ),
					'search' => array( 'type' => 'string', 'default' => '' ),
					'limit'  => array( 'type' => 'integer', 'default' => 50 ),
				),
			)
		);
		register_rest_route(
			'landed/v1',
			'/recalculate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'recalculate' ),
				'permission_callback' => array( __CLASS__, 'can' ),
			)
		);
	}

	private static function row( $r ) {
		return array(
			'id'          => (int) $r->product_id,
			'name'        => $r->name,
			'sku'         => $r->sku,
			'stock'       => null === $r->stock ? null : (float) $r->stock,
			'on_order'    => (int) $r->on_order,
			'daily'       => (float) $r->daily,
			'days_left'   => null === $r->days_left ? null : (int) $r->days_left,
			'lead_days'   => (int) $r->lead_days,
			'status'      => $r->status,
			'abc'         => $r->abc,
			'suggest_qty' => (int) $r->suggest_qty,
			'order_by'    => $r->order_by,
			'stock_value' => (float) $r->stock_value,
		);
	}

	public static function summary() {
		$today = Landed_Util::today();
		$t     = Landed_Data::totals( $today, $today );
		// Same weekday last week, up to the same time of day (a half day isn't compared to a full one).
		$ly    = Landed_Data::totals( Landed_Util::days_ago( 7 ), Landed_Util::days_ago( 7 ), Landed_Util::days_ago( 7 ) . ' ' . wp_date( 'H:i:s' ) );
		$w     = Landed_Data::totals( Landed_Util::days_ago( 6 ), $today );
		$wp    = Landed_Data::totals( Landed_Util::days_ago( 13 ), Landed_Util::days_ago( 7 ) );
		$m     = Landed_Data::totals( Landed_Util::days_ago( 29 ), $today );
		$mp    = Landed_Data::totals( Landed_Util::days_ago( 59 ), Landed_Util::days_ago( 30 ) );
		$s     = Landed_Data::stock_summary();
		$p7    = Landed_Data::period( '7d' );
		$ser   = Landed_Data::series( $p7 );
		$chg   = function ( $a, $b ) {
			return $b > 0 ? round( ( $a / $b ) - 1, 4 ) : null;
		};

		$top = array();
		foreach ( Landed_Data::top_products( Landed_Util::days_ago( 6 ), $today, 5 ) as $r ) {
			$top[] = array( 'name' => $r->name, 'units' => (float) $r->units, 'revenue' => (float) $r->revenue );
		}
		$alerts = array();
		foreach ( Landed_Data::forecast_rows( array( 'status' => array( 'out', 'urgent', 'gap', 'soon' ), 'orderby' => 'revenue', 'limit' => 15 ) ) as $r ) {
			$alerts[] = self::row( $r );
		}

		return rest_ensure_response(
			array(
				'store'      => get_bloginfo( 'name' ),
				'currency'   => Landed_Settings::base_currency(),
				'symbol'     => Landed_Util::symbol(),
				'plan'       => (string) apply_filters( 'landed_plan', 'free' ),
				'generated'  => current_time( 'c' ),
				'updated'    => get_option( 'landed_last_run' ),
				'sales'      => array(
					'today'      => array( 'revenue' => $t['revenue'], 'orders' => $t['orders'], 'change' => $chg( $t['revenue'], $ly['revenue'] ), 'compare' => 'same time last week' ),
					'week'       => array( 'revenue' => $w['revenue'], 'orders' => $w['orders'], 'units' => $w['units'], 'aov' => $w['aov'], 'change' => $chg( $w['revenue'], $wp['revenue'] ) ),
					'month'      => array( 'revenue' => $m['revenue'], 'orders' => $m['orders'], 'units' => $m['units'], 'aov' => $m['aov'], 'change' => $chg( $m['revenue'], $mp['revenue'] ) ),
					'week_daily' => array( 'labels' => $ser['labels'], 'current' => $ser['a'], 'previous' => $ser['b'] ),
				),
				'stock'      => array(
					'value'         => (float) $s->value,
					'units'         => (float) $s->units,
					'out'           => (int) $s->out_n,
					'out_a_class'   => (int) $s->out_a,
					'low'           => (int) $s->low_n,
					'to_reorder'    => (int) $s->suggest_n,
					'reorder_value' => (float) $s->suggest_value,
					'dead_value'    => (float) $s->dead_value,
					'dead_count'    => (int) $s->dead_n,
				),
				'top_products' => $top,
				'alerts'       => $alerts,
				'recent_orders' => array_map(
					function ( $o ) {
						unset( $o['url'] );
						return $o;
					},
					Landed_Data::recent_orders( 8 )
				),
			)
		);
	}

	public static function stock( WP_REST_Request $req ) {
		$status = array_filter( array_map( 'sanitize_key', explode( ',', (string) $req['status'] ) ) );
		$rows   = Landed_Data::forecast_rows(
			array(
				'status'  => $status,
				'search'  => sanitize_text_field( (string) $req['search'] ),
				'orderby' => 'days_left',
				'tracked' => 1,
				'limit'   => min( 200, max( 1, (int) $req['limit'] ) ),
			)
		);
		return rest_ensure_response( array_map( array( __CLASS__, 'row' ), $rows ) );
	}

	public static function recalculate() {
		Landed_Forecast::snapshot_stock();
		$n = Landed_Forecast::run();
		return rest_ensure_response( array( 'ok' => true, 'products' => $n, 'updated' => get_option( 'landed_last_run' ) ) );
	}
}
