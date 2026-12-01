<?php
defined( 'ABSPATH' ) || exit;

$landed_s     = Landed_Settings::all();
$landed_base  = Landed_Settings::base_currency();
$landed_rates = (array) $landed_s['fx_rates'];
$landed_used  = array();
foreach ( Landed_Suppliers::all() as $landed_sup ) {
	if ( $landed_sup->currency !== $landed_base ) {
		$landed_used[ $landed_sup->currency ] = true;
	}
}
$landed_fx_list = array_unique( array_merge( array_keys( $landed_rates ), array_keys( $landed_used ), array( 'USD', 'EUR', 'GBP', 'CNY' ) ) );
$landed_fx_list = array_values( array_diff( $landed_fx_list, array( $landed_base ) ) );

Landed_Admin::head( __( 'Settings', 'targt-landed' ), __( 'Forecast rules, exchange rates and your data', 'targt-landed' ) );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="landed_save_settings">
	<?php wp_nonce_field( 'landed_save_settings' ); ?>

	<div class="landed-row">
		<div class="landed-card wide">
			<h2><?php esc_html_e( 'Forecast', 'targt-landed' ); ?></h2>
			<div class="landed-form">
				<div class="full"><label><?php esc_html_e( 'Count orders with these statuses as sales', 'targt-landed' ); ?></label>
					<div style="display:flex;flex-wrap:wrap;gap:14px">
					<?php foreach ( wc_get_order_statuses() as $landed_k => $landed_l ) : ?>
						<label style="font-weight:400"><input type="checkbox" name="landed[statuses][]" value="<?php echo esc_attr( $landed_k ); ?>" <?php checked( in_array( $landed_k, (array) $landed_s['statuses'], true ) ); ?>> <?php echo esc_html( $landed_l ); ?></label>
					<?php endforeach; ?>
					</div>
				</div>
				<div><label for="dl"><?php esc_html_e( 'Default lead time (days)', 'targt-landed' ); ?></label><input id="dl" type="number" min="0" name="landed[default_lead_days]" value="<?php echo esc_attr( $landed_s['default_lead_days'] ); ?>"><div class="hint"><?php esc_html_e( 'Used for products without a supplier.', 'targt-landed' ); ?></div></div>
				<div><label for="dr"><?php esc_html_e( 'Default order cycle (days)', 'targt-landed' ); ?></label><input id="dr" type="number" min="1" name="landed[default_review]" value="<?php echo esc_attr( $landed_s['default_review'] ); ?>"></div>
				<div><label for="ds"><?php esc_html_e( 'Default safety stock (days)', 'targt-landed' ); ?></label><input id="ds" type="number" min="0" name="landed[default_safety]" value="<?php echo esc_attr( $landed_s['default_safety'] ); ?>"></div>
				<div><label for="db"><?php esc_html_e( '"Order soon" warning (days before)', 'targt-landed' ); ?></label><input id="db" type="number" min="0" name="landed[soon_buffer_days]" value="<?php echo esc_attr( $landed_s['soon_buffer_days'] ); ?>"></div>
				<div><label for="dd"><?php esc_html_e( 'Dead stock after (days without a sale)', 'targt-landed' ); ?></label><input id="dd" type="number" min="30" name="landed[dead_days]" value="<?php echo esc_attr( $landed_s['dead_days'] ); ?>"></div>
			</div>
		</div>
		<div class="landed-card side">
			<h2><?php esc_html_e( 'Your data', 'targt-landed' ); ?></h2>
			<div class="landed-sub"><?php esc_html_e( 'Suppliers, costs and stock history are kept if you deactivate or delete Landed, so nothing is lost if you reinstall.', 'targt-landed' ); ?></div>
			<div class="landed-form" style="grid-template-columns:1fr">
				<div><label style="font-weight:400"><input type="checkbox" name="landed[delete_on_uninstall]" value="1" <?php checked( ! empty( $landed_s['delete_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete all Landed data when I delete the plugin', 'targt-landed' ); ?></label></div>
			</div>
			<h2 style="margin-top:22px"><?php esc_html_e( 'Privacy', 'targt-landed' ); ?></h2>
			<div class="landed-sub"><?php esc_html_e( 'Landed works only with data inside your own database and does not send anything to outside services.', 'targt-landed' ); ?></div>
		</div>
	</div>

	<div class="landed-card">
		<h2><?php esc_html_e( 'Exchange rates', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php echo esc_html( sprintf( /* translators: base currency */ __( 'How many %s one unit of each currency costs. Used for landed cost.', 'targt-landed' ), $landed_base ) ); ?>
			<?php if ( $landed_s['fx_updated'] ) : ?> · <?php echo esc_html( sprintf( /* translators: date */ __( 'updated %s', 'targt-landed' ), mysql2date( 'j M Y, H:i', $landed_s['fx_updated'] ) ) ); ?><?php endif; ?></div>
		<div class="landed-form">
			<?php foreach ( $landed_fx_list as $landed_c ) : ?>
				<div><label for="fx<?php echo esc_attr( $landed_c ); ?>"><?php echo esc_html( '1 ' . $landed_c . ' = ? ' . $landed_base ); ?></label><input id="fx<?php echo esc_attr( $landed_c ); ?>" type="number" step="any" min="0" name="landed[fx][<?php echo esc_attr( $landed_c ); ?>]" value="<?php echo esc_attr( $landed_rates[ $landed_c ] ?? '' ); ?>"></div>
			<?php endforeach; ?>
			<?php do_action( 'landed_settings_fx_fields', $landed_s ); ?>
		</div>
		<?php Landed_Promo::hint( __( 'Landed Pro can update these exchange rates automatically every day.', 'targt-landed' ) ); ?>
	</div>

	<?php
	/**
	 * Extra settings sections inside the settings form. Fields named landed[...] arrive in the
	 * `landed_save_settings` filter.
	 *
	 * @param array $s Current settings.
	 */
	do_action( 'landed_settings_sections', $landed_s );
	?>

	<div class="landed-actions" style="justify-content:flex-start"><button class="landed-btn primary" type="submit"><?php esc_html_e( 'Save settings', 'targt-landed' ); ?></button></div>
</form>

<div class="landed-row" style="margin-top:16px">
	<div class="landed-card wide">
		<h2><?php esc_html_e( 'Mobile app connection', 'targt-landed' ); ?></h2>
		<div class="landed-sub"><?php esc_html_e( 'The Landed app shows your sales and stock summary on your phone. It connects with a WordPress Application Password, so you never share your real password.', 'targt-landed' ); ?></div>
		<ol style="line-height:1.8;margin-top:12px">
			<li><?php echo wp_kses_post( sprintf( /* translators: link */ __( 'Go to <a href="%s">Users → Profile</a> and scroll to Application Passwords.', 'targt-landed' ), esc_url( admin_url( 'profile.php#application-passwords-section' ) ) ) ); ?></li>
			<li><?php esc_html_e( 'Name it "Landed app" and click Add New. Copy the password shown.', 'targt-landed' ); ?></li>
			<li><?php esc_html_e( 'In the app, enter your store address, your username and that password.', 'targt-landed' ); ?></li>
		</ol>
		<p class="landed-muted"><?php esc_html_e( 'API endpoint:', 'targt-landed' ); ?> <code><?php echo esc_html( rest_url( 'landed/v1/summary' ) ); ?></code></p>
	</div>
	<div class="landed-card side">
		<h2><?php esc_html_e( 'Tools', 'targt-landed' ); ?></h2>
		<div style="display:flex;flex-direction:column;gap:8px;margin-top:12px">
			<?php
			/** Buttons for one-off actions (each add-on renders its own form). */
			do_action( 'landed_settings_tools' );
			?>
		</div>
		<p class="landed-muted"><?php echo esc_html( sprintf( /* translators: version */ __( 'Landed %s', 'targt-landed' ), LANDED_VERSION ) ); ?></p>
	</div>
</div>
