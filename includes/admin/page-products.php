<?php
defined( 'ABSPATH' ) || exit;

// View options only (filter, search, sort, page); read through Landed_Admin::q(), which checks capability and nonce.
$landed_abc    = strtoupper( sanitize_key( Landed_Admin::q( 'abc' ) ) );
$landed_search = Landed_Admin::q( 's' );
$landed_sort   = sanitize_key( Landed_Admin::q( 'sort', 'revenue' ) );
$landed_paged  = max( 1, absint( Landed_Admin::q( 'paged', '1' ) ) );
$landed_per_page = 50;
$landed_args     = array_filter( array( 'abc' => $landed_abc, 'search' => $landed_search, 'orderby' => $landed_sort ) );
$landed_total    = Landed_Data::forecast_count( $landed_args );
$landed_rows     = Landed_Data::forecast_rows( array_merge( $landed_args, array( 'limit' => $landed_per_page, 'offset' => ( $landed_paged - 1 ) * $landed_per_page ) ) );
$landed_abcs     = Landed_Data::abc_summary();
$landed_up       = Landed_Data::movers( 'up', 5 );
$landed_down     = Landed_Data::movers( 'down', 5 );
$landed_sum      = Landed_Data::stock_summary();
$landed_n_all    = $landed_abcs['A'][0] + $landed_abcs['B'][0] + $landed_abcs['C'][0];
$landed_tr       = max( 1, $landed_abcs['total_rev'] );
$landed_pa       = $landed_abcs['A'][1] / $landed_tr * 100;
$landed_pb       = $landed_pa + $landed_abcs['B'][1] / $landed_tr * 100;
$landed_dead_d   = (int) Landed_Settings::get( 'dead_days' );

$landed_searchform = '<form method="get" class="landed-search"><input type="hidden" name="page" value="landed-products">' . Landed_Admin::view_nonce_field() .
	( $landed_abc ? '<input type="hidden" name="abc" value="' . esc_attr( $landed_abc ) . '">' : '' ) .
	'<label class="landed-sr" for="landed-ps">' . esc_html__( 'Search products', 'targt-landed' ) . '</label>' .
	'<input id="landed-ps" type="search" name="s" value="' . esc_attr( $landed_search ) . '" placeholder="' . esc_attr__( 'Search name or SKU', 'targt-landed' ) . '">' .
	'<button class="landed-btn" type="submit">' . esc_html__( 'Search', 'targt-landed' ) . '</button></form>';

Landed_Admin::head(
	__( 'Products', 'targt-landed' ),
	sprintf( /* translators: %d */ __( '%d products · last 90 days · margin on landed cost', 'targt-landed' ), $landed_n_all ),
	$landed_searchform
);
?>
<div class="landed-row">
	<div class="landed-card" style="flex:1 1 340px">
		<h2><?php esc_html_e( 'ABC ranking', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Share of 90-day revenue by product class', 'targt-landed' ); ?></div>
		<div style="display:flex;gap:22px;align-items:center;flex-wrap:wrap;margin-top:18px">
			<div class="landed-donut" style="background:conic-gradient(#1E4D8C 0 <?php echo esc_attr( round( $landed_pa, 2 ) ); ?>%,#6E95CC <?php echo esc_attr( round( $landed_pa, 2 ) ); ?>% <?php echo esc_attr( round( $landed_pb, 2 ) ); ?>%,#D9822B <?php echo esc_attr( round( $landed_pb, 2 ) ); ?>% 100%)">
				<div><span><b><?php echo esc_html( Landed_Util::num( $landed_n_all ) ); ?></b><?php esc_html_e( 'SKUs', 'targt-landed' ); ?></span></div>
			</div>
			<div style="display:flex;flex-direction:column;gap:12px;flex:1;min-width:150px">
				<?php
				foreach ( array( 'A' => '#1E4D8C', 'B' => '#6E95CC', 'C' => '#D9822B' ) as $landed_k => $landed_col ) :
					$landed_share = $landed_abcs[ $landed_k ][1] / $landed_tr;
					?>
					<a href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array( 'abc' => $landed_k ) ) ); ?>" style="display:flex;gap:10px;text-decoration:none;color:inherit">
						<span style="width:12px;height:12px;border-radius:3px;background:<?php echo esc_attr( $landed_col ); ?>;margin-top:4px;flex:0 0 auto"></span>
						<span><b><?php echo esc_html( $landed_k . ' · ' . sprintf( /* translators: %d: number of products */ _n( '%d SKU', '%d SKUs', $landed_abcs[ $landed_k ][0], 'targt-landed' ), $landed_abcs[ $landed_k ][0] ) ); ?></b><br>
						<span class="landed-muted"><?php echo esc_html( sprintf( /* translators: %s percent */ __( '%s of revenue', 'targt-landed' ), Landed_Util::pct( $landed_share, 0, false ) ) ); ?></span></span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
	<div class="landed-card" style="flex:1 1 240px">
		<h2><?php esc_html_e( 'Rising', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Last 30 days vs the 30 before', 'targt-landed' ); ?></div>
		<div class="landed-hlist">
			<?php if ( ! $landed_up ) : ?><span class="landed-muted"><?php esc_html_e( 'Nothing rising yet.', 'targt-landed' ); ?></span><?php endif; ?>
			<?php foreach ( $landed_up as $landed_m ) : ?>
				<div class="top"><span><?php echo esc_html( $landed_m->name ); ?></span><span class="landed-up"><?php echo esc_html( Landed_Util::pct( $landed_m->trend, 0 ) ); ?></span></div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="landed-card" style="flex:1 1 240px">
		<h2><?php esc_html_e( 'Declining', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Last 30 days vs the 30 before', 'targt-landed' ); ?></div>
		<div class="landed-hlist">
			<?php if ( ! $landed_down ) : ?><span class="landed-muted"><?php esc_html_e( 'Nothing declining.', 'targt-landed' ); ?></span><?php endif; ?>
			<?php foreach ( $landed_down as $landed_m ) : ?>
				<div class="top"><span><?php echo esc_html( $landed_m->name ); ?></span><span class="landed-down"><?php echo esc_html( Landed_Util::pct( $landed_m->trend, 0 ) ); ?></span></div>
			<?php endforeach; ?>
		</div>
	</div>
	<div class="landed-card tint" style="flex:1 1 240px">
		<h2><?php esc_html_e( 'Dead stock', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php echo esc_html( sprintf( /* translators: %d days */ __( 'No sales in %d+ days', 'targt-landed' ), $landed_dead_d ) ); ?></div>
		<div class="landed-kpi-v" style="margin-top:14px"><?php echo esc_html( Landed_Util::money( $landed_sum->dead_value ) ); ?></div>
		<div class="landed-muted" style="font-size:13px;margin-top:4px"><?php echo esc_html( sprintf( /* translators: %d */ _n( 'tied up in %d product', 'tied up in %d products', (int) $landed_sum->dead_n, 'targt-landed' ), (int) $landed_sum->dead_n ) ); ?></div>
		<p style="font-size:13px;line-height:1.5"><?php esc_html_e( 'Stop reordering these, discount them, or bundle them with A-class lines.', 'targt-landed' ); ?></p>
		<a href="<?php echo esc_url( Landed_Admin::url( 'landed-stock', array( 'f' => 'dead' ) ) ); ?>"><?php esc_html_e( 'View list →', 'targt-landed' ); ?></a>
	</div>
</div>

<div class="landed-card">
	<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
		<h2><?php esc_html_e( 'Product performance', 'targt-landed' ); ?></h2>
		<div class="landed-seg">
			<?php foreach ( array( '' => __( 'All classes', 'targt-landed' ), 'A' => __( 'Class A', 'targt-landed' ), 'B' => __( 'Class B', 'targt-landed' ), 'C' => __( 'Class C', 'targt-landed' ) ) as $landed_k => $landed_l ) : ?>
				<a class="<?php echo $landed_k === $landed_abc ? 'on' : ''; ?>" href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array_filter( array( 'abc' => $landed_k, 's' => $landed_search ) ) ) ); ?>"><?php echo esc_html( $landed_l ); ?></a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php if ( ! $landed_rows ) : ?>
		<div class="landed-empty"><h3><?php esc_html_e( 'No products to show', 'targt-landed' ); ?></h3><?php esc_html_e( 'Click Refresh to run the forecast, or clear your search.', 'targt-landed' ); ?></div>
	<?php else : ?>
	<div class="landed-tablebox">
		<table class="landed-table">
			<thead><tr>
				<th><a href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array_filter( array( 'abc' => $landed_abc, 's' => $landed_search, 'sort' => 'name' ) ) ) ); ?>"><?php esc_html_e( 'Product', 'targt-landed' ); ?></a></th>
				<th><?php esc_html_e( 'Class', 'targt-landed' ); ?></th>
				<th class="r"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array_filter( array( 'abc' => $landed_abc, 's' => $landed_search, 'sort' => 'units' ) ) ) ); ?>"><?php esc_html_e( 'Units 90d', 'targt-landed' ); ?></a></th>
				<th class="r"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array_filter( array( 'abc' => $landed_abc, 's' => $landed_search ) ) ) ); ?>"><?php esc_html_e( 'Revenue 90d', 'targt-landed' ); ?></a></th>
				<th class="r"><?php esc_html_e( 'Price', 'targt-landed' ); ?></th>
				<th class="r"><?php esc_html_e( 'Landed cost', 'targt-landed' ); ?></th>
				<th class="r"><?php esc_html_e( 'Margin', 'targt-landed' ); ?></th>
				<th><a href="<?php echo esc_url( Landed_Admin::url( 'landed-products', array_filter( array( 'abc' => $landed_abc, 's' => $landed_search, 'sort' => 'trend' ) ) ) ); ?>"><?php esc_html_e( 'Trend', 'targt-landed' ); ?></a></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $landed_rows as $landed_r ) :
				$landed_edit   = get_edit_post_link( $landed_r->parent_id ? $landed_r->parent_id : $landed_r->product_id );
				$landed_margin = ( $landed_r->price && null !== $landed_r->unit_landed && (float) $landed_r->price > 0 ) ? ( (float) $landed_r->price - (float) $landed_r->unit_landed ) / (float) $landed_r->price : null;
				?>
				<tr>
					<td><a href="<?php echo esc_url( $landed_edit ); ?>" class="strong" style="color:inherit;text-decoration:none"><?php echo esc_html( $landed_r->name ); ?></a><div class="muted"><?php echo esc_html( $landed_r->sku ? $landed_r->sku : '#' . $landed_r->product_id ); ?></div></td>
					<td><span class="landed-badge cls-<?php echo esc_attr( $landed_r->abc ); ?>"><?php echo esc_html( $landed_r->abc ); ?></span></td>
					<td class="r"><?php echo esc_html( Landed_Util::num( $landed_r->q90 ) ); ?></td>
					<td class="r strong"><?php echo esc_html( Landed_Util::money( $landed_r->rev90 ) ); ?></td>
					<td class="r"><?php echo null !== $landed_r->price ? esc_html( Landed_Util::money( $landed_r->price, 2 ) ) : '–'; ?></td>
					<td class="r"><?php echo null !== $landed_r->unit_landed ? esc_html( Landed_Util::money( $landed_r->unit_landed, 2 ) ) : '<a class="landed-muted" href="' . esc_url( $landed_edit ) . '">' . esc_html__( 'add cost', 'targt-landed' ) . '</a>'; ?></td>
					<td class="r strong"><?php echo null !== $landed_margin ? esc_html( Landed_Util::pct( $landed_margin, 0, false ) ) : '–'; ?></td>
					<td><?php echo null === $landed_r->trend ? '<span class="landed-muted">–</span>' : ( abs( (float) $landed_r->trend ) < 0.05 ? '<span class="landed-muted">' . esc_html__( 'steady', 'targt-landed' ) . '</span>' :'<span class="' . ( $landed_r->trend >= 0 ? 'landed-up' : 'landed-down' ) . '">' . ( $landed_r->trend >= 0 ? '▲ ' : '▼ ' ) . esc_html( Landed_Util::pct( abs( $landed_r->trend ), 0, false ) ) . '</span>' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php Landed_Admin::pager( 'landed-products', $landed_total, $landed_per_page, $landed_paged, array_filter( array( 'abc' => $landed_abc, 's' => $landed_search, 'sort' => $landed_sort ) ) ); ?>
	<?php endif; ?>
</div>
