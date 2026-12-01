<?php
defined( 'ABSPATH' ) || exit;

/**
 * Demand forecast and reorder engine. Runs daily (cron) and on demand, writes landed_forecast.
 *
 * Per SKU (simple product or variation):
 *   daily     = 0.2·avg7 + 0.4·avg30 + 0.4·avg90      (averages use days of history, minus stock-out days)
 *   seasonal  = last year's next-90-days ÷ last year's previous-90-days, clamped 0.5–2.0 (needs ≥ 10 units)
 *   f         = daily × seasonal
 *   cover     = (stock + on order) ÷ f                  (days)
 *   reorder   when cover ≤ lead + safety + buffer
 *   qty       = f × (lead + review + safety) − (stock + on order), rounded up to carton, at least MOQ
 *   order_by  = today + (cover − lead − safety)
 */
class Landed_Forecast {

	/** Snapshot today's stock levels (used for stock-out days and lost sales). */
	public static function snapshot_stock() {
		global $wpdb;
		$log  = Landed_Install::table( 'stock_log' );
		$meta = Landed_Data::t_meta();
		$day  = Landed_Util::today();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (product_id, day, stock)
				 SELECT m.product_id, %s, m.stock_quantity FROM %i m
				 JOIN %i p ON p.ID = m.product_id
				 WHERE m.stock_quantity IS NOT NULL AND p.post_status = 'publish'
				   AND p.post_type IN ('product','product_variation')",
				$log,
				$day,
				$meta,
				$wpdb->posts
			)
		);
		// phpcs:enable
		// Keep 400 days.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $log, Landed_Util::days_ago( 400 ) ) );
		// phpcs:enable
	}

	public static function run() {
		global $wpdb;
		@set_time_limit( 300 ); // phpcs:ignore

		$settings  = Landed_Settings::all();
		$today     = Landed_Util::today();
		$now       = current_time( 'mysql' );
		$suppliers = array();
		foreach ( Landed_Suppliers::all() as $s ) {
			$suppliers[ (int) $s->id ] = $s;
		}
		$pmap = Landed_Products::map();

		$meta   = Landed_Data::t_meta();
		$lookup = Landed_Data::t_lookup();
		$stats  = Landed_Data::t_stats();
		$st     = Landed_Data::statuses();

		/* 1. Product universe: simple products and variations (not variable parents). */
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$products = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID id, p.post_parent parent, p.post_title title, p.post_type type, m.sku, m.stock_quantity stock, m.max_price price
				 FROM %i p
				 JOIN %i m ON m.product_id = p.ID
				 WHERE p.post_status = 'publish' AND p.post_type IN ('product','product_variation')
				   AND NOT EXISTS (SELECT 1 FROM %i c WHERE c.post_parent = p.ID AND c.post_type = 'product_variation')",
				$wpdb->posts,
				$meta,
				$wpdb->posts
			)
		);
		// phpcs:enable
		if ( ! $products ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Landed_Install::table( 'forecast' ) ) );
			// phpcs:enable
			update_option( 'landed_last_run', $now, false );
			return 0;
		}

		/* 2. Sales aggregates per SKU from the last 455 days. */
		$d = function ( $n ) {
			return Landed_Util::days_ago( $n ) . ' 00:00:00';
		};
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$agg_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT IF(l.variation_id > 0, l.variation_id, l.product_id) pid,
					SUM(IF(l.date_created >= %s, l.product_qty, 0)) q7,
					SUM(IF(l.date_created >= %s, l.product_qty, 0)) q30,
					SUM(IF(l.date_created >= %s AND l.date_created < %s, l.product_qty, 0)) q60,
					SUM(IF(l.date_created >= %s, l.product_qty, 0)) q90,
					SUM(IF(l.date_created >= %s, l.product_net_revenue, 0)) rev90,
					SUM(IF(l.date_created >= %s AND l.date_created < %s, l.product_qty, 0)) ly_next,
					SUM(IF(l.date_created >= %s AND l.date_created < %s, l.product_qty, 0)) ly_prev,
					MAX(l.date_created) last_sale,
					MIN(l.date_created) first_sale
				 FROM %i l
				 JOIN %i s ON s.order_id = l.order_id
				 WHERE s.status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ') AND l.date_created >= %s
				 GROUP BY pid',
				array_merge(
					array( $d( 6 ), $d( 29 ), $d( 59 ), $d( 29 ), $d( 89 ), $d( 89 ), $d( 364 ), $d( 274 ), $d( 454 ), $d( 364 ) ),
					array( $lookup, $stats ),
					$st,
					array( $d( 454 ) )
				)
			)
		);
		// phpcs:enable
		$agg = array();
		foreach ( $agg_rows as $r ) {
			$agg[ (int) $r->pid ] = $r;
		}

		// Last sale ever, for products with no sale in the window (dead stock detection).
		// First sale ever, so seasonality is only used with a full year of comparison history.
		$last_ever  = array();
		$first_ever = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT IF(variation_id > 0, variation_id, product_id) pid, MAX(date_created) ls, MIN(date_created) fs FROM %i GROUP BY pid', $lookup ) ) as $r ) {
		// phpcs:enable
			$last_ever[ (int) $r->pid ]  = $r->ls;
			$first_ever[ (int) $r->pid ] = substr( $r->fs, 0, 10 );
		}
		$season_cut = Landed_Util::days_ago( 454 );

		/* 3. Stock on order (open POs). */
		$on_order = array();
		$pos      = Landed_Install::table( 'pos' );
		$items    = Landed_Install::table( 'po_items' );
		$next_eta = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT i.product_id, SUM(GREATEST(i.qty - i.received_qty, 0)) q, MIN(p.eta) eta FROM %i i JOIN %i p ON p.id = i.po_id WHERE p.status IN ('sent','transit') AND i.qty > i.received_qty GROUP BY i.product_id", $items, $pos ) ) as $r ) {
		// phpcs:enable
			$on_order[ (int) $r->product_id ] = (int) $r->q;
			if ( $r->eta ) {
				$next_eta[ (int) $r->product_id ] = $r->eta;
			}
		}

		/* 4. Stock-out days in the last 7 / 30 / 90 days (sales can't happen while out, so those days are left out of the averages). */
		$out_days = array();
		$out_win  = array();
		$log      = Landed_Install::table( 'stock_log' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table; nightly batch job.
		$oq_rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, COUNT(*) n, SUM(day >= %s) n30, SUM(day >= %s) n7 FROM %i WHERE day >= %s AND stock <= 0 GROUP BY product_id',
				Landed_Util::days_ago( 29 ),
				Landed_Util::days_ago( 6 ),
				$log,
				Landed_Util::days_ago( 89 )
			)
		);
		// phpcs:enable
		foreach ( $oq_rows as $r ) {
			$out_days[ (int) $r->product_id ] = (int) $r->n;
			$out_win[ (int) $r->product_id ]  = array( 7 => (int) $r->n7, 30 => (int) $r->n30, 90 => (int) $r->n );
		}

		/* 4b. Seasonality totals per parent product, so all sizes/colours of one product share one seasonal pattern. */
		$parent_of = array();
		foreach ( $products as $p ) {
			$parent_of[ (int) $p->id ] = (int) $p->parent ? (int) $p->parent : (int) $p->id;
		}
		$season_tot = array();
		foreach ( $agg as $pid => $a ) {
			$g = $parent_of[ $pid ] ?? $pid;
			if ( ! isset( $season_tot[ $g ] ) ) {
				$season_tot[ $g ] = array( 0.0, 0.0, null );
			}
			$season_tot[ $g ][0] += max( 0, (float) $a->ly_next );
			$season_tot[ $g ][1] += max( 0, (float) $a->ly_prev );
			$fe                   = $first_ever[ $pid ] ?? null;
			if ( $fe && ( null === $season_tot[ $g ][2] || $fe < $season_tot[ $g ][2] ) ) {
				$season_tot[ $g ][2] = $fe;
			}
		}

		/* 5. Compute. */
		$buffer   = max( 0, (int) $settings['soon_buffer_days'] );
		$dead_cut = Landed_Util::days_ago( max( 30, (int) $settings['dead_days'] ) );
		$rows     = array();

		foreach ( $products as $p ) {
			$id   = (int) $p->id;
			$a    = $agg[ $id ] ?? null;
			$prow = $pmap[ $id ] ?? null;
			$sup  = ( $prow && $prow->supplier_id && isset( $suppliers[ (int) $prow->supplier_id ] ) ) ? $suppliers[ (int) $prow->supplier_id ] : null;

			$L = $sup ? (int) $sup->lead_days : (int) $settings['default_lead_days'];
			$R = $sup ? (int) $sup->review_days : (int) $settings['default_review'];
			$S = $sup ? (int) $sup->safety_days : (int) $settings['default_safety'];

			$q7  = $a ? max( 0, (float) $a->q7 ) : 0;
			$q30 = $a ? max( 0, (float) $a->q30 ) : 0;
			$q60 = $a ? max( 0, (float) $a->q60 ) : 0;
			$q90 = $a ? max( 0, (float) $a->q90 ) : 0;
			$od  = $out_days[ $id ] ?? 0;

			$hist = 90;
			if ( $a && $a->first_sale ) {
				$hist = max( 1, min( 90, (int) floor( ( strtotime( $today ) - strtotime( substr( $a->first_sale, 0, 10 ) ) ) / DAY_IN_SECONDS ) + 1 ) );
			}
			// Blend 7/30/90-day averages over in-stock days only. A window with too few in-stock days
			// tells us nothing about demand, so it's dropped and the other weights scaled up.
			$ow    = $out_win[ $id ] ?? array( 7 => 0, 30 => 0, 90 => 0 );
			$parts = array(
				array( $q7, 7, 0.2, 3 ),
				array( $q30, 30, 0.4, 7 ),
				array( $q90, 90, 0.4, 14 ),
			);
			$wsum  = 0;
			$daily = 0;
			foreach ( $parts as $pt ) {
				$days = min( $pt[1], $hist ) - $ow[ $pt[1] ];
				if ( $days < min( $pt[3], $hist ) ) {
					continue;
				}
				$daily += $pt[2] * ( $pt[0] / max( 1, $days ) );
				$wsum  += $pt[2];
			}
			$daily = $wsum > 0 ? $daily / $wsum : 0;

			$trend = ( $q60 > 0 ) ? ( $q30 / $q60 ) - 1 : null;

			// Seasonality: last year's next 90 days vs the 90 days before, for the whole product (all variations).
			// Low-volume products are pulled towards 1 so a handful of sales can't swing the forecast.
			$seasonal = 1.0;
			$g        = $parent_of[ $id ] ?? $id;
			if ( isset( $season_tot[ $g ] ) && $season_tot[ $g ][1] >= 10 && $season_tot[ $g ][2] && $season_tot[ $g ][2] <= $season_cut ) {
				$raw      = max( 0.5, min( 2.0, $season_tot[ $g ][0] / $season_tot[ $g ][1] ) );
				$weight   = min( 1, $season_tot[ $g ][1] / 40 );
				$seasonal = 1 + ( $raw - 1 ) * $weight;
			}
			$f = $daily * $seasonal;

			$stock = null === $p->stock ? null : (float) $p->stock;
			$oo    = $on_order[ $id ] ?? 0;
			$pos_q = ( null === $stock ? 0 : max( 0, $stock ) ) + $oo;

			$days_left = ( null !== $stock && $f > 0 ) ? (int) floor( max( 0, $stock ) / $f ) : null;
			$cover     = $f > 0 ? $pos_q / $f : null;
			$rop       = $f * ( $L + $S );

			$suggest  = 0;
			$order_by = null;
			if ( null !== $stock && $f > 0 ) {
				$order_by = Landed_Util::add_days( $today, (int) max( 0, floor( $cover - $L - $S ) ) );
				if ( $cover <= $L + $S + $buffer ) {
					$need = $f * ( $L + $R + $S ) - $pos_q;
					if ( $need > 0 ) {
						$carton  = $prow ? max( 1, (int) $prow->carton_qty ) : 1;
						$moq     = $prow ? (int) $prow->moq : 0;
						$suggest = Landed_Util::round_up_to( max( $need, $moq ), $carton );
					}
				}
			}

			if ( null === $stock ) {
				$status = 'untracked';
			} elseif ( $stock <= 0 ) {
				$status = 'out';
			} elseif ( $f <= 0 ) {
				$status = 'nosales';
			} elseif ( $oo > 0 && isset( $next_eta[ $id ] ) && null !== $days_left && Landed_Util::add_days( $today, $days_left ) < $next_eta[ $id ] ) {
				// Stock on order, but what's on the shelf runs out before it arrives.
				$status = 'gap';
			} elseif ( $cover < $L ) {
				$status = 'urgent';
			} elseif ( $cover <= $L + $S + $buffer ) {
				$status = 'soon';
			} elseif ( $cover > 180 ) {
				$status = 'over';
			} else {
				$status = 'ok';
			}

			$last_sale = $a && $a->last_sale ? substr( $a->last_sale, 0, 10 ) : ( isset( $last_ever[ $id ] ) ? substr( $last_ever[ $id ], 0, 10 ) : null );
			$dead      = ( null !== $stock && $stock > 0 && ( ! $last_sale || $last_sale < substr( $dead_cut, 0, 10 ) ) ) ? 1 : 0;

			$unit_landed = Landed_Products::landed_cost( $prow, $sup );
			$price       = null !== $p->price ? (float) $p->price : null;
			$unit_val    = null !== $unit_landed ? $unit_landed : ( $price ?? 0 );
			$value       = ( null !== $stock && $stock > 0 ) ? $stock * $unit_val : 0;

			$rows[ $id ] = array(
				'product_id'    => $id,
				'parent_id'     => (int) $p->parent,
				'name'          => mb_substr( (string) $p->title, 0, 250 ),
				'sku'           => $p->sku ? mb_substr( (string) $p->sku, 0, 100 ) : null,
				'supplier_id'   => $sup ? (int) $sup->id : null,
				'stock'         => $stock,
				'on_order'      => $oo,
				'q7'            => $q7,
				'q30'           => $q30,
				'q90'           => $q90,
				'rev90'         => $a ? max( 0, (float) $a->rev90 ) : 0,
				'daily'         => round( $f, 4 ),
				'trend'         => null === $trend ? null : round( $trend, 4 ),
				'seasonal'      => round( $seasonal, 3 ),
				'days_left'     => $days_left,
				'lead_days'     => $L,
				'reorder_point' => round( $rop, 2 ),
				'suggest_qty'   => $suggest,
				'order_by'      => $order_by,
				'status'        => $status,
				'abc'           => 'C',
				'last_sale'     => $last_sale,
				'unit_landed'   => $unit_landed,
				'price'         => $price,
				'stock_value'   => round( $value, 2 ),
				'dead'          => $dead,
				'out_days'      => $od,
				'updated_at'    => $now,
			);
		}

		/* 6. ABC by 90-day revenue: A = first 80%, B = next 15%, C = rest. */
		$by_rev = array_filter(
			$rows,
			function ( $r ) {
				return $r['rev90'] > 0;
			}
		);
		uasort(
			$by_rev,
			function ( $x, $y ) {
				return $y['rev90'] <=> $x['rev90'];
			}
		);
		$total = array_sum( array_column( $by_rev, 'rev90' ) );
		$cum   = 0;
		foreach ( $by_rev as $id => $r ) {
			$share             = $total > 0 ? $cum / $total : 1;
			$rows[ $id ]['abc'] = $share < 0.80 ? 'A' : ( $share < 0.95 ? 'B' : 'C' );
			$cum              += $r['rev90'];
		}

		/* 7. Write. */
		$t = Landed_Install::table( 'forecast' );
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			self::replace_chunk( $t, $chunk );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', $t, $now ) );
		// phpcs:enable

		update_option( 'landed_last_run', $now, false );
		return count( $rows );
	}

	/** Write one chunk of forecast rows with $wpdb->replace() (prepared by WordPress; NULLs kept). */
	private static function replace_chunk( $table, array $chunk ) {
		global $wpdb;
		foreach ( $chunk as $r ) {
			$formats = array();
			foreach ( $r as $v ) {
				$formats[] = is_int( $v ) ? '%d' : ( is_float( $v ) ? '%f' : '%s' );
			}
			$wpdb->replace( $table, $r, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- write to the plugin's own table; nothing to cache.
		}
	}
}
