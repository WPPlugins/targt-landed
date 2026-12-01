<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tells free users about the separate, paid Landed Pro add-on: a "Get Pro" link on the Plugins
 * screen, a Landed Pro screen inside the Landed menu, and short hints on the Stock and Settings
 * screens. Nothing here limits a free feature, shows a site-wide notice or contacts a server.
 * All of it is hidden while Landed Pro is active.
 */
class Landed_Promo {

	const URL = 'https://targtsales.com/landed/#pricing';

	/** Whether the Landed Pro add-on is active (it defines LANDED_PRO_VERSION when it loads). */
	public static function pro_active() {
		return defined( 'LANDED_PRO_VERSION' );
	}

	public static function init() {
		if ( self::pro_active() ) {
			return;
		}
		add_filter( 'landed_admin_pages', array( __CLASS__, 'page' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( LANDED_FILE ), array( __CLASS__, 'action_link' ), 20 );
	}

	/** Adds the Landed Pro screen as the last item of the Landed menu. */
	public static function page( $pages ) {
		$pages['landed-pro'] = array( __( 'Landed Pro', 'targt-landed' ), LANDED_DIR . 'includes/admin/page-pro.php' );
		return $pages;
	}

	/** "Get Pro" link on the Plugins screen, after Dashboard / Deactivate. */
	public static function action_link( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=landed-pro' ) ) . '" style="font-weight:600">' . esc_html__( 'Get Pro', 'targt-landed' ) . '</a>';
		return $links;
	}

	/**
	 * One-line hint on a Landed screen. Prints nothing while Landed Pro is active.
	 *
	 * @param string $text Plain text of the hint.
	 */
	public static function hint( $text ) {
		if ( self::pro_active() ) {
			return;
		}
		echo '<div class="landed-strip landed-pro-hint"><span class="landed-plan pro">PRO</span><span class="grow">' . esc_html( $text ) . '</span>' .
			'<a href="' . esc_url( admin_url( 'admin.php?page=landed-pro' ) ) . '">' . esc_html__( 'See what Landed Pro adds', 'targt-landed' ) . '</a></div>';
	}
}
