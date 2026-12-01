<?php
defined( 'ABSPATH' ) || exit;

class Landed_Util {

	public static function symbol() {
		return function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : 'R';
	}

	/** R1 284 560 */
	public static function money( $v, $decimals = 0 ) {
		$v   = (float) $v;
		$neg = $v < 0;
		$s   = number_format( abs( $v ), $decimals, '.', "\u{00A0}" );
		return ( $neg ? '−' : '' ) . self::symbol() . $s;
	}

	/** R1.28m / R214k */
	public static function money_short( $v ) {
		$v = (float) $v;
		$a = abs( $v );
		if ( $a >= 1000000 ) {
			return self::symbol() . rtrim( rtrim( number_format( $v / 1000000, 2, '.', '' ), '0' ), '.' ) . 'm';
		}
		if ( $a >= 10000 ) {
			return self::symbol() . number_format( $v / 1000, 0, '.', '' ) . 'k';
		}
		return self::money( $v );
	}

	public static function num( $v, $decimals = 0 ) {
		return number_format( (float) $v, $decimals, '.', "\u{00A0}" );
	}

	public static function pct( $v, $decimals = 1, $signed = true ) {
		if ( null === $v ) {
			return '–';
		}
		$p = (float) $v * 100;
		$s = number_format( abs( $p ), $decimals );
		if ( ! $signed ) {
			return $s . '%';
		}
		return ( $p > 0 ? '+' : ( $p < 0 ? '−' : '' ) ) . $s . '%';
	}

	/** Today in the site's timezone (Y-m-d). */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	public static function days_ago( $n ) {
		return wp_date( 'Y-m-d', time() - (int) $n * DAY_IN_SECONDS );
	}

	public static function add_days( $date, $n ) {
		$d = new DateTime( $date, wp_timezone() );
		$d->modify( ( $n >= 0 ? '+' : '' ) . (int) $n . ' days' );
		return $d->format( 'Y-m-d' );
	}

	public static function nice_date( $date ) {
		if ( ! $date ) {
			return '–';
		}
		try {
			$d = new DateTime( substr( (string) $date, 0, 10 ), wp_timezone() );
		} catch ( Exception $e ) {
			return '–';
		}
		return $d->format( 'D j M' );
	}

	public static function round_up_to( $qty, $multiple ) {
		$multiple = max( 1, (int) $multiple );
		return (int) ( ceil( $qty / $multiple ) * $multiple );
	}
}
