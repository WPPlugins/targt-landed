<?php
defined( 'ABSPATH' ) || exit;

// View options only (filter, search, page); read through Landed_Admin::q(), which checks capability and nonce.
$landed_f      = sanitize_key( Landed_Admin::q( 'f' ) );
$landed_search = Landed_Admin::q( 's' );
$landed_paged  = max( 1, absint( Landed_Admin::q( 'paged', '1' ) ) );
$landed_per_page = 50;
$landed_sum      = Landed_Data::stock_summary();

$landed_filters = array(
	''       => __( 'All tracked', 'targt-landed' ),
	'risk'   => __( 'At risk', 'targt-landed' ),
	'out'    => __( 'Out of stock', 'targt-landed' ),
	'over'   => __( 'Overstock', 'targt-landed' ),
	'dead'   => __( 'Dead stock', 'targt-landed' ),
);
$landed_args = array( 'tracked' => 1, 'search' => $landed_search, 'orderby' => 'days_left' );
if ( 'risk' === $landed_f ) {
	$landed_args['status'] = array( 'urgent', 'soon', 'gap' );
} elseif ( 'out' === $landed_f ) {
	$landed_args['status']  = array( 'out' );
	$landed_args['orderby'] = 'revenue';
} elseif ( 'over' === $landed_f ) {
	$landed_args['status']  = array( 'over' );
	$landed_args['orderby'] = 'value';
} elseif ( 'dead' === $landed_f ) {
	$landed_args['dead']    = 1;
	$landed_args['orderby'] = 'value';
}
$landed_total = Landed_Data::forecast_count( $landed_args );
$landed_rows  = Landed_Data::forecast_rows( array_merge( $landed_args, array( 'limit' => $landed_per_page, 'offset' => ( $landed_paged - 1 ) * $landed_per_page ) ) );

// Days-of-stock chart: top sellers that are tracked and selling.
$landed_dos  = Landed_Data::forecast_rows( array( 'tracked' => 1, 'status' => array( 'out', 'urgent', 'gap', 'soon', 'ok', 'over' ), 'orderby' => 'revenue', 'limit' => 10 ) );
$landed_risk = Landed_Data::forecast_rows( array( 'tracked' => 1, 'status' => array( 'out', 'urgent', 'gap' ), 'orderby' => 'revenue', 'limit' => 5 ) );
$landed_cap  = 90;
foreach ( $landed_dos as $landed_d ) {
	$landed_cap = max( $landed_cap, (int) $landed_d->lead_days + 14 );
}
$landed_cap = min( 180, $landed_cap );

$landed_searchform = '<form method="get" class="landed-search"><input type="hidden" name="page" value="landed-stock">' . Landed_Admin::view_nonce_field() .
	( $landed_f ? '<input type="hidden" name="f" value="' . esc_attr( $landed_f ) . '">' : '' ) .
	'<label class="landed-sr" for="landed-ss">' . esc_html__( 'Search stock', 'targt-landed' ) . '</label>' .
	'<input id="landed-ss" type="search" name="s" value="' . esc_attr( $landed_search ) . '" placeholder="' . esc_attr__( 'Search name or SKU', 'targt-landed' ) . '">' .
	'<button class="landed-btn" type="submit">' . esc_html__( 'Search', 'targt-landed' ) . '</button></form>';

Landed_Admin::head( __( 'Stock', 'targt-landed' ), __( 'Valued at landed cost where set, otherwise at selling price', 'targt-landed' ), $landed_searchform );
?>
<div class="landed-kpis">
	<div class="landed-card">
		<div class="landed-kpi-l"><?php esc_html_e( 'Stock value', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::money_short( $landed_sum->value ) ); ?></div>
		<div class="landed-kpi-n"><?php echo esc_html( sprintf( /* translators: %s units */ __( '%s units on hand', 'targt-landed' ), Landed_Util::num( $landed_sum->units ) ) ); ?>
			<?php if ( (int) $landed_sum->uncosted > 0 ) : ?><span class="landed-badge st-soon"><?php echo esc_html( sprintf( /* translators: %d */ __( '%d at selling price', 'targt-landed' ), (int) $landed_sum->uncosted ) ); ?></span><?php endif; ?></div>
	</div>
	<a class="landed-card bad" style="text-decoration:none" href="<?php echo esc_url( Landed_Admin::url( 'landed-stock', array( 'f' => 'out' ) ) ); ?>">
		<div class="landed-kpi-l" style="color:#8E2318"><?php esc_html_e( 'Out of stock', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( sprintf( /* translators: %d: number of products */ _n( '%d SKU', '%d SKUs', (int) $landed_sum->out_n, 'targt-landed' ), (int) $landed_sum->out_n ) ); ?></div>
		<div class="landed-kpi-n"><?php echo esc_html( sprintf( /* translators: %d */ __( '%d are A-class', 'targt-landed' ), (int) $landed_sum->out_a ) ); ?></div>
	</a>
	<a class="landed-card warn" style="text-decoration:none" href="<?php echo esc_url( Landed_Admin::url( 'landed-stock', array( 'f' => 'risk' ) ) ); ?>">
		<div class="landed-kpi-l" style="color:#7A410C"><?php esc_html_e( 'Below reorder point', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( sprintf( /* translators: %d: number of products */ _n( '%d SKU', '%d SKUs', (int) $landed_sum->low_n, 'targt-landed' ), (int) $landed_sum->low_n ) ); ?></div>
		<div class="landed-kpi-n"><?php esc_html_e( 'Order within lead time', 'targt-landed' ); ?></div>
	</a>
	<a class="landed-card" style="text-decoration:none" href="<?php echo esc_url( Landed_Admin::url( 'landed-stock', array( 'f' => 'over' ) ) ); ?>">
		<div class="landed-kpi-l"><?php esc_html_e( 'Overstock', 'targt-landed' ); ?></div>
		<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::money_short( $landed_sum->over_value ) ); ?></div>
		<div class="landed-kpi-n"><?php esc_html_e( 'More than 180 days of cover', 'targt-landed' ); ?></div>
	</a>
</div>

<?php
if ( (int) $landed_sum->low_n + (int) $landed_sum->out_n > 0 ) {
	Landed_Promo::hint( __( 'Landed Pro turns products that need ordering into purchase orders per supplier, rounded to minimum order and carton size.', 'targt-landed' ) );
}
?>

<div class="landed-row">
	<div class="landed-card wide">
		<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
			<div><h2><?php esc_html_e( 'Days of stock left', 'targt-landed' ); ?></h2><div class="landed-sub"><?php esc_html_e( 'Top sellers at current sales rate · black line = supplier lead time', 'targt-landed' ); ?></div></div>
			<div class="landed-legend"><span><i style="background:#B3261E"></i><?php esc_html_e( 'Under lead time', 'targt-landed' ); ?></span><span><i style="background:#D9822B"></i><?php esc_html_e( 'Order soon', 'targt-landed' ); ?></span><span><i style="background:#1E4D8C"></i><?php esc_html_e( 'Healthy', 'targt-landed' ); ?></span></div>
		</div>
		<?php if ( ! $landed_dos ) : ?>
			<div class="landed-empty"><?php esc_html_e( 'No tracked products with sales yet. Turn on "Manage stock" for your products in WooCommerce.', 'targt-landed' ); ?></div>
		<?php else : ?>
		<div class="landed-dos">
			<?php
			foreach ( $landed_dos as $landed_d ) :
				$landed_dl  = null === $landed_d->days_left ? 0 : (int) $landed_d->days_left;
				$landed_col = in_array( $landed_d->status, array( 'out', 'urgent', 'gap' ), true ) ? '#B3261E' : ( 'soon' === $landed_d->status ? '#D9822B' : '#1E4D8C' );
				?>
				<div class="r" title="<?php echo esc_attr( sprintf( /* translators: 1 stock 2 per day */ __( '%1$s in stock · sells %2$s a month', 'targt-landed' ), Landed_Util::num( $landed_d->stock ), Landed_Util::num( $landed_d->daily * 30, 0 ) ) ); ?>">
					<div><div class="n"><?php echo esc_html( $landed_d->name ); ?></div><div class="landed-muted"><?php echo esc_html( sprintf( /* translators: %d */ __( '%d-day lead', 'targt-landed' ), $landed_d->lead_days ) ); ?></div></div>
					<div class="bar"><i style="background:<?php echo esc_attr( $landed_col ); ?>;width:<?php echo esc_attr( min( 100, $landed_dl / $landed_cap * 100 ) ); ?>%"></i><u style="left:<?php echo esc_attr( min( 100, $landed_d->lead_days / $landed_cap * 100 ) ); ?>%"></u></div>
					<div class="strong" style="text-align:right"><?php echo esc_html( $landed_dl >= 999 ? '999+' : $landed_dl . 'd' ); ?></div>
				</div>
			<?php endforeach; ?>
			<div class="r landed-muted" aria-hidden="true"><div></div><div style="display:flex;justify-content:space-between"><span>0</span><span><?php echo (int) round( $landed_cap / 2 ); ?></span><span><?php echo (int) $landed_cap; ?>+ <?php esc_html_e( 'days', 'targt-landed' ); ?></span></div><div></div></div>
		</div>
		<?php endif; ?>
	</div>
	<div class="side" style="display:flex;flex-direction:column;gap:14px">
		<div class="landed-card">
			<h2><?php esc_html_e( 'Stockout risk', 'targt-landed' ); ?></h2>
			<div class="landed-sub"><?php esc_html_e( 'Runs out before a new delivery could land', 'targt-landed' ); ?></div>
			<div style="display:flex;flex-direction:column;gap:10px;margin-top:14px">
				<?php if ( ! $landed_risk ) : ?><span class="landed-muted"><?php esc_html_e( 'Nothing at risk right now.', 'targt-landed' ); ?></span><?php endif; ?>
				<?php foreach ( $landed_risk as $landed_r ) : ?>
					<div class="landed-alert">
						<b><?php echo esc_html( $landed_r->name ); ?></b>
						<span style="font-size:13px"><?php
						if ( 'out' === $landed_r->status ) {
							echo esc_html( $landed_r->on_order > 0 ? __( 'Out of stock. More is on order.', 'targt-landed' ) : sprintf( /* translators: %d lead */ __( 'Out of stock. %d-day lead time.', 'targt-landed' ), $landed_r->lead_days ) );
						} elseif ( 'gap' === $landed_r->status ) {
							echo esc_html( sprintf( /* translators: %d days left */ __( '%d days left · runs out before your open order arrives.', 'targt-landed' ), $landed_r->days_left ) );
						} else {
							echo esc_html( sprintf( /* translators: 1 days left 2 lead */ __( '%1$d days left · supplier needs %2$d.', 'targt-landed' ), $landed_r->days_left, $landed_r->lead_days ) );
						}
						?></span>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( Landed_Admin::has_page( 'landed-purchasing' ) ) : ?>
				<p style="margin:14px 0 0"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-purchasing' ) ); ?>"><?php esc_html_e( 'Plan reorders →', 'targt-landed' ); ?></a></p>
			<?php endif; ?>
		</div>
		<div class="landed-card dark">
			<div class="landed-kpi-l"><?php esc_html_e( 'Estimated lost sales from stockouts', 'targt-landed' ); ?></div>
			<div class="landed-kpi-v"><?php echo esc_html( Landed_Util::money( $landed_sum->lost ) ); ?></div>
			<div class="landed-kpi-n" style="line-height:1.5"><?php esc_html_e( 'Last 90 days: days out of stock × normal daily sales × price. Builds up from the day Landed was installed.', 'targt-landed' ); ?></div>
		</div>
	</div>
</div>

<div class="landed-card">
	<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
		<h2><?php esc_html_e( 'Stock levels', 'targt-landed' ); ?></h2>
		<div class="landed-seg">
			<?php foreach ( $landed_filters as $landed_k => $landed_l ) : ?>
				<a class="<?php echo $landed_k === $landed_f ? 'on' : ''; ?>" href="<?php echo esc_url( Landed_Admin::url( 'landed-stock', array_filter( array( 'f' => $landed_k, 's' => $landed_search ) ) ) ); ?>"><?php echo esc_html( $landed_l ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php if ( ! $landed_rows ) : ?>
		<div class="landed-empty"><?php esc_html_e( 'Nothing here.', 'targt-landed' ); ?></div>
	<?php else : ?>
	<div class="landed-tablebox">
		<table class="landed-table">
			<thead><tr><th><?php esc_html_e( 'Product', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'In stock', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'On order', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Sells / month', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Days left', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Lead', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Status', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Order by', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Value', 'targt-landed' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $landed_rows as $landed_r ) : ?>
				<tr>
					<td><span class="strong"><?php echo esc_html( $landed_r->name ); ?></span><div class="muted"><?php echo esc_html( $landed_r->sku ? $landed_r->sku : '#' . $landed_r->product_id ); ?><?php echo $landed_r->dead ? ' · ' . esc_html__( 'no recent sales', 'targt-landed' ) : ''; ?></div></td>
					<td class="r strong"><?php echo esc_html( Landed_Util::num( $landed_r->stock ) ); ?></td>
					<td class="r"><?php echo $landed_r->on_order ? esc_html( Landed_Util::num( $landed_r->on_order ) ) : '–'; ?></td>
					<td class="r"><?php $landed_pm = (float) $landed_r->daily * 30; echo esc_html( Landed_Util::num( $landed_pm, $landed_pm < 10 ? 1 : 0 ) ); ?></td>
					<td class="r"><?php echo null === $landed_r->days_left ? '–' : esc_html( (int) $landed_r->days_left ); ?></td>
					<td class="r landed-muted"><?php echo esc_html( (int) $landed_r->lead_days ); ?>d</td>
					<td><span class="landed-badge st-<?php echo esc_attr( $landed_r->status ); ?>"><?php echo esc_html( Landed_Admin::status_label( $landed_r->status ) ); ?></span></td>
					<td><?php echo $landed_r->suggest_qty ? esc_html( Landed_Util::nice_date( $landed_r->order_by ) ) : '<span class="landed-muted">–</span>'; ?></td>
					<td class="r"><?php echo esc_html( Landed_Util::money( $landed_r->stock_value ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php Landed_Admin::pager( 'landed-stock', $landed_total, $landed_per_page, $landed_paged, array_filter( array( 'f' => $landed_f, 's' => $landed_search ) ) ); ?>
	<?php endif; ?>
</div>
