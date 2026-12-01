<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, shared layout, and form handlers. Page bodies live in includes/admin/.
 */
class Landed_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Admin screens: slug => array( menu label, absolute path of the page template ).
	 * Add-ons can add screens with the `landed_admin_pages` filter.
	 */
	public static function pages() {
		static $pages = null;
		if ( null === $pages ) {
			$dir   = LANDED_DIR . 'includes/admin/';
			$pages = (array) apply_filters(
				'landed_admin_pages',
				array(
					'landed'           => array( __( 'Sales', 'targt-landed' ), $dir . 'page-sales.php' ),
					'landed-products'  => array( __( 'Products', 'targt-landed' ), $dir . 'page-products.php' ),
					'landed-stock'     => array( __( 'Stock', 'targt-landed' ), $dir . 'page-stock.php' ),
					'landed-suppliers' => array( __( 'Suppliers', 'targt-landed' ), $dir . 'page-suppliers.php' ),
					'landed-settings'  => array( __( 'Settings', 'targt-landed' ), $dir . 'page-settings.php' ),
				)
			);
		}
		return $pages;
	}

	/** Whether an admin screen is registered (some come from add-ons). */
	public static function has_page( $slug ) {
		return isset( self::pages()[ $slug ] );
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LANDED_FILE ), array( __CLASS__, 'action_links' ) );

		$actions = array( 'recalc', 'save_supplier', 'delete_supplier', 'assign_category', 'link_products', 'save_settings', 'sales_view' );
		foreach ( $actions as $a ) {
			add_action( 'admin_post_landed_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=landed' ) ) . '">' . esc_html__( 'Dashboard', 'targt-landed' ) . '</a>' );
		return $links;
	}

	/** Hook suffixes of the Landed admin screens, set in menu(). */
	private static $hooks = array();

	public static function menu() {
		// WordPress only recolours admin menu SVG icons supplied as a base64 data URI.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M4 2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2.5 3v10h7.5v-2.2H8.7V5z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		self::$hooks[] = add_menu_page( __( 'Landed', 'targt-landed' ), __( 'Landed', 'targt-landed' ), self::CAP, 'landed', array( __CLASS__, 'render' ), $icon, 56 );
		foreach ( self::pages() as $slug => $p ) {
			self::$hooks[] = add_submenu_page( 'landed', $p[0] . ' – Landed', $p[0], self::CAP, $slug, array( __CLASS__, 'render' ) );
		}
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array_filter( self::$hooks ), true ) ) {
			return;
		}
		wp_enqueue_style( 'landed-admin', LANDED_URL . 'assets/admin.css', array(), LANDED_VERSION );
		wp_enqueue_script( 'landed-admin', LANDED_URL . 'assets/admin.js', array(), LANDED_VERSION, true );
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'targt-landed' ) );
		}
		global $plugin_page; // Set by WordPress to the current admin screen's slug.
		$page = is_string( $plugin_page ) ? $plugin_page : 'landed';
		$map  = self::pages();
		if ( ! isset( $map[ $page ] ) ) {
			$page = 'landed';
		}
		$file = $map[ $page ][1];

		echo '<div class="landed-wrap">';
		self::topbar( $page );
		self::flash();
		if ( is_readable( $file ) ) {
			include $file;
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------ Layout helpers */

	/**
	 * Link to a Landed screen. Links that carry view options (filters, search, paging) also carry a
	 * `_landed` nonce, and the screens only read those options through q() when the nonce is valid.
	 */
	public static function url( $page, array $args = array() ) {
		if ( $args ) {
			$args['_landed'] = wp_create_nonce( 'landed_view' );
		}
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/** Hidden nonce field for GET forms (search boxes) on Landed screens. */
	public static function view_nonce_field() {
		return '<input type="hidden" name="_landed" value="' . esc_attr( wp_create_nonce( 'landed_view' ) ) . '">';
	}

	/**
	 * A view option from the query string (filter, search, page number), sanitized as text.
	 * Returns $default unless the user can manage Landed and the `_landed` nonce is valid.
	 * View options only change what is displayed; they never change stored data.
	 */
	public static function q( $k, $default = '' ) {
		if ( ! isset( $_GET[ $k ], $_GET['_landed'] ) || ! current_user_can( self::CAP ) ) {
			return $default;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_landed'] ) ), 'landed_view' ) ) {
			return $default;
		}
		return is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $default;
	}

	private static function topbar( $active ) {
		/** Optional plan label shown next to the logo (used by add-ons). */
		$plan = (string) apply_filters( 'landed_plan_label', '' );
		?>
		<div class="landed-top">
			<div class="landed-brand">
				<svg width="28" height="28" viewBox="0 0 28 28" aria-hidden="true"><rect width="28" height="28" rx="8" fill="#17201C"/><path d="M8 7v14h12" stroke="#E9A24A" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
				<?php esc_html_e( 'Landed', 'targt-landed' ); ?>
				<?php if ( '' !== $plan ) : ?><span class="landed-plan pro"><?php echo esc_html( $plan ); ?></span><?php endif; ?>
			</div>
			<div class="landed-seg">
				<?php do_action( 'landed_topbar_actions', $active ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="landed-inline">
					<input type="hidden" name="action" value="landed_recalc">
					<input type="hidden" name="back" value="<?php echo esc_attr( $active ); ?>">
					<?php wp_nonce_field( 'landed_recalc' ); ?>
					<button class="landed-btn" type="submit" title="<?php esc_attr_e( 'Recalculate forecasts now', 'targt-landed' ); ?>">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.6-6.4M21 4v5h-5"/></svg>
						<?php esc_html_e( 'Refresh', 'targt-landed' ); ?>
					</button>
				</form>
			</div>
		</div>
		<nav class="landed-nav" aria-label="<?php esc_attr_e( 'Landed sections', 'targt-landed' ); ?>">
			<?php foreach ( self::pages() as $slug => $p ) : ?>
				<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="<?php echo $slug === $active ? 'on' : ''; ?>" <?php echo $slug === $active ? 'aria-current="page"' : ''; ?>>
					<?php echo esc_html( $p[0] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
		$h = Landed_Data::health();
		if ( ! $h['ok'] && 'not_imported' === $h['reason'] ) {
			echo '<div class="landed-notice warn"><strong>' . esc_html__( 'WooCommerce Analytics has no data yet.', 'targt-landed' ) . '</strong> ' .
				esc_html__( 'Landed reads sales from WooCommerce Analytics. Import your historical orders once and the dashboards will fill in.', 'targt-landed' ) .
				' <a href="' . esc_url( admin_url( 'admin.php?page=wc-admin&path=/analytics/settings' ) ) . '">' . esc_html__( 'Import historical data', 'targt-landed' ) . '</a></div>';
		} elseif ( ! $h['ok'] && 'missing' === $h['reason'] ) {
			echo '<div class="landed-notice err">' . esc_html__( 'WooCommerce Analytics tables are missing. Make sure WooCommerce is up to date and Analytics is enabled (WooCommerce → Settings → Advanced → Features).', 'targt-landed' ) . '</div>';
		}
	}

	/** Show (once) the message stored by back() for the current user. */
	private static function flash() {
		$key   = 'landed_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( $key );
		if ( ! empty( $flash['msg'] ) ) {
			echo '<div class="landed-notice ok" role="status">' . esc_html( $flash['msg'] ) . '</div>';
		}
		if ( ! empty( $flash['err'] ) ) {
			echo '<div class="landed-notice err" role="alert">' . esc_html( $flash['err'] ) . '</div>';
		}
	}

	public static function head( $title, $sub = '', $right = '' ) {
		echo '<div class="landed-head"><div><h1>' . esc_html( $title ) . '</h1>';
		if ( $sub ) {
			echo '<div class="landed-sub">' . esc_html( $sub ) . '</div>';
		}
		echo '</div>';
		if ( $right ) {
			echo wp_kses( $right, self::header_html() );
		}
		echo '</div>';
	}

	/** Tags allowed in the right-hand part of a screen header (links, the period switcher and search forms). */
	private static function header_html() {
		$attrs = array(
			'class'      => true,
			'id'         => true,
			'href'       => true,
			'role'       => true,
			'aria-label' => true,
		);
		return array(
			'a'      => array_merge(
				$attrs,
				array(
					'target' => true,
					'rel'    => true,
				)
			),
			'div'    => $attrs,
			'span'   => $attrs,
			'form'   => array(
				'method' => true,
				'action' => true,
				'class'  => true,
			),
			'label'  => array(
				'for'   => true,
				'class' => true,
			),
			'input'  => array(
				'type'        => true,
				'name'        => true,
				'value'       => true,
				'id'          => true,
				'placeholder' => true,
				'class'       => true,
			),
			'button' => array(
				'type'  => true,
				'class' => true,
			),
		);
	}

	public static function change_badge( $cur, $prev, $dark = false ) {
		if ( $prev <= 0 ) {
			return '<span class="landed-badge">' . esc_html__( 'new', 'targt-landed' ) . '</span>';
		}
		$c = ( $cur / $prev ) - 1;
		return '<span class="landed-badge ' . ( $c >= 0 ? 'up' : 'down' ) . '">' . esc_html( Landed_Util::pct( $c ) ) . '</span>';
	}

	public static function status_label( $s ) {
		$l = array(
			'out'       => __( 'Out of stock', 'targt-landed' ),
			'urgent'    => __( 'Order now', 'targt-landed' ),
			'soon'      => __( 'Order soon', 'targt-landed' ),
			'gap'       => __( 'Runs out before delivery', 'targt-landed' ),
			'ok'        => __( 'Healthy', 'targt-landed' ),
			'over'      => __( 'Overstock', 'targt-landed' ),
			'nosales'   => __( 'No sales', 'targt-landed' ),
			'untracked' => __( 'Not tracked', 'targt-landed' ),
		);
		return $l[ $s ] ?? $s;
	}

	/** Grouped bar chart (current vs comparison). */
	public static function bar_chart( array $labels, array $a, array $b ) {
		$n   = count( $labels );
		$max = max( 1, max( $a ? max( $a ) : 0, $b ? max( $b ) : 0 ) );
		// Nice axis max.
		$mag  = pow( 10, floor( log10( $max ) ) );
		$nice = ceil( $max / $mag * 2 ) / 2 * $mag;
		$cols = 'grid-template-columns:repeat(' . (int) $n . ',minmax(0,1fr))';
		$skip = $n > 12 ? (int) ceil( $n / 7 ) : 1;
		?>
		<div class="landed-chart" role="img" aria-label="<?php esc_attr_e( 'Revenue chart', 'targt-landed' ); ?>">
			<div class="landed-yax" aria-hidden="true">
				<?php for ( $i = 4; $i >= 0; $i-- ) : ?>
					<span><?php echo esc_html( Landed_Util::money_short( $nice * $i / 4 ) ); ?></span>
				<?php endfor; ?>
			</div>
			<div class="landed-bars" style="<?php echo esc_attr( $cols ); ?>">
				<?php for ( $i = 0; $i < $n; $i++ ) : ?>
					<div class="g" title="<?php echo esc_attr( $labels[ $i ] . ': ' . Landed_Util::money( $a[ $i ] ) . ' / ' . Landed_Util::money( $b[ $i ] ) ); ?>">
						<span class="b" style="height:<?php echo esc_attr( round( $b[ $i ] / $nice * 100, 2 ) ); ?>%"></span>
						<span class="a" style="height:<?php echo esc_attr( round( $a[ $i ] / $nice * 100, 2 ) ); ?>%"></span>
					</div>
				<?php endfor; ?>
			</div>
		</div>
		<div class="landed-xax" style="<?php echo esc_attr( $cols ); ?>" aria-hidden="true">
			<?php for ( $i = 0; $i < $n; $i++ ) : ?>
				<span><?php echo 0 === $i % $skip ? esc_html( $labels[ $i ] ) : ''; ?></span>
			<?php endfor; ?>
		</div>
		<?php
	}

	/**
	 * Line chart of actuals (current vs comparison).
	 *
	 * @param int|null $cut Number of points in $a that are real actuals (later points are future and not drawn).
	 */
	public static function line_chart( array $labels, array $a, array $b, $cut = null ) {
		$n   = count( $labels );
		$cut = null === $cut ? $n : max( 0, min( $n, (int) $cut ) );
		if ( $n < 1 ) {
			return;
		}
		$av   = array_slice( $a, 0, $cut );
		$max  = max( 1, max( $av ? max( $av ) : 0, $b ? max( $b ) : 0 ) );
		$mag  = pow( 10, floor( log10( $max ) ) );
		$nice = ceil( $max / $mag * 2 ) / 2 * $mag;
		$cols = 'grid-template-columns:repeat(' . (int) $n . ',minmax(0,1fr))';
		$skip = $n > 12 ? (int) ceil( $n / 7 ) : 1;
		$x    = function ( $i ) use ( $n ) {
			return round( ( $i + 0.5 ) / $n * 1000, 2 );
		};
		$y    = function ( $v ) use ( $nice ) {
			return round( 220 - ( $v / $nice * 220 ), 2 );
		};
		$pb = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$pb[] = $x( $i ) . ',' . $y( $b[ $i ] ?? 0 );
		}
		$pa = array();
		for ( $i = 0; $i < $cut; $i++ ) {
			$pa[] = $x( $i ) . ',' . $y( $a[ $i ] );
		}
		$area = $pa ? 'M' . $x( 0 ) . ',220 L' . implode( ' L', $pa ) . ' L' . $x( $cut - 1 ) . ',220 Z' : '';
		?>
		<div class="landed-chart" role="img" aria-label="<?php esc_attr_e( 'Revenue trend chart', 'targt-landed' ); ?>">
			<div class="landed-yax" aria-hidden="true">
				<?php for ( $i = 4; $i >= 0; $i-- ) : ?>
					<span><?php echo esc_html( Landed_Util::money_short( $nice * $i / 4 ) ); ?></span>
				<?php endfor; ?>
			</div>
			<div class="landed-line">
				<svg viewBox="0 0 1000 220" preserveAspectRatio="none" aria-hidden="true" focusable="false">
					<?php for ( $i = 1; $i < 4; $i++ ) : ?>
						<line x1="0" x2="1000" y1="<?php echo esc_attr( 220 * $i / 4 ); ?>" y2="<?php echo esc_attr( 220 * $i / 4 ); ?>" class="grid"/>
					<?php endfor; ?>
					<polyline points="<?php echo esc_attr( implode( ' ', $pb ) ); ?>" class="cmp"/>
					<?php if ( $area ) : ?>
						<path d="<?php echo esc_attr( $area ); ?>" class="area"/>
						<polyline points="<?php echo esc_attr( implode( ' ', $pa ) ); ?>" class="act"/>
					<?php endif; ?>
				</svg>
				<div class="landed-pts" style="<?php echo esc_attr( $cols ); ?>">
					<?php for ( $i = 0; $i < $n; $i++ ) : ?>
						<div title="<?php echo esc_attr( $labels[ $i ] . ': ' . ( $i < $cut ? Landed_Util::money( $a[ $i ] ) : '–' ) . ' / ' . Landed_Util::money( $b[ $i ] ?? 0 ) ); ?>">
							<?php if ( $i < $cut && $n <= 45 ) : ?>
								<i style="bottom:<?php echo esc_attr( round( $a[ $i ] / $nice * 100, 2 ) ); ?>%"></i>
							<?php endif; ?>
						</div>
					<?php endfor; ?>
				</div>
			</div>
		</div>
		<div class="landed-xax line" style="<?php echo esc_attr( $cols ); ?>" aria-hidden="true">
			<?php for ( $i = 0; $i < $n; $i++ ) : ?>
				<span><?php echo 0 === $i % $skip ? esc_html( $labels[ $i ] ) : ''; ?></span>
			<?php endfor; ?>
		</div>
		<?php
	}

	public static function pager( $page_slug, $total, $per, $current, array $args ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages <= 1 ) {
			return;
		}
		echo '<div class="landed-pager">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			if ( $pages > 12 && $i > 2 && $i < $pages - 1 && abs( $i - $current ) > 2 ) {
				if ( 3 === $i || $pages - 2 === $i ) {
					echo '<span class="landed-muted" style="padding:10px 4px">…</span>';
				}
				continue;
			}
			$url = self::url( $page_slug, array_merge( $args, array( 'paged' => $i ) ) );
			echo '<a class="landed-btn' . ( $i === $current ? ' dark' : '' ) . '" href="' . esc_url( $url ) . '">' . (int) $i . '</a>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------ Handlers */

	/** Capability + nonce check for admin-post handlers (also used by add-ons). */
	public static function guard( $nonce ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'targt-landed' ), 403 );
		}
		check_admin_referer( $nonce );
		self::$verified = true;
	}

	/** Set by guard() once capability and nonce are checked; the POST readers below return nothing until then. */
	private static $verified = false;

	/** Redirect back to a Landed screen with an optional message or error. */
	public static function back( $page, array $args = array(), $msg = '', $err = '' ) {
		if ( $msg || $err ) {
			set_transient( 'landed_flash_' . get_current_user_id(), array( 'msg' => (string) $msg, 'err' => (string) $err ), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/*
	 * POST readers. Every handler calls guard() (capability + nonce) before reading
	 * any of these, and each reader sanitizes the value as soon as it is read.
	 */

	/** Single-line text field from POST. */
	public static function post_text( $k, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		return self::$verified && isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : $default;
	}

	/** Multi-line text field from POST. */
	public static function post_textarea( $k, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		return self::$verified && isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : $default;
	}

	/** Key / slug from POST. */
	public static function post_key( $k, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		return self::$verified && isset( $_POST[ $k ] ) ? sanitize_key( wp_unslash( $_POST[ $k ] ) ) : $default;
	}

	/** Non-negative integer from POST. */
	public static function post_int( $k, $default = 0 ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		return self::$verified && isset( $_POST[ $k ] ) ? absint( wp_unslash( $_POST[ $k ] ) ) : absint( $default );
	}

	/** Email address from POST. */
	public static function post_email( $k, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		return self::$verified && isset( $_POST[ $k ] ) ? sanitize_email( wp_unslash( $_POST[ $k ] ) ) : $default;
	}

	/** Whether a POST field is present. */
	public static function post_has( $k ) {
		return self::$verified && isset( $_POST[ $k ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; nonce verified in guard().
	}

	/**
	 * Array field from POST, sanitized recursively (keys with sanitize_key, values with
	 * sanitize_textarea_field). Callers then apply the stricter type each field needs.
	 */
	public static function post_array( $k ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard() before any handler reads input.
		if ( ! self::$verified || ! isset( $_POST[ $k ] ) || ! is_array( $_POST[ $k ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized recursively by sanitize_deep().
		return self::sanitize_deep( wp_unslash( $_POST[ $k ] ) );
	}

	/** JSON-encoded POST field, decoded and sanitized recursively. */
	public static function post_json( $k ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON string; decoded and sanitized recursively by sanitize_deep().
		$raw  = self::$verified && isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : '';
		$data = json_decode( $raw, true );
		return is_array( $data ) ? self::sanitize_deep( $data ) : null;
	}

	/** Recursively sanitize an array of submitted values. */
	public static function sanitize_deep( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $v ) {
				$key         = is_int( $key ) ? $key : sanitize_key( $key );
				$out[ $key ] = self::sanitize_deep( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return sanitize_textarea_field( (string) $value );
	}

	/** Nonced link that switches the Sales chart style. */
	public static function sales_view_url( $view, $period ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'landed_sales_view',
					'v'      => $view,
					'p'      => $period,
				),
				admin_url( 'admin-post.php' )
			),
			'landed_sales_view'
		);
	}

	/** Remember the Sales chart style (bars or trend line) for the current user. */
	public static function handle_sales_view() {
		self::guard( 'landed_sales_view' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- capability and nonce checked in guard() above.
		$view   = isset( $_GET['v'] ) ? sanitize_key( wp_unslash( $_GET['v'] ) ) : '';
		$period = isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '30d';
		// phpcs:enable
		if ( in_array( $view, array( 'bars', 'trend' ), true ) ) {
			update_user_meta( get_current_user_id(), 'landed_sales_view', $view );
		}
		self::back( 'landed', in_array( $period, array( 'today', '7d', '30d', '90d', 'ytd' ), true ) ? array( 'p' => $period ) : array() );
	}

	public static function handle_recalc() {
		self::guard( 'landed_recalc' );
		Landed_Forecast::snapshot_stock();
		$n    = Landed_Forecast::run();
		$back = self::post_key( 'back', 'landed' );
		if ( ! isset( self::pages()[ $back ] ) ) {
			$back = 'landed';
		}
		/* translators: %d products */
		self::back( $back, array(), sprintf( __( 'Forecast updated for %d products.', 'targt-landed' ), $n ) );
	}

	public static function handle_save_supplier() {
		self::guard( 'landed_save_supplier' );
		$id  = self::post_int( 'id' );
		$res = Landed_Suppliers::save( self::post_array( 'supplier' ), $id );
		if ( is_wp_error( $res ) ) {
			self::back( 'landed-suppliers', $id ? array( 'edit' => $id ) : array( 'edit' => 'new' ), '', $res->get_error_message() );
		}
		Landed_Forecast::run();
		if ( ! $id ) {
			// New supplier: go straight to picking their products.
			self::back( 'landed-suppliers', array( 'edit' => (int) $res ), __( 'Supplier saved. Now tick the products you buy from them, below.', 'targt-landed' ) );
		}
		self::back( 'landed-suppliers', array(), __( 'Supplier saved.', 'targt-landed' ) );
	}

	/** Link the ticked products to a supplier (and unlink untick ones), with optional supplier prices. */
	public static function handle_link_products() {
		self::guard( 'landed_link_products' );
		$sid = self::post_int( 'supplier_id' );
		if ( ! Landed_Suppliers::get( $sid ) ) {
			self::back( 'landed-suppliers', array(), '', __( 'Supplier not found.', 'targt-landed' ) );
		}
		// The form sends one JSON field (stores with hundreds of products would hit PHP's max_input_vars otherwise).
		$data = self::post_json( 'payload' );
		if ( ! is_array( $data ) ) {
			self::back( 'landed-suppliers', array( 'edit' => $sid ), '', __( 'Nothing was saved. Please try again.', 'targt-landed' ) );
		}
		$costs = array();
		foreach ( (array) ( $data['cost'] ?? array() ) as $k => $c ) {
			$costs[ absint( $k ) ] = sanitize_text_field( (string) $c );
		}
		$n = Landed_Suppliers::link_products( $sid, array_map( 'absint', (array) ( $data['shown'] ?? array() ) ), array_map( 'absint', (array) ( $data['linked'] ?? array() ) ), $costs );
		Landed_Forecast::run();
		/* translators: %d products */
		self::back( 'landed-suppliers', array( 'edit' => $sid ), sprintf( _n( '%d product linked to this supplier.', '%d products linked to this supplier.', $n, 'targt-landed' ), $n ) );
	}

	public static function handle_delete_supplier() {
		self::guard( 'landed_delete_supplier' );
		Landed_Suppliers::delete( self::post_int( 'id' ) );
		Landed_Forecast::run();
		self::back( 'landed-suppliers', array(), __( 'Supplier deleted.', 'targt-landed' ) );
	}

	public static function handle_assign_category() {
		self::guard( 'landed_assign_category' );
		$sid  = self::post_int( 'supplier_id' );
		$term = self::post_int( 'term_id' );
		if ( ! $sid || ! $term ) {
			self::back( 'landed-suppliers', array(), '', __( 'Choose a supplier and a category.', 'targt-landed' ) );
		}
		$n = Landed_Suppliers::assign_category( $sid, $term );
		Landed_Forecast::run();
		/* translators: %d products */
		self::back( 'landed-suppliers', array(), sprintf( __( '%d products assigned.', 'targt-landed' ), $n ) );
	}

	public static function handle_save_settings() {
		self::guard( 'landed_save_settings' );
		$in       = self::post_array( 'landed' );
		$statuses = array_values( array_intersect( array_map( 'sanitize_text_field', (array) ( $in['statuses'] ?? array() ) ), array_keys( wc_get_order_statuses() ) ) );
		$rates    = array();
		foreach ( (array) ( $in['fx'] ?? array() ) as $c => $r ) {
			$c = strtoupper( sanitize_key( $c ) );
			if ( preg_match( '/^[A-Z]{3}$/', $c ) && (float) $r > 0 ) {
				$rates[ $c ] = (float) $r;
			}
		}
		$values = array(
			'statuses'          => $statuses ? $statuses : array( 'wc-completed', 'wc-processing' ),
			'default_lead_days' => max( 0, absint( $in['default_lead_days'] ?? 14 ) ),
			'default_review'    => max( 1, absint( $in['default_review'] ?? 30 ) ),
			'default_safety'    => absint( $in['default_safety'] ?? 7 ),
			'dead_days'         => max( 30, absint( $in['dead_days'] ?? 120 ) ),
			'soon_buffer_days'  => absint( $in['soon_buffer_days'] ?? 14 ),
			'fx_rates'          => $rates,
			'delete_on_uninstall' => empty( $in['delete_on_uninstall'] ) ? 0 : 1,
		);
		/**
		 * Filters the settings before they are saved. Add-ons sanitize and add their own fields from $in.
		 *
		 * @param array $values Sanitized values about to be saved.
		 * @param array $in     Submitted `landed[...]` fields, already sanitized as text (sanitize_deep()). Apply the stricter type each field needs.
		 */
		$values = (array) apply_filters( 'landed_save_settings', $values, $in );
		Landed_Settings::update( $values );
		do_action( 'landed_settings_saved', $values );
		Landed_Forecast::run();
		self::back( 'landed-settings', array(), __( 'Settings saved.', 'targt-landed' ) );
	}
}
