<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-product purchasing data (supplier, MOQ, carton, cost) stored in Landed's own table,
 * edited from the WooCommerce product screen.
 */
class Landed_Products {

	public static function init() {
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'simple_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_simple' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete' ) );
	}

	public static function get( $product_id ) {
		global $wpdb;
		$t = Landed_Install::table( 'products' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d', $t, $product_id ) );
		// phpcs:enable
	}

	/** All rows keyed by product_id. */
	public static function map() {
		global $wpdb;
		$t   = Landed_Install::table( 'products' );
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $t ) ) as $r ) {
		// phpcs:enable
			$out[ (int) $r->product_id ] = $r;
		}
		return $out;
	}

	public static function save( $product_id, array $data ) {
		global $wpdb;
		$t        = Landed_Install::table( 'products' );
		$existing = self::get( $product_id );
		$row      = array(
			'supplier_id'      => $existing ? $existing->supplier_id : null,
			'moq'              => $existing ? (int) $existing->moq : 0,
			'carton_qty'       => $existing ? (int) $existing->carton_qty : 1,
			'unit_cost'        => $existing ? $existing->unit_cost : null,
			'duty_pct'         => $existing ? $existing->duty_pct : null,
			'freight_per_unit' => $existing ? $existing->freight_per_unit : null,
			'unit_m3'          => $existing ? $existing->unit_m3 : null,
		);
		foreach ( $data as $k => $v ) {
			if ( array_key_exists( $k, $row ) ) {
				$row[ $k ] = $v;
			}
		}
		$row['supplier_id'] = $row['supplier_id'] ? (int) $row['supplier_id'] : null;
		$row['moq']         = max( 0, (int) $row['moq'] );
		$row['carton_qty']  = max( 1, (int) $row['carton_qty'] );
		$row['updated_at']  = current_time( 'mysql' );

		if ( $existing ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
			$wpdb->update( $t, $row, array( 'product_id' => (int) $product_id ) );
			// phpcs:enable
		} else {
			$row['product_id'] = (int) $product_id;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
			$wpdb->insert( $t, $row );
			// phpcs:enable
		}
	}

	public static function on_delete( $post_id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->delete( Landed_Install::table( 'products' ), array( 'product_id' => (int) $post_id ) );
		// phpcs:enable
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
		$wpdb->delete( Landed_Install::table( 'forecast' ), array( 'product_id' => (int) $post_id ) );
		// phpcs:enable
	}

	/**
	 * True landed cost per unit in store currency.
	 * landed = cost×fx + duty% of (cost×fx) + freight (per unit, or supplier % of cost) + clearing % of cost.
	 * Returns null when no unit cost is known.
	 */
	public static function landed_cost( $prow, $supplier = null ) {
		if ( ! $prow || null === $prow->unit_cost || '' === $prow->unit_cost ) {
			return null;
		}
		$currency = $supplier ? $supplier->currency : Landed_Settings::base_currency();
		$base     = (float) $prow->unit_cost * Landed_Settings::fx( $currency );
		$duty_pct = null !== $prow->duty_pct ? (float) $prow->duty_pct : ( $supplier ? (float) $supplier->duty_pct : 0 );
		$freight  = null !== $prow->freight_per_unit ? (float) $prow->freight_per_unit : ( $supplier ? $base * (float) $supplier->freight_pct / 100 : 0 );
		$clearing = $supplier ? $base * (float) $supplier->clearing_pct / 100 : 0;
		return round( $base + $base * $duty_pct / 100 + $freight + $clearing, 4 );
	}

	/** Breakdown for display. */
	public static function landed_breakdown( $prow, $supplier = null ) {
		if ( ! $prow || null === $prow->unit_cost ) {
			return null;
		}
		$currency = $supplier ? $supplier->currency : Landed_Settings::base_currency();
		$fx       = Landed_Settings::fx( $currency );
		$base     = (float) $prow->unit_cost * $fx;
		$duty_pct = null !== $prow->duty_pct ? (float) $prow->duty_pct : ( $supplier ? (float) $supplier->duty_pct : 0 );
		$freight  = null !== $prow->freight_per_unit ? (float) $prow->freight_per_unit : ( $supplier ? $base * (float) $supplier->freight_pct / 100 : 0 );
		$clearing = $supplier ? $base * (float) $supplier->clearing_pct / 100 : 0;
		return array(
			'currency' => $currency,
			'fx'       => $fx,
			'cost'     => (float) $prow->unit_cost,
			'base'     => $base,
			'duty'     => $base * $duty_pct / 100,
			'freight'  => $freight,
			'clearing' => $clearing,
			'total'    => $base + $base * $duty_pct / 100 + $freight + $clearing,
		);
	}

	/* ---------------------------------------------------------------- Edit screen */

	private static function supplier_options() {
		$opts = array( '' => __( '— None —', 'targt-landed' ) );
		foreach ( Landed_Suppliers::all() as $s ) {
			$opts[ $s->id ] = $s->name . ' (' . $s->currency . ', ' . $s->lead_days . 'd)';
		}
		return $opts;
	}

	public static function simple_fields() {
		global $post;
		$p = self::get( $post->ID );
		echo '<div class="options_group landed-fields"><p class="form-field"><strong style="padding-left:0">' . esc_html__( 'Landed – purchasing', 'targt-landed' ) . '</strong></p>';
		self::render_fields( $p, '', '' );
		echo '</div>';
	}

	public static function variation_fields( $loop, $variation_data, $variation ) {
		$p = self::get( $variation->ID );
		echo '<div class="landed-variation-fields" style="border-top:1px solid #eee;padding-top:8px;margin-top:8px"><p><strong>' . esc_html__( 'Landed – purchasing', 'targt-landed' ) . '</strong></p>';
		self::render_fields( $p, '[' . (int) $loop . ']', 'form-row form-row-first' );
		echo '</div>';
	}

	private static function render_fields( $p, $suffix, $wrap_class ) {
		$v = function ( $k ) use ( $p ) {
			return $p && null !== $p->$k ? $p->$k : '';
		};
		$is_var = '' !== $suffix;
		$field  = function ( $args ) use ( $is_var, $wrap_class ) {
			if ( $is_var ) {
				$args['wrapper_class'] = $wrap_class;
			}
			woocommerce_wp_text_input( $args );
		};

		woocommerce_wp_select(
			array(
				'id'            => 'landed_supplier_id' . $suffix,
				'name'          => 'landed_supplier_id' . $suffix,
				'label'         => __( 'Supplier', 'targt-landed' ),
				'options'       => self::supplier_options(),
				'value'         => $v( 'supplier_id' ),
				'wrapper_class' => $is_var ? 'form-row form-row-full' : '',
			)
		);
		$field(
			array(
				'id'                => 'landed_unit_cost' . $suffix,
				'name'              => 'landed_unit_cost' . $suffix,
				'label'             => __( 'Supplier unit cost (supplier currency)', 'targt-landed' ),
				'value'             => $v( 'unit_cost' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => 'any', 'min' => '0' ),
			)
		);
		$field(
			array(
				'id'                => 'landed_moq' . $suffix,
				'name'              => 'landed_moq' . $suffix,
				'label'             => __( 'Minimum order qty (MOQ)', 'targt-landed' ),
				'value'             => $v( 'moq' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => '1', 'min' => '0' ),
			)
		);
		$field(
			array(
				'id'                => 'landed_carton_qty' . $suffix,
				'name'              => 'landed_carton_qty' . $suffix,
				'label'             => __( 'Units per carton', 'targt-landed' ),
				'value'             => $v( 'carton_qty' ) ? $v( 'carton_qty' ) : 1,
				'type'              => 'number',
				'custom_attributes' => array( 'step' => '1', 'min' => '1' ),
			)
		);
		$field(
			array(
				'id'                => 'landed_duty_pct' . $suffix,
				'name'              => 'landed_duty_pct' . $suffix,
				'label'             => __( 'Duty % (blank = supplier default)', 'targt-landed' ),
				'value'             => $v( 'duty_pct' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => 'any', 'min' => '0' ),
			)
		);
		$field(
			array(
				'id'                => 'landed_freight_per_unit' . $suffix,
				'name'              => 'landed_freight_per_unit' . $suffix,
				'label'             => __( 'Freight per unit, store currency (blank = supplier %)', 'targt-landed' ),
				'value'             => $v( 'freight_per_unit' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => 'any', 'min' => '0' ),
			)
		);
		$field(
			array(
				'id'                => 'landed_unit_m3' . $suffix,
				'name'              => 'landed_unit_m3' . $suffix,
				'label'             => __( 'Volume per unit (m³)', 'targt-landed' ),
				'value'             => $v( 'unit_m3' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => 'any', 'min' => '0' ),
			)
		);
	}

	private static function collect( $source, $i = null ) {
		$get = function ( $k ) use ( $source, $i ) {
			if ( null === $i ) {
				return isset( $source[ $k ] ) && is_scalar( $source[ $k ] ) ? sanitize_text_field( wp_unslash( $source[ $k ] ) ) : '';
			}
			return isset( $source[ $k ][ $i ] ) && is_scalar( $source[ $k ][ $i ] ) ? sanitize_text_field( wp_unslash( $source[ $k ][ $i ] ) ) : '';
		};
		$dec = function ( $k ) use ( $get ) {
			$x = trim( (string) $get( $k ) );
			return '' === $x ? null : max( 0, (float) wc_format_decimal( $x ) );
		};
		return array(
			'supplier_id'      => absint( $get( 'landed_supplier_id' ) ) ? absint( $get( 'landed_supplier_id' ) ) : null,
			'unit_cost'        => $dec( 'landed_unit_cost' ),
			'moq'              => absint( $get( 'landed_moq' ) ),
			'carton_qty'       => max( 1, absint( $get( 'landed_carton_qty' ) ) ),
			'duty_pct'         => $dec( 'landed_duty_pct' ),
			'freight_per_unit' => $dec( 'landed_freight_per_unit' ),
			'unit_m3'          => $dec( 'landed_unit_m3' ),
		);
	}

	/** Saves the Landed fields from the product edit screen (checks WooCommerce's product data nonce). */
	public static function save_simple( $product ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		if ( ! isset( $_POST['landed_supplier_id'] ) ) {
			return;
		}
		// Each field is unslashed and sanitized for its type in collect().
		self::save( $product->get_id(), self::collect( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/** Saves the Landed fields for one variation (checks WooCommerce's variations nonce, or the product data nonce on a full save). */
	public static function save_variation( $variation_id, $i ) {
		$ajax  = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';
		$form  = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		$valid = wp_verify_nonce( $ajax, 'save-variations' ) || wp_verify_nonce( $form, 'woocommerce_save_data' );
		if ( ! $valid || ! current_user_can( 'edit_product', $variation_id ) ) {
			return;
		}
		if ( ! isset( $_POST['landed_supplier_id'][ $i ] ) ) {
			return;
		}
		// Each field is unslashed and sanitized for its type in collect().
		self::save( $variation_id, self::collect( $_POST, $i ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
}
