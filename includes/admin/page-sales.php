<?php
defined( 'ABSPATH' ) || exit;

// Period is a view option, read through Landed_Admin::q(), which checks capability and nonce.
$landed_pkey = sanitize_key( Landed_Admin::q( 'p', '30d' ) );
if ( ! in_array( $landed_pkey, array( 'today', '7d', '30d', '90d', 'ytd' ), true ) ) {
	$landed_pkey = '30d';
}
// Chart view: bars or trend (line). Remembered per user; changed only through the nonced landed_sales_view action.
$landed_view = get_user_meta( get_current_user_id(), 'landed_sales_view', true );
$landed_view = 'trend' === $landed_view ? 'trend' : 'bars';
$landed_per = Landed_Data::period( $landed_pkey );
$landed_cur = Landed_Data::totals( $landed_per['from'], $landed_per['to'] );
$landed_cmp = Landed_Data::totals( $landed_per['cmp_from'], $landed_per['cmp_to'], $landed_per['cmp_until'] ?? null );
$landed_is_today = 'today' === $landed_pkey;
$landed_ser = Landed_Data::series( $landed_per );
$landed_top = Landed_Data::top_products( $landed_per['from'], $landed_per['to'], 5 );
$landed_rec = $landed_is_today ? Landed_Data::recent_orders( 50, $landed_per['from'] ) : Landed_Data::recent_orders( 6 );

$landed_seg = '<div class="landed-seg" role="group" aria-label="' . esc_attr__( 'Period', 'targt-landed' ) . '">';
foreach ( array( 'today' => __( 'Today', 'targt-landed' ), '7d' => __( '7 days', 'targt-landed' ), '30d' => __( '30 days', 'targt-landed' ), '90d' => __( '90 days', 'targt-landed' ), 'ytd' => __( 'Year to date', 'targt-landed' ) ) as $landed_k => $landed_l ) {
	$landed_seg .= '<a class="' . ( $landed_k === $landed_pkey ? 'on' : '' ) . '" href="' . esc_url( Landed_Admin::url( 'landed', array( 'p' => $landed_k ) ) ) . '">' . esc_html( $landed_l ) . '</a>';
}
$landed_seg .= '</div>';

Landed_Admin::head(
	__( 'Sales', 'targt-landed' ),
	$landed_is_today
		? sprintf( '%s · %s %s · %s', Landed_Util::nice_date( $landed_per['from'] ), __( 'as at', 'targt-landed' ), wp_date( 'H:i' ), $landed_per['cmp_label'] )
		: sprintf( '%s – %s · %s', Landed_Util::nice_date( $landed_per['from'] ), Landed_Util::nice_date( $landed_per['to'] ), $landed_per['cmp_label'] ),
	$landed_seg
);
?>
<div class="landed-kpis">
	<div class="landed-card dark">
		<div class="landed-kpi-l"><?php esc_html_e( 'Revenue (excl. VAT & shipping)', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::money( $landed_cur['revenue'] ) ); ?></div>
		<div class="landed-kpi-n"><?php echo wp_kses_post( Landed_Admin::change_badge( $landed_cur['revenue'], $landed_cmp['revenue'] ) ); ?> <?php echo esc_html( Landed_Util::money( $landed_cmp['revenue'] ) ); ?></div>
	</div>
	<div class="landed-card">
		<div class="landed-kpi-l"><?php esc_html_e( 'Orders', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::num( $landed_cur['orders'] ) ); ?></div>
		<div class="landed-kpi-n"><?php echo wp_kses_post( Landed_Admin::change_badge( $landed_cur['orders'], $landed_cmp['orders'] ) ); ?> <?php echo esc_html( Landed_Util::num( $landed_cmp['orders'] ) ); ?></div>
	</div>
	<div class="landed-card">
		<div class="landed-kpi-l"><?php esc_html_e( 'Units sold', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::num( $landed_cur['units'] ) ); ?></div>
		<div class="landed-kpi-n"><?php echo wp_kses_post( Landed_Admin::change_badge( $landed_cur['units'], $landed_cmp['units'] ) ); ?> <?php echo esc_html( Landed_Util::num( $landed_cmp['units'] ) ); ?></div>
	</div>
	<div class="landed-card">
		<div class="landed-kpi-l"><?php esc_html_e( 'Average order value', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::money( $landed_cur['aov'] ) ); ?></div>
		<div class="landed-kpi-n"><?php echo wp_kses_post( Landed_Admin::change_badge( $landed_cur['aov'], $landed_cmp['aov'] ) ); ?> <?php echo esc_html( Landed_Util::money( $landed_cmp['aov'] ) ); ?></div>
	</div>
</div>

<div class="landed-row">
	<div class="landed-card wide">
		<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
			<div><h2><?php esc_html_e( 'Revenue', 'targt-landed' ); ?></h2><div class="landed-sub"><?php echo esc_html( 'month' === $landed_per['bucket'] ? sprintf( /* translators: month */ __( 'By month · %s is month to date', 'targt-landed' ), wp_date( 'F' ) ) : ( 'week' === $landed_per['bucket'] ? __( 'By week', 'targt-landed' ) : ( 'hour' === $landed_per['bucket'] ? __( 'By hour', 'targt-landed' ) : __( 'By day', 'targt-landed' ) ) ) ); ?></div></div>
			<div class="landed-chartctl">
				<div class="landed-legend"><span><i style="background:#1E4D8C"></i><?php echo esc_html( 'trend' === $landed_view ? __( 'Actual', 'targt-landed' ) : __( 'This period', 'targt-landed' ) ); ?></span><span><i class="<?php echo 'trend' === $landed_view ? 'dash' : ''; ?>" style="background:#A9C1E3"></i><?php esc_html_e( 'Comparison', 'targt-landed' ); ?></span></div>
				<div class="landed-seg sm" role="group" aria-label="<?php esc_attr_e( 'Chart type', 'targt-landed' ); ?>">
					<a class="<?php echo 'bars' === $landed_view ? 'on' : ''; ?>" href="<?php echo esc_url( Landed_Admin::sales_view_url( 'bars', $landed_pkey ) ); ?>" <?php echo 'bars' === $landed_view ? 'aria-current="true"' : ''; ?>>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="3" y="11" width="4" height="10" rx="1"/><rect x="10" y="5" width="4" height="16" rx="1"/><rect x="17" y="14" width="4" height="7" rx="1"/></svg>
						<?php esc_html_e( 'Bars', 'targt-landed' ); ?>
					</a>
					<a class="<?php echo 'trend' === $landed_view ? 'on' : ''; ?>" href="<?php echo esc_url( Landed_Admin::sales_view_url( 'trend', $landed_pkey ) ); ?>" <?php echo 'trend' === $landed_view ? 'aria-current="true"' : ''; ?>>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8"/></svg>
						<?php esc_html_e( 'Trend', 'targt-landed' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
		if ( 'trend' === $landed_view ) {
			// YTD: only months up to the current one are actuals.
			$landed_cut = 'month' === $landed_per['bucket'] ? (int) substr( $landed_per['to'], 5, 2 ) : ( 'hour' === $landed_per['bucket'] ? (int) wp_date( 'G' ) + 1 : null );
			Landed_Admin::line_chart( $landed_ser['labels'], $landed_ser['a'], $landed_ser['b'], $landed_cut );
		} else {
			Landed_Admin::bar_chart( $landed_ser['labels'], $landed_ser['a'], $landed_ser['b'] );
		}
		?>
	</div>
	<div class="landed-card side">
		<h2><?php esc_html_e( 'Top products', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php echo esc_html( $landed_is_today ? __( 'By revenue, today', 'targt-landed' ) : __( 'By revenue, this period', 'targt-landed' ) ); ?></div>
		<?php if ( ! $landed_top ) : ?>
			<div class="landed-empty"><?php echo esc_html( $landed_is_today ? __( 'No sales today yet.', 'targt-landed' ) : __( 'No sales in this period yet.', 'targt-landed' ) ); ?></div>
		<?php else : ?>
			<div class="landed-hlist">
				<?php
				$landed_tmax = max( 1, (float) $landed_top[0]->revenue );
				foreach ( $landed_top as $landed_t ) :
					?>
					<div>
						<div class="top"><span><?php echo esc_html( $landed_t->name ? $landed_t->name : '#' . $landed_t->product_id ); ?></span><b><?php echo esc_html( Landed_Util::money( $landed_t->revenue ) ); ?></b></div>
						<div class="landed-track"><i style="width:<?php echo esc_attr( max( 2, round( $landed_t->revenue / $landed_tmax * 100 ) ) ); ?>%"></i></div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<p style="margin:18px 0 0"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-products' ) ); ?>"><?php esc_html_e( 'See all products →', 'targt-landed' ); ?></a></p>
	</div>
</div>

<div class="landed-card">
	<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
		<h2><?php echo esc_html( $landed_is_today ? __( "Today's orders", 'targt-landed' ) : __( 'Recent orders', 'targt-landed' ) ); ?></h2>
		<?php
		$landed_orders_url = ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() )
			? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );
		?>
		<a href="<?php echo esc_url( $landed_orders_url ); ?>" class="landed-muted"><?php esc_html_e( 'All orders →', 'targt-landed' ); ?></a>
	</div>
	<?php if ( ! $landed_rec ) : ?>
		<div class="landed-empty"><?php echo esc_html( $landed_is_today ? __( 'No orders today yet.', 'targt-landed' ) : __( 'No orders yet.', 'targt-landed' ) ); ?></div>
	<?php else : ?>
	<div class="landed-tablebox">
		<table class="landed-table">
			<thead><tr><th><?php esc_html_e( 'Order', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Customer', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Items', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Date', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Total', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Status', 'targt-landed' ); ?></th></tr></thead>
			<tbody>
			<?php
			foreach ( $landed_rec as $landed_o ) :
				$landed_cls = in_array( $landed_o['status'], array( 'completed' ), true ) ? 'st-ok' : ( in_array( $landed_o['status'], array( 'on-hold', 'pending' ), true ) ? 'st-soon' : ( in_array( $landed_o['status'], array( 'cancelled', 'failed', 'refunded' ), true ) ? 'st-out' : 'po-sent' ) );
				?>
				<tr>
					<td class="strong"><a href="<?php echo esc_url( $landed_o['url'] ); ?>">#<?php echo esc_html( $landed_o['number'] ); ?></a></td>
					<td><?php echo esc_html( $landed_o['name'] ); ?></td>
					<td class="landed-muted"><?php echo esc_html( sprintf( /* translators: %d: number of items */ _n( '%d item', '%d items', $landed_o['items'], 'targt-landed' ), $landed_o['items'] ) ); ?></td>
					<td class="landed-muted"><?php echo esc_html( $landed_o['date'] ); ?></td>
					<td class="r strong"><?php echo esc_html( Landed_Util::money( $landed_o['total'], 2 ) ); ?></td>
					<td><span class="landed-badge <?php echo esc_attr( $landed_cls ); ?>"><?php echo esc_html( $landed_o['label'] ); ?></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>
<?php
$landed_last = get_option( 'landed_last_run' );
echo '<div class="landed-foot">' . ( $landed_last ? esc_html( sprintf( /* translators: datetime */ __( 'Forecast last updated %s', 'targt-landed' ), mysql2date( 'j M Y, H:i', $landed_last ) ) ) : esc_html__( 'Forecast not run yet – click Refresh.', 'targt-landed' ) ) . '</div>';
