<?php
defined( 'ABSPATH' ) || exit;

// Which supplier form to show; read through Landed_Admin::q(), which checks capability and nonce.
$landed_edit = sanitize_key( Landed_Admin::q( 'edit' ) );

if ( '' !== $landed_edit ) :
	$landed_s     = 'new' === $landed_edit ? null : Landed_Suppliers::get( absint( $landed_edit ) );
	$landed_v     = function ( $landed_k, $landed_d = '' ) use ( $landed_s ) {
		return $landed_s && isset( $landed_s->$landed_k ) && null !== $landed_s->$landed_k ? $landed_s->$landed_k : $landed_d;
	};
	$landed_base  = Landed_Settings::base_currency();
	Landed_Admin::head( $landed_s ? $landed_s->name : __( 'New supplier', 'targt-landed' ), __( 'Lead time, order cycle and import costs drive every reorder suggestion.', 'targt-landed' ), '<a class="landed-btn" href="' . esc_url( Landed_Admin::url( 'landed-suppliers' ) ) . '">' . esc_html__( '← All suppliers', 'targt-landed' ) . '</a>' );
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="landed-card">
		<input type="hidden" name="action" value="landed_save_supplier">
		<input type="hidden" name="id" value="<?php echo $landed_s ? (int) $landed_s->id : 0; ?>">
		<?php wp_nonce_field( 'landed_save_supplier' ); ?>
		<h2><?php esc_html_e( 'Details', 'targt-landed' ); ?></h2>
		<div class="landed-form">
			<div><label for="sn"><?php esc_html_e( 'Name', 'targt-landed' ); ?> *</label><input id="sn" type="text" name="supplier[name]" value="<?php echo esc_attr( $landed_v( 'name' ) ); ?>" required></div>
			<div><label for="se"><?php esc_html_e( 'Email', 'targt-landed' ); ?></label><input id="se" type="email" name="supplier[email]" value="<?php echo esc_attr( $landed_v( 'email' ) ); ?>"></div>
			<div><label for="sc"><?php esc_html_e( 'Contact person', 'targt-landed' ); ?></label><input id="sc" type="text" name="supplier[contact]" value="<?php echo esc_attr( $landed_v( 'contact' ) ); ?>"></div>
			<div><label for="sp"><?php esc_html_e( 'Phone', 'targt-landed' ); ?></label><input id="sp" type="text" name="supplier[phone]" value="<?php echo esc_attr( $landed_v( 'phone' ) ); ?>"></div>
			<div><label for="scur"><?php esc_html_e( 'Currency you pay in', 'targt-landed' ); ?></label>
				<select id="scur" name="supplier[currency]">
					<?php foreach ( array_unique( array_merge( array( $landed_base ), Landed_Settings::currencies() ) ) as $landed_c ) : ?>
						<option value="<?php echo esc_attr( $landed_c ); ?>" <?php selected( $landed_c, $landed_v( 'currency', $landed_base ) ); ?>><?php echo esc_html( $landed_c ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>

		<h2 style="margin-top:26px"><?php esc_html_e( 'Timing', 'targt-landed' ); ?></h2>
		<div class="landed-form">
			<div><label for="sl"><?php esc_html_e( 'Lead time (days)', 'targt-landed' ); ?></label><input id="sl" type="number" min="0" name="supplier[lead_days]" value="<?php echo esc_attr( $landed_v( 'lead_days', Landed_Settings::get( 'default_lead_days' ) ) ); ?>"><div class="hint"><?php esc_html_e( 'From placing the order to stock on your shelf. China sea freight is often 60–80.', 'targt-landed' ); ?></div></div>
			<div><label for="sr"><?php esc_html_e( 'Order every (days)', 'targt-landed' ); ?></label><input id="sr" type="number" min="1" name="supplier[review_days]" value="<?php echo esc_attr( $landed_v( 'review_days', Landed_Settings::get( 'default_review' ) ) ); ?>"><div class="hint"><?php esc_html_e( 'How often you place orders with them. Each order covers this many days of sales.', 'targt-landed' ); ?></div></div>
			<div><label for="ss"><?php esc_html_e( 'Safety stock (days)', 'targt-landed' ); ?></label><input id="ss" type="number" min="0" name="supplier[safety_days]" value="<?php echo esc_attr( $landed_v( 'safety_days', Landed_Settings::get( 'default_safety' ) ) ); ?>"><div class="hint"><?php esc_html_e( 'Extra cover for delays at port or a sales spike.', 'targt-landed' ); ?></div></div>
		</div>

		<h2 style="margin-top:26px"><?php esc_html_e( 'Landed cost defaults', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Applied to this supplier\'s products unless a product overrides them.', 'targt-landed' ); ?></div>
		<div class="landed-form">
			<div><label for="sd"><?php esc_html_e( 'Import duty %', 'targt-landed' ); ?></label><input id="sd" type="number" min="0" step="any" name="supplier[duty_pct]" value="<?php echo esc_attr( $landed_v( 'duty_pct', 0 ) ); ?>"></div>
			<div><label for="sf"><?php esc_html_e( 'Freight, % of supplier price', 'targt-landed' ); ?></label><input id="sf" type="number" min="0" step="any" name="supplier[freight_pct]" value="<?php echo esc_attr( $landed_v( 'freight_pct', 0 ) ); ?>"></div>
			<div><label for="scl"><?php esc_html_e( 'Clearing & local transport, %', 'targt-landed' ); ?></label><input id="scl" type="number" min="0" step="any" name="supplier[clearing_pct]" value="<?php echo esc_attr( $landed_v( 'clearing_pct', 0 ) ); ?>"></div>
			<?php
			/**
			 * Extra supplier fields (named supplier[...]) from add-ons.
			 *
			 * @param callable $v Returns the current value of a supplier field: $v( 'field', $default ).
			 */
			do_action( 'landed_supplier_fields', $landed_v );
			?>
			<div class="full"><label for="sno"><?php esc_html_e( 'Notes', 'targt-landed' ); ?></label><textarea id="sno" name="supplier[notes]" rows="3"><?php echo esc_textarea( $landed_v( 'notes' ) ); ?></textarea></div>
		</div>
		<div class="landed-actions"><button class="landed-btn primary" type="submit"><?php esc_html_e( 'Save supplier', 'targt-landed' ); ?></button></div>
	</form>

	<?php
	if ( $landed_s ) :
		$landed_plist   = Landed_Suppliers::product_list();
		$landed_snames  = array();
		foreach ( Landed_Suppliers::all() as $landed_o ) {
			$landed_snames[ (int) $landed_o->id ] = $landed_o->name;
		}
		$landed_pcats   = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
		$landed_n_linked = 0;
		foreach ( $landed_plist as $landed_r ) {
			$landed_n_linked += ( (int) $landed_r->supplier_id === (int) $landed_s->id ) ? 1 : 0;
		}
		?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="landed-card" id="products" style="margin-top:16px" data-landed-picker>
		<input type="hidden" name="action" value="landed_link_products">
		<input type="hidden" name="supplier_id" value="<?php echo (int) $landed_s->id; ?>">
		<input type="hidden" name="payload" value="">
		<?php wp_nonce_field( 'landed_link_products' ); ?>
		<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-end">
			<div>
				<h2><?php esc_html_e( 'Products you buy from this supplier', 'targt-landed' ); ?></h2>
				<div class="landed-sub"><?php echo esc_html( sprintf( /* translators: 1 supplier 2 currency */ __( 'Tick each product you order from %1$s. Add their price in %2$s to get landed costs and PO totals. A product can only have one supplier, so ticking it here moves it from its current one.', 'targt-landed' ), $landed_s->name, $landed_s->currency ) ); ?></div>
			</div>
			<div class="landed-muted"><span data-picker-count><?php echo (int) $landed_n_linked; ?></span> <?php esc_html_e( 'ticked', 'targt-landed' ); ?></div>
		</div>
		<div class="landed-search" style="margin-top:14px">
			<input type="search" data-picker-search placeholder="<?php esc_attr_e( 'Search name or SKU', 'targt-landed' ); ?>" aria-label="<?php esc_attr_e( 'Search products', 'targt-landed' ); ?>">
			<select data-picker-cat aria-label="<?php esc_attr_e( 'Category', 'targt-landed' ); ?>">
				<option value=""><?php esc_html_e( 'All categories', 'targt-landed' ); ?></option>
				<?php if ( ! is_wp_error( $landed_pcats ) ) : foreach ( $landed_pcats as $landed_c ) : ?>
					<option value="<?php echo (int) $landed_c->term_id; ?>"><?php echo esc_html( $landed_c->name ); ?></option>
				<?php endforeach; endif; ?>
			</select>
			<select data-picker-show aria-label="<?php esc_attr_e( 'Show', 'targt-landed' ); ?>">
				<option value=""><?php esc_html_e( 'All products', 'targt-landed' ); ?></option>
				<?php $landed_pshow = sanitize_key( Landed_Admin::q( 'show' ) ); ?>
				<option value="this" <?php selected( $landed_pshow, 'this' ); ?>><?php esc_html_e( 'Ticked for this supplier', 'targt-landed' ); ?></option>
				<option value="none" <?php selected( $landed_pshow, 'none' ); ?>><?php esc_html_e( 'No supplier yet', 'targt-landed' ); ?></option>
			</select>
		</div>
		<div class="landed-tablebox" style="max-height:560px;overflow:auto">
			<table class="landed-table">
				<thead><tr>
					<th style="width:34px"><input type="checkbox" data-picker-all aria-label="<?php esc_attr_e( 'Tick all shown', 'targt-landed' ); ?>"></th>
					<th><?php esc_html_e( 'Product', 'targt-landed' ); ?></th>
					<th><?php esc_html_e( 'SKU', 'targt-landed' ); ?></th>
					<th><?php esc_html_e( 'Current supplier', 'targt-landed' ); ?></th>
					<th class="r"><?php echo esc_html( sprintf( /* translators: currency */ __( 'Their price (%s)', 'targt-landed' ), $landed_s->currency ) ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $landed_plist as $landed_r ) :
					$landed_mine  = (int) $landed_r->supplier_id === (int) $landed_s->id;
					$landed_other = ! $landed_mine && $landed_r->supplier_id && isset( $landed_snames[ (int) $landed_r->supplier_id ] ) ? $landed_snames[ (int) $landed_r->supplier_id ] : '';
					?>
					<tr data-pid="<?php echo (int) $landed_r->id; ?>" data-cats="<?php echo esc_attr( implode( ',', $landed_r->cats ) ); ?>" data-text="<?php echo esc_attr( strtolower( $landed_r->name . ' ' . $landed_r->sku ) ); ?>" data-sup="<?php echo $landed_mine ? 'this' : ( $landed_r->supplier_id ? 'other' : 'none' ); ?>">
						<td><input type="checkbox" data-picker-row <?php checked( $landed_mine ); ?> aria-label="<?php echo esc_attr( $landed_r->name ); ?>"></td>
						<td class="strong"><?php echo esc_html( $landed_r->name ); ?></td>
						<td class="landed-muted"><?php echo esc_html( $landed_r->sku ? $landed_r->sku : '–' ); ?></td>
						<td class="landed-muted"><?php echo $landed_mine ? esc_html__( 'This supplier', 'targt-landed' ) : esc_html( $landed_other ? $landed_other : '–' ); ?></td>
						<td class="r"><input type="number" min="0" step="any" data-picker-cost value="<?php echo null !== $landed_r->unit_cost && $landed_mine ? esc_attr( 0 + $landed_r->unit_cost ) : ''; ?>" style="width:110px"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( ! $landed_plist ) : ?><div class="landed-empty"><?php esc_html_e( 'No products in your store yet.', 'targt-landed' ); ?></div><?php endif; ?>
		</div>
		<div class="landed-actions"><button class="landed-btn primary" type="submit"><?php esc_html_e( 'Save products', 'targt-landed' ); ?></button></div>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:14px" onsubmit="return window.confirm('<?php echo esc_js( __( 'Delete this supplier? Products keep their data but lose the supplier link.', 'targt-landed' ) ); ?>');">
		<input type="hidden" name="action" value="landed_delete_supplier">
		<input type="hidden" name="id" value="<?php echo (int) $landed_s->id; ?>">
		<?php wp_nonce_field( 'landed_delete_supplier' ); ?>
		<button class="landed-btn danger" type="submit"><?php esc_html_e( 'Delete supplier', 'targt-landed' ); ?></button>
	</form>
	<?php endif; ?>
	<?php
	return;
endif;

$landed_all    = Landed_Suppliers::all();
$landed_counts = Landed_Suppliers::product_counts();
$landed_cats   = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );

Landed_Admin::head( __( 'Suppliers', 'targt-landed' ), __( 'Who you buy from, how long they take, and what it costs to land their stock', 'targt-landed' ), '<a class="landed-btn primary" href="' . esc_url( Landed_Admin::url( 'landed-suppliers', array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'Add supplier', 'targt-landed' ) . '</a>' );
?>
<div class="landed-row">
	<div class="landed-card wide">
		<?php if ( ! $landed_all ) : ?>
			<div class="landed-empty"><h3><?php esc_html_e( 'No suppliers yet', 'targt-landed' ); ?></h3><?php esc_html_e( 'Add your suppliers, then link products to them here (by category) or on each product\'s Inventory tab.', 'targt-landed' ); ?></div>
		<?php else : ?>
		<div class="landed-tablebox">
			<table class="landed-table">
				<thead><tr><th><?php esc_html_e( 'Supplier', 'targt-landed' ); ?></th><th><?php esc_html_e( 'Currency', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Lead', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Cycle', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Duty / freight / clearing', 'targt-landed' ); ?></th><th class="r"><?php esc_html_e( 'Products', 'targt-landed' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $landed_all as $landed_s ) : ?>
					<tr>
						<td><a class="strong" href="<?php echo esc_url( Landed_Admin::url( 'landed-suppliers', array( 'edit' => $landed_s->id ) ) ); ?>"><?php echo esc_html( $landed_s->name ); ?></a><div class="muted"><?php echo esc_html( $landed_s->email ); ?></div></td>
						<td><?php echo esc_html( $landed_s->currency ); ?>
							<?php if ( $landed_s->currency !== Landed_Settings::base_currency() && ! ( (float) ( ( (array) Landed_Settings::get( 'fx_rates' ) )[ $landed_s->currency ] ?? 0 ) > 0 ) ) : ?>
								<div style="color:#8E2318;font-size:12px"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-settings' ) ); ?>"><?php esc_html_e( 'Set exchange rate', 'targt-landed' ); ?></a> – <?php esc_html_e( 'costs are wrong until you do', 'targt-landed' ); ?></div>
							<?php endif; ?></td>
						<td class="r"><?php echo (int) $landed_s->lead_days; ?>d</td>
						<td class="r"><?php echo (int) $landed_s->review_days; ?>d</td>
						<td class="r landed-muted"><?php echo esc_html( sprintf( '%s%% / %s%% / %s%%', (float) $landed_s->duty_pct, (float) $landed_s->freight_pct, (float) $landed_s->clearing_pct ) ); ?></td>
						<td class="r strong"><a href="<?php echo esc_url( Landed_Admin::url( 'landed-suppliers', array( 'edit' => $landed_s->id ) ) . '#products' ); ?>"><?php echo (int) ( $landed_counts[ (int) $landed_s->id ] ?? 0 ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</div>
	<div class="landed-card side">
		<h2><?php esc_html_e( 'Assign by category', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Quick start when a whole category comes from one supplier. To pick individual products, open a supplier and tick them.', 'targt-landed' ); ?></div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="landed-form" style="grid-template-columns:1fr">
			<input type="hidden" name="action" value="landed_assign_category">
			<?php wp_nonce_field( 'landed_assign_category' ); ?>
			<div><label for="ac"><?php esc_html_e( 'Category', 'targt-landed' ); ?></label>
				<select id="ac" name="term_id" required><option value=""><?php esc_html_e( 'Choose', 'targt-landed' ); ?></option>
					<?php if ( ! is_wp_error( $landed_cats ) ) : foreach ( $landed_cats as $landed_c ) : ?>
						<option value="<?php echo (int) $landed_c->term_id; ?>"><?php echo esc_html( $landed_c->name . ' (' . $landed_c->count . ')' ); ?></option>
					<?php endforeach; endif; ?>
				</select></div>
			<div><label for="as"><?php esc_html_e( 'Supplier', 'targt-landed' ); ?></label>
				<select id="as" name="supplier_id" required><option value=""><?php esc_html_e( 'Choose', 'targt-landed' ); ?></option>
					<?php foreach ( $landed_all as $landed_s ) : ?>
						<option value="<?php echo (int) $landed_s->id; ?>"><?php echo esc_html( $landed_s->name ); ?></option>
					<?php endforeach; ?>
				</select></div>
			<div><button class="landed-btn dark" type="submit" style="width:100%" <?php disabled( ! $landed_all ); ?>><?php esc_html_e( 'Assign', 'targt-landed' ); ?></button></div>
		</form>
	</div>
</div>
