<?php
defined( 'ABSPATH' ) || exit;

class Landed_Suppliers {

	public static function all() {
		global $wpdb;
		$t = Landed_Install::table( 'suppliers' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', $t ) );
		// phpcs:enable
	}

	public static function get( $id ) {
		global $wpdb;
		$t = Landed_Install::table( 'suppliers' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) );
		// phpcs:enable
	}

	public static function sanitize( array $in ) {
		$cur = strtoupper( sanitize_text_field( $in['currency'] ?? 'ZAR' ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $cur ) ) {
			$cur = Landed_Settings::base_currency();
		}
		$num = function ( $k, $min = 0, $max = 100000 ) use ( $in ) {
			$v = isset( $in[ $k ] ) && '' !== $in[ $k ] ? (float) $in[ $k ] : 0;
			return max( $min, min( $max, $v ) );
		};
		$out = array(
			'name'         => sanitize_text_field( $in['name'] ?? '' ),
			'email'        => sanitize_email( $in['email'] ?? '' ),
			'contact'      => sanitize_text_field( $in['contact'] ?? '' ),
			'phone'        => sanitize_text_field( $in['phone'] ?? '' ),
			'currency'     => $cur,
			'lead_days'    => (int) $num( 'lead_days', 0, 365 ),
			'review_days'  => (int) $num( 'review_days', 1, 365 ),
			'safety_days'  => (int) $num( 'safety_days', 0, 365 ),
			'duty_pct'     => $num( 'duty_pct', 0, 500 ),
			'freight_pct'  => $num( 'freight_pct', 0, 500 ),
			'clearing_pct' => $num( 'clearing_pct', 0, 500 ),
			'container_m3' => isset( $in['container_m3'] ) && '' !== $in['container_m3'] ? $num( 'container_m3', 0, 1000 ) : null,
			'deposit_pct'  => $num( 'deposit_pct', 0, 100 ),
			'balance_days' => isset( $in['balance_days'] ) && '' !== $in['balance_days'] ? (int) $num( 'balance_days', 0, 365 ) : null,
			'notes'        => sanitize_textarea_field( $in['notes'] ?? '' ),
		);
		// Only save the fields the form sent, so fields added by an add-on keep their value when it is inactive.
		$out = array_intersect_key( $out, $in );
		$out['name'] = sanitize_text_field( $in['name'] ?? '' );
		return $out;
	}

	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		$t    = Landed_Install::table( 'suppliers' );
		$data = self::sanitize( $data );
		if ( '' === $data['name'] ) {
			return new WP_Error( 'landed_name', __( 'Supplier name is required.', 'targt-landed' ) );
		}
		if ( $id ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
			$wpdb->update( $t, $data, array( 'id' => (int) $id ) );
			// phpcs:enable
			return (int) $id;
		}
		$data['created_at'] = current_time( 'mysql' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->insert( $t, $data );
		// phpcs:enable
		return (int) $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->delete( Landed_Install::table( 'suppliers' ), array( 'id' => (int) $id ) );
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->update( Landed_Install::table( 'products' ), array( 'supplier_id' => null ), array( 'supplier_id' => (int) $id ) );
		// phpcs:enable
	}

	/** Assign every product (and its variations) in a category to a supplier. Returns count. */
	public static function assign_category( $supplier_id, $term_id ) {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => (int) $term_id,
					),
				),
			)
		);
		$count = 0;
		foreach ( $ids as $pid ) {
			$targets = array( $pid );
			$kids    = get_posts(
				array(
					'post_type'      => 'product_variation',
					'post_parent'    => $pid,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'post_status'    => array( 'publish', 'private' ),
				)
			);
			if ( $kids ) {
				$targets = array_merge( $targets, $kids );
			}
			foreach ( $targets as $t ) {
				Landed_Products::save( $t, array( 'supplier_id' => (int) $supplier_id ) );
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Every sellable item (simple products and variations, not variable parents) for the supplier product picker.
	 *
	 * @return array of objects: id, name, sku, cats (term ids), supplier_id, unit_cost
	 */
	public static function product_list() {
		global $wpdb;
		$lp   = Landed_Install::table( 'products' );
		$meta = $wpdb->prefix . 'wc_product_meta_lookup';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID id, p.post_parent parent, p.post_title name, m.sku, lp.supplier_id, lp.unit_cost
				 FROM %i p
				 LEFT JOIN %i m ON m.product_id = p.ID
				 LEFT JOIN %i lp ON lp.product_id = p.ID
				 WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ('publish','private','draft')
				   AND NOT EXISTS (SELECT 1 FROM %i c WHERE c.post_parent = p.ID AND c.post_type = 'product_variation')
				 ORDER BY p.post_title ASC",
				$wpdb->posts,
				$meta,
				$lp,
				$wpdb->posts
			)
		);
		// phpcs:enable
		// Categories for every product in one query (fast with thousands of products).
		$cats = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT tr.object_id, tt.term_id FROM %i tr JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s', $wpdb->term_relationships, $wpdb->term_taxonomy, 'product_cat' ) ) as $c ) {
		// phpcs:enable
			$cats[ (int) $c->object_id ][] = (int) $c->term_id;
		}
		foreach ( $rows as $r ) {
			$r->cats = $cats[ (int) ( $r->parent ? $r->parent : $r->id ) ] ?? array();
		}
		return $rows;
	}

	/**
	 * @param int   $supplier_id
	 * @param int[] $shown   product ids that were on the form
	 * @param int[] $linked  product ids that were ticked
	 * @param array $costs   [ product_id => supplier price ] ('' = leave as is)
	 * @return int number of products now linked to this supplier
	 */
	public static function link_products( $supplier_id, array $shown, array $linked, array $costs ) {
		$linked = array_flip( $linked );
		$map    = Landed_Products::map();
		$count  = 0;
		foreach ( array_unique( $shown ) as $pid ) {
			if ( ! $pid ) {
				continue;
			}
			$cur  = $map[ $pid ] ?? null;
			$cost = isset( $costs[ $pid ] ) ? trim( (string) $costs[ $pid ] ) : '';
			if ( isset( $linked[ $pid ] ) ) {
				$data = array( 'supplier_id' => (int) $supplier_id );
				if ( '' !== $cost ) {
					$data['unit_cost'] = max( 0, (float) wc_format_decimal( $cost ) );
				}
				Landed_Products::save( $pid, $data );
				$count++;
			} elseif ( $cur && (int) $cur->supplier_id === (int) $supplier_id ) {
				Landed_Products::save( $pid, array( 'supplier_id' => null ) );
			}
		}
		return $count;
	}

	public static function product_counts() {
		global $wpdb;
		$t    = Landed_Install::table( 'products' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT supplier_id, COUNT(*) n FROM %i WHERE supplier_id IS NOT NULL GROUP BY supplier_id', $t ) );
		// phpcs:enable
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r->supplier_id ] = (int) $r->n;
		}
		return $out;
	}
}
