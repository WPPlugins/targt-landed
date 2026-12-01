<?php
defined( 'ABSPATH' ) || exit;

$landed_pro_features = array(
	array(
		__( 'Reorder suggestions', 'targt-landed' ),
		__( 'For each supplier: what to order and how much, rounded to their minimum order and carton size.', 'targt-landed' ),
		'Starter',
	),
	array(
		__( 'Purchase orders', 'targt-landed' ),
		__( 'Turn suggestions into purchase orders. Edit, print or email them to the supplier, then receive the stock in one click.', 'targt-landed' ),
		'Starter',
	),
	array(
		__( 'Weekly digest email', 'targt-landed' ),
		__( 'Every Monday morning: what to reorder, products about to run out, and dead stock.', 'targt-landed' ),
		'Starter',
	),
	array(
		__( 'Container fill planner', 'targt-landed' ),
		__( 'See how full your container or shipment is as you build an order, from each product\'s volume.', 'targt-landed' ),
		'Pro',
	),
	array(
		__( 'Cash flow', 'targt-landed' ),
		__( 'Every supplier payment (deposit, balance, freight, duty, clearing) week by week, against your typical weekly sales.', 'targt-landed' ),
		'Pro',
	),
	array(
		__( 'Live exchange rates', 'targt-landed' ),
		__( 'Exchange rates for landed cost updated automatically every day, plus the average landed cost uplift on your imports.', 'targt-landed' ),
		'Pro',
	),
);

Landed_Admin::head(
	__( 'Landed Pro', 'targt-landed' ),
	__( 'A paid add-on that adds purchasing to Landed. Everything you use today stays free.', 'targt-landed' ),
	'<a class="landed-btn amber" href="' . esc_url( Landed_Promo::URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See plans and pricing', 'targt-landed' ) . '</a>'
);
?>
<div class="landed-kpis landed-pro-grid">
	<?php foreach ( $landed_pro_features as $landed_pf ) : ?>
		<div class="landed-card">
			<h2><?php echo esc_html( $landed_pf[0] ); ?> <span class="landed-plan pro"><?php echo esc_html( $landed_pf[2] ); ?></span></h2>
			<div class="landed-sub"><?php echo esc_html( $landed_pf[1] ); ?></div>
		</div>
	<?php endforeach; ?>
</div>

<div class="landed-row">
	<div class="landed-card wide">
		<h2><?php esc_html_e( 'How to add Landed Pro', 'targt-landed' ); ?></h2>
		<ol style="line-height:1.8;margin-top:12px">
			<li><?php esc_html_e( 'Choose a plan on the TARGT website. Starter covers purchasing; Pro adds the container planner, cash flow and live exchange rates.', 'targt-landed' ); ?></li>
			<li><?php esc_html_e( 'Download the Landed Pro zip from your account and upload it under Plugins → Add New → Upload Plugin.', 'targt-landed' ); ?></li>
			<li><?php esc_html_e( 'Paste your licence key under Landed → Settings.', 'targt-landed' ); ?></li>
		</ol>
		<p class="landed-muted"><?php esc_html_e( 'Your suppliers, costs and forecasts carry straight over. Landed Pro runs alongside this plugin; it does not replace it.', 'targt-landed' ); ?></p>
	</div>
	<div class="landed-card side">
		<h2><?php esc_html_e( 'Plans and pricing', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'Prices, plan details and support are on the TARGT website.', 'targt-landed' ); ?></div>
		<p style="margin-top:14px"><a class="landed-btn amber" href="<?php echo esc_url( Landed_Promo::URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See plans and pricing', 'targt-landed' ); ?></a></p>
		<p class="landed-muted"><?php esc_html_e( 'This page disappears once Landed Pro is active.', 'targt-landed' ); ?></p>
	</div>
</div>
