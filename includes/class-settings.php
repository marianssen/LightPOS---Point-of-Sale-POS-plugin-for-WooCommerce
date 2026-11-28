<?php
/**
 * Admin settings.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and admin screen.
 */
class Minimal_POS_Settings {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	private string $option_name = 'minimal_pos_settings';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', [ $this, 'register_customer_meta_field_strings' ], 20 );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_menu', [ $this, 'register_admin_page' ] );
		add_action( 'admin_bar_menu', [ $this, 'register_admin_bar_link' ], 90 );
	}

	/**
	 * Get defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function get_defaults(): array {
		return [
			'enabled'                => 'yes',
			'slug'                   => 'pos',
			'products_per_page'      => 50,
			'default_stock_status'   => 'instock',
			'visible_product_filters' => [ 'stock_status', 'language', 'category', 'brand', 'tag', 'location', 'sort' ],
			'brand_taxonomy'         => 'product_brand',
			'search_meta_keys'       => [ '_sku' ],
			'currency_adapter'       => 'auto',
			'default_currency'       => get_woocommerce_currency(),
			'allow_currency_switch'  => 'yes',
			'guest_checkout'         => 'yes',
				'disabled_languages'     => [],
				'payment_methods'        => [ 'cash', 'card_terminal', 'bank_transfer', 'other' ],
			'payment_statuses'       => [
				'cash'          => Minimal_POS_Order_Service::STATUS_COMPLETED,
				'card_terminal' => Minimal_POS_Order_Service::STATUS_COMPLETED,
				'bank_transfer' => Minimal_POS_Order_Service::STATUS_COMPLETED,
				'other'         => Minimal_POS_Order_Service::STATUS_COMPLETED,
			],
			'receipt_printing'       => 'no',
			'receipt_email_attachment' => 'no',
			'invoice_sending'        => 'yes',
			'qr_payments_enabled'   => 'no',
			'qr_czk_account'        => '',
			'qr_iban'               => '',
			'qr_swift'              => '',
			'receipt_logo_url'       => '',
			'receipt_contact_details'=> '',
			'customer_meta_fields'   => $this->get_default_customer_meta_fields(),
		];
	}

	/**
	 * Get all settings.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		$settings = get_option( $this->option_name, [] );

		if ( ! is_array( $settings ) ) {
			$settings = [];
		}

		return wp_parse_args( $settings, $this->get_defaults() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public function get( string $key ) {
		$settings = $this->all();

		return $settings[ $key ] ?? null;
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'minimal_pos_settings_group',
			$this->option_name,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => $this->get_defaults(),
			]
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array<string,mixed> $settings Raw values.
	 * @return array<string,mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$current  = $this->all();
		$defaults = $this->get_defaults();
		$has_qr_enabled = array_key_exists( 'qr_payments_enabled', $settings );
		$has_czk_account = array_key_exists( 'qr_czk_account', $settings );
		$has_iban        = array_key_exists( 'qr_iban', $settings );
		$has_swift       = array_key_exists( 'qr_swift', $settings );

		$sanitized = [
			'enabled'               => ! empty( $settings['enabled'] ) ? 'yes' : 'no',
			'slug'                  => sanitize_title( $settings['slug'] ?? $defaults['slug'] ),
			'products_per_page'     => max( 50, min( 100, absint( $settings['products_per_page'] ?? $defaults['products_per_page'] ) ) ),
			'default_stock_status'  => in_array( $settings['default_stock_status'] ?? '', [ 'instock', 'outofstock', 'all' ], true ) ? $settings['default_stock_status'] : $defaults['default_stock_status'],
			'visible_product_filters' => array_values(
				array_intersect(
					[ 'stock_status', 'language', 'category', 'brand', 'tag', 'location', 'sort' ],
					array_map( 'sanitize_key', (array) ( $settings['visible_product_filters'] ?? [] ) )
				)
			),
			'brand_taxonomy'        => sanitize_key( $settings['brand_taxonomy'] ?? $defaults['brand_taxonomy'] ),
			'search_meta_keys'      => $this->sanitize_meta_keys( $settings['search_meta_keys'] ?? [] ),
			'currency_adapter'      => in_array( $settings['currency_adapter'] ?? '', [ 'auto', 'default', 'curcy', 'fox' ], true ) ? $settings['currency_adapter'] : 'auto',
			'default_currency'      => strtoupper( sanitize_text_field( $settings['default_currency'] ?? $defaults['default_currency'] ) ),
			'allow_currency_switch' => ! empty( $settings['allow_currency_switch'] ) ? 'yes' : 'no',
			'guest_checkout'        => ! empty( $settings['guest_checkout'] ) ? 'yes' : 'no',
			'disabled_languages'    => array_values( array_filter( array_map( 'sanitize_key', (array) ( $settings['disabled_languages'] ?? [] ) ) ) ),
			'payment_methods'       => array_values(
				array_intersect(
					[ 'cash', 'card_terminal', 'bank_transfer', 'other' ],
					array_map( 'sanitize_key', (array) ( $settings['payment_methods'] ?? [] ) )
				)
			),
			'payment_statuses'      => $this->sanitize_payment_statuses( $settings['payment_statuses'] ?? [] ),
			'receipt_printing'      => ! empty( $settings['receipt_printing'] ) ? 'yes' : 'no',
			'receipt_email_attachment' => ! empty( $settings['receipt_email_attachment'] ) ? 'yes' : 'no',
			'invoice_sending'        => array_key_exists( 'invoice_sending', $settings ) ? ( ! empty( $settings['invoice_sending'] ) ? 'yes' : 'no' ) : $current['invoice_sending'],
			'qr_payments_enabled'   => $has_qr_enabled ? ( ! empty( $settings['qr_payments_enabled'] ) ? 'yes' : 'no' ) : $current['qr_payments_enabled'],
			'qr_czk_account'        => $has_czk_account ? strtoupper( preg_replace( '/[^0-9\-\/]/', '', (string) $settings['qr_czk_account'] ) ) : $current['qr_czk_account'],
			'qr_iban'               => $has_iban ? strtoupper( preg_replace( '/\s+/', '', (string) $settings['qr_iban'] ) ) : $current['qr_iban'],
			'qr_swift'              => $has_swift ? strtoupper( sanitize_text_field( (string) $settings['qr_swift'] ) ) : $current['qr_swift'],
			'receipt_logo_url'      => esc_url_raw( (string) ( $settings['receipt_logo_url'] ?? '' ) ),
			'receipt_contact_details' => sanitize_textarea_field( (string) ( $settings['receipt_contact_details'] ?? '' ) ),
			'customer_meta_fields'  => $this->sanitize_customer_meta_fields( $settings['customer_meta_fields'] ?? [] ),
		];

		if ( $has_czk_account && '' !== $sanitized['qr_czk_account'] && ! $this->is_valid_czech_account( $sanitized['qr_czk_account'] ) ) {
				add_settings_error( $this->option_name, 'minimal_pos_invalid_czk_account', __( 'Zadejte platné české číslo účtu.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
				$sanitized['qr_czk_account'] = '';
		}

		if ( $has_iban || $has_swift ) {
			$has_iban  = '' !== $sanitized['qr_iban'];
			$has_swift = '' !== $sanitized['qr_swift'];
			if ( $has_iban !== $has_swift || ( $has_iban && ( ! $this->is_valid_iban( $sanitized['qr_iban'] ) || ! $this->is_valid_swift( $sanitized['qr_swift'] ) ) ) ) {
				add_settings_error( $this->option_name, 'minimal_pos_invalid_eur_account', __( 'Pro QR platby v EUR zadejte platný IBAN i SWIFT/BIC kód.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
				$sanitized['qr_iban']  = '';
				$sanitized['qr_swift'] = '';
			}
		}

		if ( empty( $sanitized['slug'] ) ) {
			$sanitized['slug'] = $defaults['slug'];
		}

		if ( $current['slug'] !== $sanitized['slug'] ) {
			Minimal_POS_Router::register_rewrite_rules( $sanitized['slug'] );
			flush_rewrite_rules();
		}

		return wp_parse_args( $sanitized, $defaults );
	}

	/**
	 * Register admin menu pages.
	 *
	 * @return void
	 */
	public function register_admin_page(): void {
		add_menu_page(
			__( 'LightPOS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			__( 'LightPOS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'minimal_pos_access',
			'lightpos-open',
			[ $this, 'render_open_pos_page' ],
			'dashicons-store',
			55.6
		);

		add_submenu_page(
			'lightpos-open',
			__( 'Open POS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			__( 'Open POS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'minimal_pos_access',
			'lightpos-open',
			[ $this, 'render_open_pos_page' ]
		);

		add_submenu_page(
			'lightpos-open',
			__( 'LightPOS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			__( 'Settings', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'manage_woocommerce',
			'lightpos-point-of-sale-pos-for-woocommerce',
			[ $this, 'render_admin_page' ]
		);
	}

	/**
	 * Render the POS launcher page.
	 *
	 * @return void
	 */
	public function render_open_pos_page(): void {
		if ( ! current_user_can( 'minimal_pos_access' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the POS.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 403 ] );
		}

		wp_safe_redirect( $this->get_pos_url() );
		exit;
	}

	/**
	 * Render admin page.
	 *
	 * @return void
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings  = $this->all();
		$languages = $this->get_languages();
		// Use the same adapter resolution as POS itself, so CURCY and FOX
		// currencies are reflected in the QR-payment settings.
		$minimal_pos_currency_manager = new Minimal_POS_Currency_Manager( $this );
		$minimal_pos_qr_currencies = array_unique(
			array_map(
				'strtoupper',
				array_filter(
					array_merge(
						[ get_woocommerce_currency(), $settings['default_currency'] ],
						array_keys( $minimal_pos_currency_manager->get_available_currencies() )
					)
				)
			)
		);
		$minimal_pos_qr_supports_czk = in_array( 'CZK', $minimal_pos_qr_currencies, true );
		$minimal_pos_qr_supports_eur = in_array( 'EUR', $minimal_pos_qr_currencies, true );
		?>
		<div class="wrap minimal-pos-admin-settings">
			<h1><?php esc_html_e( 'LightPOS - Point of Sale (POS) for WooCommerce', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h1>
			<?php settings_errors( $this->option_name ); ?>
			<?php if ( current_user_can( 'minimal_pos_access' ) ) : ?>
				<p><a class="button button-secondary" href="<?php echo esc_url( $this->get_pos_url() ); ?>"><?php esc_html_e( 'Open POS', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></a></p>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'minimal_pos_settings_group' ); ?>
				<nav class="minimal-pos-settings-tabs" aria-label="<?php esc_attr_e( 'LightPOS settings sections', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
					<button type="button" class="minimal-pos-settings-tab is-active" data-minimal-pos-tab-button="general" aria-selected="true"><?php esc_html_e( 'Obecné', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="checkout" aria-selected="false"><?php esc_html_e( 'Pokladna', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="qr-payments" aria-selected="false"><?php esc_html_e( 'QR platby', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="filters" aria-selected="false"><?php esc_html_e( 'Filtrování', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="customers" aria-selected="false"><?php esc_html_e( 'Zákazníci', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="receipts" aria-selected="false"><?php esc_html_e( 'Účtenky', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
					<button type="button" class="minimal-pos-settings-tab" data-minimal-pos-tab-button="invoices" aria-selected="false"><?php esc_html_e( 'Faktury', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</nav>
				<table class="form-table" role="presentation">
					<tr data-minimal-pos-tab="general">
						<th scope="row"><?php esc_html_e( 'Enable POS', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[enabled]" value="1" <?php checked( 'yes', $settings['enabled'] ); ?>> <?php esc_html_e( 'Povolit POS a POS API.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label><p class="description"><?php esc_html_e( 'POS API bezpečně propojuje pokladnu s WooCommerce (košík, produkty, zákazníci a objednávky). Je určeno pouze pro rozhraní LightPOS; používejte jej přes přihlášeného uživatele a WordPress REST nonce, nikdy nevystavujte přístupové údaje veřejně.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p></td>
					</tr>
					<tr data-minimal-pos-tab="general">
						<th scope="row"><label for="minimal-pos-slug"><?php esc_html_e( 'POS link', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td><input id="minimal-pos-slug" name="<?php echo esc_attr( $this->option_name ); ?>[slug]" type="text" class="regular-text" value="<?php echo esc_attr( $settings['slug'] ); ?>"><p class="description"><?php esc_html_e( 'Změní poslední část adresy, na které se pokladna otevírá, například /pos/. Po uložení používejte nový odkaz.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p></td>
					</tr>
					<tr data-minimal-pos-tab="general">
						<th scope="row"><label for="minimal-pos-per-page"><?php esc_html_e( 'Products per page', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td><input id="minimal-pos-per-page" name="<?php echo esc_attr( $this->option_name ); ?>[products_per_page]" type="number" min="50" max="100" value="<?php echo esc_attr( (string) $settings['products_per_page'] ); ?>"></td>
					</tr>
					<tr data-minimal-pos-tab="filters">
						<th scope="row"><label for="minimal-pos-stock-status"><?php esc_html_e( 'Default stock filter', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td>
							<select id="minimal-pos-stock-status" name="<?php echo esc_attr( $this->option_name ); ?>[default_stock_status]">
								<option value="instock" <?php selected( 'instock', $settings['default_stock_status'] ); ?>><?php esc_html_e( 'In stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
								<option value="outofstock" <?php selected( 'outofstock', $settings['default_stock_status'] ); ?>><?php esc_html_e( 'Out of stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
								<option value="all" <?php selected( 'all', $settings['default_stock_status'] ); ?>><?php esc_html_e( 'All products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
							</select>
						</td>
					</tr>
					<tr data-minimal-pos-tab="filters">
						<th scope="row"><?php esc_html_e( 'Visible product filters', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Choose which filter dropdowns cashiers can use in the POS product list.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<?php
							$minimal_pos_product_filters = [
								'stock_status' => __( 'Stock', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'language'     => __( 'Product language', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'category'     => __( 'Category', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'brand'        => __( 'Brand', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'tag'          => __( 'Tag', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'location'     => __( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ),
								'sort'         => __( 'Sort products', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							];
							?>
							<?php foreach ( $minimal_pos_product_filters as $minimal_pos_filter_key => $minimal_pos_filter_label ) : ?>
								<label style="display:block;">
									<input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[visible_product_filters][]" value="<?php echo esc_attr( $minimal_pos_filter_key ); ?>" <?php checked( in_array( $minimal_pos_filter_key, (array) $settings['visible_product_filters'], true ) ); ?>>
									<?php echo esc_html( $minimal_pos_filter_label ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr data-minimal-pos-tab="filters">
						<th scope="row"><label for="minimal-pos-brand-taxonomy"><?php esc_html_e( 'Brand taxonomy', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td><input id="minimal-pos-brand-taxonomy" name="<?php echo esc_attr( $this->option_name ); ?>[brand_taxonomy]" type="text" class="regular-text" value="<?php echo esc_attr( $settings['brand_taxonomy'] ); ?>"></td>
					</tr>
					<tr data-minimal-pos-tab="filters">
						<th scope="row"><label for="minimal-pos-search-meta"><?php esc_html_e( 'Searchable meta keys', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td>
							<input id="minimal-pos-search-meta" name="<?php echo esc_attr( $this->option_name ); ?>[search_meta_keys]" type="text" class="regular-text" value="<?php echo esc_attr( implode( ',', (array) $settings['search_meta_keys'] ) ); ?>">
							<p class="description"><?php esc_html_e( 'Comma-separated whitelist. Example: _sku,_global_unique_id', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<p class="description"><?php esc_html_e( 'ACF relationship, post object, taxonomy, and user fields are resolved dynamically from their linked records. No product resave is required.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr data-minimal-pos-tab="checkout">
						<th scope="row"><label for="minimal-pos-currency-adapter"><?php esc_html_e( 'Currency adapter', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td>
							<select id="minimal-pos-currency-adapter" name="<?php echo esc_attr( $this->option_name ); ?>[currency_adapter]">
								<option value="auto" <?php selected( 'auto', $settings['currency_adapter'] ); ?>><?php esc_html_e( 'Auto detect', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
								<option value="default" <?php selected( 'default', $settings['currency_adapter'] ); ?>><?php esc_html_e( 'WooCommerce base currency', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
								<option value="curcy" <?php selected( 'curcy', $settings['currency_adapter'] ); ?>><?php esc_html_e( 'CURCY / Woo Multi Currency', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
								<option value="fox" <?php selected( 'fox', $settings['currency_adapter'] ); ?>><?php esc_html_e( 'FOX Currency Switcher', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Choose where LightPOS reads product prices and the currency used in the POS. Select the multi-currency plugin used on this site, or leave Auto detect selected.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr data-minimal-pos-tab="checkout">
						<th scope="row"><label for="minimal-pos-default-currency"><?php esc_html_e( 'Default POS currency', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td><input id="minimal-pos-default-currency" name="<?php echo esc_attr( $this->option_name ); ?>[default_currency]" type="text" class="regular-text" value="<?php echo esc_attr( $settings['default_currency'] ); ?>"></td>
					</tr>
					<tr data-minimal-pos-tab="checkout">
						<th scope="row"><?php esc_html_e( 'Allow currency switching', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[allow_currency_switch]" value="1" <?php checked( 'yes', $settings['allow_currency_switch'] ); ?>> <?php esc_html_e( 'Cashiers can switch currency in POS.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></td>
					</tr>
					<tr data-minimal-pos-tab="checkout">
						<th scope="row"><?php esc_html_e( 'Guest checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[guest_checkout]" value="1" <?php checked( 'yes', $settings['guest_checkout'] ); ?>> <?php esc_html_e( 'Allow checkout without a stored customer.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></td>
					</tr>
					<tr data-minimal-pos-tab="receipts">
						<th scope="row"><?php esc_html_e( 'Enable receipt printing', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<label><input id="minimal-pos-receipt-printing" type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[receipt_printing]" value="1" <?php checked( 'yes', $settings['receipt_printing'] ); ?>> <?php esc_html_e( 'Show a print receipt option after a POS order is created.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
						</td>
					</tr>
					<tr data-minimal-pos-tab="receipts">
						<th scope="row"><?php esc_html_e( 'Attach receipt to email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[receipt_email_attachment]" value="1" <?php checked( 'yes', $settings['receipt_email_attachment'] ); ?>> <?php esc_html_e( 'Attach the LightPOS receipt as an HTML file to receipt emails.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'PDF invoices are configured separately. A third-party plugin, such as WooCommerce PDF Invoices & Packing Slips, can be set up to attach a PDF invoice to the LightPOS Receipt email.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr data-minimal-pos-tab="receipts">
						<th scope="row"><?php esc_html_e( 'Úprava účtenky', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td><p class="description"><?php esc_html_e( 'Zdrojová šablona účtenky uložená v /lightpos-point-of-sale-pos-for-woocommerce/templates/receipt.php. Pro vlastní úpravy ji zkopírujte do /your-child-theme/lightpos/receipt.php; aktualizace pluginu pak vaši šablonu nepřepíší.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p></td>
					</tr>
					<tr class="minimal-pos-receipt-setting-row" data-minimal-pos-tab="receipts">
						<th scope="row"><label for="minimal-pos-receipt-logo-url"><?php esc_html_e( 'Receipt logo', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td>
							<div class="minimal-pos-media-field">
								<input id="minimal-pos-receipt-logo-url" name="<?php echo esc_attr( $this->option_name ); ?>[receipt_logo_url]" type="hidden" value="<?php echo esc_attr( $settings['receipt_logo_url'] ); ?>">
								<button type="button" class="button" id="minimal-pos-select-receipt-logo"><?php esc_html_e( 'Choose logo', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
								<button type="button" class="button button-link-delete" id="minimal-pos-clear-receipt-logo"><?php esc_html_e( 'Remove logo', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
							</div>
							<div id="minimal-pos-receipt-logo-preview" class="minimal-pos-media-preview"<?php echo empty( $settings['receipt_logo_url'] ) ? ' hidden' : ''; ?>>
								<img src="<?php echo esc_url( $settings['receipt_logo_url'] ); ?>" alt="">
							</div>
							<p class="description"><?php esc_html_e( 'Optional. Choose an image from the WordPress media library for the logo shown on printed receipts.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr class="minimal-pos-receipt-setting-row" data-minimal-pos-tab="receipts">
						<th scope="row"><label for="minimal-pos-receipt-contact-details"><?php esc_html_e( 'Receipt contact details', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label></th>
						<td>
							<textarea id="minimal-pos-receipt-contact-details" name="<?php echo esc_attr( $this->option_name ); ?>[receipt_contact_details]" rows="6" class="large-text"><?php echo esc_textarea( $settings['receipt_contact_details'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Displayed on the printed receipt. Include your company name, address, Company ID, VAT ID, and any other statutory seller details you need.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<p class="description"><?php esc_html_e( 'You can override the receipt template in a child theme by copying wp-content/plugins/lightpos-point-of-sale-pos-for-woocommerce/templates/receipt.php to wp-content/themes/your-child-theme/lightpos/receipt.php and customizing that file. The legacy minimal-pos override folder is still supported for backward compatibility.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr data-minimal-pos-tab="filters">
						<th scope="row"><?php esc_html_e( 'Disabled POS languages', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<?php if ( empty( $languages ) ) : ?>
								<p class="description"><?php esc_html_e( 'Polylang is not active.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Selected languages are hidden from the POS product language filter, and cashiers will not be able to browse products in those languages inside POS.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
								<?php foreach ( $languages as $language ) : ?>
									<label style="display:block;">
										<input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[disabled_languages][]" value="<?php echo esc_attr( $language['slug'] ); ?>" <?php checked( in_array( $language['slug'], (array) $settings['disabled_languages'], true ) ); ?>>
										<?php echo esc_html( $language['name'] ); ?>
									</label>
								<?php endforeach; ?>
							<?php endif; ?>
						</td>
					</tr>
					<tr data-minimal-pos-tab="customers">
						<th scope="row"><?php esc_html_e( 'POS customer meta fields', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<table class="widefat striped" id="minimal-pos-customer-meta-fields" data-next-index="<?php echo esc_attr( (string) count( (array) $settings['customer_meta_fields'] ) ); ?>">
								<thead>
									<tr>
										<th scope="col"><?php esc_html_e( 'Title', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
										<th scope="col"><?php esc_html_e( 'User meta key', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
										<th scope="col" class="column-primary"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( (array) $settings['customer_meta_fields'] as $index => $field ) : ?>
										<?php $this->render_customer_meta_field_row( (int) $index, is_array( $field ) ? $field : [] ); ?>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p><button type="button" class="button" id="minimal-pos-add-customer-meta-field"><?php esc_html_e( 'Add customer field', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Each row adds a text input to the POS customer form and saves it to user meta.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<p class="description"><?php esc_html_e( 'Field titles are registered for Polylang and WPML string translation.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<template id="minimal-pos-customer-meta-row-template">
								<?php $this->render_customer_meta_field_row( 999999, [] ); ?>
							</template>
						</td>
					</tr>
					<tr data-minimal-pos-tab="invoices">
						<th scope="row"><?php esc_html_e( 'Odesílat PDF fakturu po dokončení platby', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<?php if ( Minimal_POS_WCPDF_Invoice_Integration::is_plugin_active() ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[invoice_sending]" value="1" <?php checked( 'yes', $settings['invoice_sending'] ); ?>> <?php esc_html_e( 'Po dokončení platby a v detailu objednávky zobrazit pole pro e-mail a tlačítko Odeslat fakturu.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
								<p class="description"><?php esc_html_e( 'Odešle e-mail „Účtenka LightPOS“. Přílohu s fakturou je nutné samostatně povolit v nastavení PDF Invoices & Packing Slips for WooCommerce.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<?php else : ?>
								<p class="description"><?php printf( wp_kses( __( 'To send PDF invoices, please install <a href="%s" target="_blank" rel="noopener">PDF Invoices &amp; Packing Slips for WooCommerce</a>.', 'lightpos-point-of-sale-pos-for-woocommerce' ), [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ] ), esc_url( 'https://wordpress.org/plugins/woocommerce-pdf-invoices-packing-slips/' ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr data-minimal-pos-tab="qr-payments">
						<th scope="row"><?php esc_html_e( 'QR platby', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td>
							<?php if ( ! $minimal_pos_qr_supports_czk && ! $minimal_pos_qr_supports_eur ) : ?>
								<p class="description"><?php esc_html_e( 'QR platby jsou v současnosti podporovány pouze pro CZK a EUR. Nastavte jednu z těchto měn ve WooCommerce nebo jako výchozí měnu POS.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
							<?php else : ?>
								<input type="hidden" name="<?php echo esc_attr( $this->option_name ); ?>[qr_payments_enabled]" value="0">
								<label><input id="minimal-pos-qr-payments-enabled" type="checkbox" name="<?php echo esc_attr( $this->option_name ); ?>[qr_payments_enabled]" value="1" <?php checked( 'yes', $settings['qr_payments_enabled'] ); ?>> <?php esc_html_e( 'Povolit QR platby pro bankovní převod.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
								<p class="description"><?php esc_html_e( 'Údaje se generují lokálně v prohlížeči a nikdy se neodesílají službě třetí strany.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
								<?php if ( $minimal_pos_qr_supports_czk ) : ?>
									<div class="minimal-pos-qr-settings-fields">
										<h3>CZK</h3>
										<p><label for="minimal-pos-qr-czk-account"><?php esc_html_e( 'České číslo účtu', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label><input id="minimal-pos-qr-czk-account" class="regular-text" name="<?php echo esc_attr( $this->option_name ); ?>[qr_czk_account]" value="<?php echo esc_attr( $settings['qr_czk_account'] ); ?>" inputmode="numeric" autocomplete="off"></p>
									</div>
								<?php endif; ?>
								<?php if ( $minimal_pos_qr_supports_eur ) : ?>
									<div class="minimal-pos-qr-settings-fields">
										<h3>EUR</h3>
										<p><label for="minimal-pos-qr-iban">IBAN</label><input id="minimal-pos-qr-iban" class="regular-text" name="<?php echo esc_attr( $this->option_name ); ?>[qr_iban]" value="<?php echo esc_attr( $settings['qr_iban'] ); ?>" autocomplete="off"></p>
										<p><label for="minimal-pos-qr-swift">SWIFT / BIC</label><input id="minimal-pos-qr-swift" class="regular-text" name="<?php echo esc_attr( $this->option_name ); ?>[qr_swift]" value="<?php echo esc_attr( $settings['qr_swift'] ); ?>" autocomplete="off"></p>
									</div>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Sanitize meta keys.
	 *
	 * @param string|string[] $meta_keys Raw keys.
	 * @return string[]
	 */
	private function sanitize_meta_keys( $meta_keys ): array {
		if ( is_string( $meta_keys ) ) {
			$meta_keys = array_map( 'trim', explode( ',', $meta_keys ) );
		}

		return array_values(
			array_filter(
				array_map( 'sanitize_key', (array) $meta_keys )
			)
		);
	}

	/** @param string $account Czech account number. */
	private function is_valid_czech_account( string $account ): bool {
		if ( ! preg_match( '/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/', $account, $matches ) ) {
			return false;
		}
		$parts = [ str_pad( $matches[1] ?? '', 6, '0', STR_PAD_LEFT ), str_pad( $matches[2], 10, '0', STR_PAD_LEFT ) ];
		$weights = [ [ 10, 5, 8, 4, 2, 1 ], [ 6, 3, 7, 9, 10, 5, 8, 4, 2, 1 ] ];
		foreach ( $parts as $index => $part ) {
			$sum = 0;
			foreach ( str_split( $part ) as $position => $digit ) { $sum += (int) $digit * $weights[ $index ][ $position ]; }
			if ( 0 !== $sum % 11 ) { return false; }
		}
		return (int) $matches[2] > 0;
	}

	private function is_valid_iban( string $iban ): bool {
		if ( ! preg_match( '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban ) ) { return false; }
		$rearranged = substr( $iban, 4 ) . substr( $iban, 0, 4 ); $remainder = 0;
		foreach ( str_split( $rearranged ) as $character ) { foreach ( str_split( ctype_alpha( $character ) ? (string) ( ord( $character ) - 55 ) : $character ) as $digit ) { $remainder = ( $remainder * 10 + (int) $digit ) % 97; } }
		return 1 === $remainder;
	}

	private function is_valid_swift( string $swift ): bool {
		return 1 === preg_match( '/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/', $swift );
	}

	/**
	 * Get default POS customer meta fields.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function get_default_customer_meta_fields(): array {
		return [
			[
				'title'    => 'IČ',
				'meta_key' => 'billing_ic',
			],
			[
				'title'    => 'DIČ',
				'meta_key' => 'billing_dic',
			],
			[
				'title'    => 'IČ DPH',
				'meta_key' => 'billing_dic_dph',
			],
		];
	}

	/**
	 * Sanitize configured POS customer meta fields.
	 *
	 * @param mixed $fields Raw field definitions.
	 * @return array<int,array<string,string>>
	 */
	private function sanitize_customer_meta_fields( $fields ): array {
		$sanitized = [];
		$seen      = [];

		if ( ! is_array( $fields ) ) {
			return $this->get_default_customer_meta_fields();
		}

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$title    = sanitize_text_field( (string) ( $field['title'] ?? '' ) );
			$meta_key = sanitize_key( (string) ( $field['meta_key'] ?? '' ) );

			if ( '' === $meta_key || isset( $seen[ $meta_key ] ) ) {
				continue;
			}

			$seen[ $meta_key ] = true;
			$sanitized[]       = [
				'title'    => '' !== $title ? $title : $meta_key,
				'meta_key' => $meta_key,
			];
		}

		return $sanitized;
	}

	/**
	 * Get configured customer meta fields.
	 *
	 * @param bool $translated Whether titles should be translated.
	 * @return array<int,array<string,string>>
	 */
	public function get_customer_meta_fields( bool $translated = false ): array {
		$fields = $this->sanitize_customer_meta_fields( $this->get( 'customer_meta_fields' ) );

		if ( ! $translated ) {
			return $fields;
		}

		foreach ( $fields as $index => $field ) {
			$fields[ $index ]['title'] = $this->translate_customer_meta_field_title(
				(string) $field['title'],
				(string) $field['meta_key']
			);
		}

		return $fields;
	}

	/**
	 * Register dynamic customer field titles for string translation.
	 *
	 * @return void
	 */
	public function register_customer_meta_field_strings(): void {
		foreach ( $this->get_customer_meta_fields( false ) as $field ) {
			$title    = (string) ( $field['title'] ?? '' );
			$meta_key = (string) ( $field['meta_key'] ?? '' );

			if ( '' === $title || '' === $meta_key ) {
				continue;
			}

			$string_name = 'minimal_pos_customer_field_' . $meta_key;

			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $string_name, $title, 'LightPOS' );
			}

			if ( function_exists( 'icl_register_string' ) ) {
				icl_register_string( 'lightpos-point-of-sale-pos-for-woocommerce', $string_name, $title );
			} else {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML integration hook.
					do_action( 'wpml_register_single_string', 'lightpos-point-of-sale-pos-for-woocommerce', $string_name, $title );
			}
		}
	}

	/**
	 * Translate a dynamic customer field title.
	 *
	 * @param string $title Original title.
	 * @param string $meta_key Meta key.
	 * @return string
	 */
	private function translate_customer_meta_field_title( string $title, string $meta_key ): string {
		$string_name = 'minimal_pos_customer_field_' . $meta_key;

		if ( function_exists( 'pll__' ) ) {
			$title = (string) pll__( $title );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML integration hook.
		if ( has_filter( 'wpml_translate_single_string' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML integration hook.
			$title = (string) apply_filters( 'wpml_translate_single_string', $title, 'lightpos-point-of-sale-pos-for-woocommerce', $string_name );
		}

		return $title;
	}

	/**
	 * Render one customer meta field row for the admin settings table.
	 *
	 * @param int                  $index Row index.
	 * @param array<string,string> $field Field definition.
	 * @return void
	 */
	private function render_customer_meta_field_row( int $index, array $field ): void {
		$title    = (string) ( $field['title'] ?? '' );
		$meta_key = (string) ( $field['meta_key'] ?? '' );
		$title_id = 'minimal-pos-customer-meta-title-' . $index;
		$key_id   = 'minimal-pos-customer-meta-key-' . $index;
		?>
		<tr>
			<td>
				<label class="screen-reader-text" for="<?php echo esc_attr( $title_id ); ?>"><?php esc_html_e( 'Customer field title', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
				<input id="<?php echo esc_attr( $title_id ); ?>" type="text" class="regular-text" name="<?php echo esc_attr( $this->option_name ); ?>[customer_meta_fields][<?php echo esc_attr( (string) $index ); ?>][title]" value="<?php echo esc_attr( $title ); ?>">
			</td>
			<td>
				<label class="screen-reader-text" for="<?php echo esc_attr( $key_id ); ?>"><?php esc_html_e( 'Customer field user meta key', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
				<input id="<?php echo esc_attr( $key_id ); ?>" type="text" class="regular-text code" name="<?php echo esc_attr( $this->option_name ); ?>[customer_meta_fields][<?php echo esc_attr( (string) $index ); ?>][meta_key]" value="<?php echo esc_attr( $meta_key ); ?>" placeholder="custom_meta_key">
			</td>
			<td>
				<button type="button" class="button-link-delete" data-action="remove-customer-meta-field"><?php esc_html_e( 'Remove', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Sanitize status mapping.
	 *
	 * @param array<string,string> $statuses Raw values.
	 * @return array<string,string>
	 */
	private function sanitize_payment_statuses( array $statuses ): array {
		$allowed = array_keys( wc_get_order_statuses() );
		$methods = [ 'cash', 'card_terminal', 'bank_transfer', 'other' ];
		$result  = [];

		foreach ( $methods as $method ) {
			$status           = sanitize_text_field( $statuses[ $method ] ?? '' );
			if ( ! in_array( $status, $allowed, true ) ) {
				$status = Minimal_POS_Order_Service::STATUS_COMPLETED;
			}

			if ( in_array( $method, [ 'cash', 'card_terminal', 'bank_transfer', 'other' ], true ) && in_array( $status, [ 'wc-completed', 'wc-processing', 'wc-on-hold' ], true ) ) {
				$status = Minimal_POS_Order_Service::STATUS_COMPLETED;
			}

			$result[ $method ] = $status;
		}

		return $result;
	}

	/**
	 * Get language definitions.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_languages(): array {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return [];
		}

		$slugs  = pll_languages_list();
		$result = [];

		foreach ( $slugs as $slug ) {
			$language = function_exists( 'PLL' ) ? PLL()->model->get_language( $slug ) : null;

			$result[] = [
				'slug' => sanitize_key( $slug ),
				'name' => $language && ! empty( $language->name ) ? (string) $language->name : (string) $slug,
			];
		}

		return $result;
	}

	/**
	 * Get interface locales available for LightPOS.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_interface_locales(): array {
		$locales = [
			'cs_CZ' => $this->get_locale_label( 'cs_CZ' ),
			'en_US' => $this->get_locale_label( 'en_US' ),
		];
		$pattern = MINIMAL_POS_PATH . 'languages/lightpos-point-of-sale-pos-for-woocommerce-*.l10n.php';

		foreach ( (array) glob( $pattern ) as $file ) {
			if ( ! is_string( $file ) || '' === $file ) {
				continue;
			}

			if ( preg_match( '/lightpos-point-of-sale-pos-for-woocommerce-([a-z_]+)\.l10n\.php$/i', wp_basename( $file ), $matches ) ) {
				$locale = (string) $matches[1];
				$locales[ $locale ] = $this->get_locale_label( $locale );
			}
		}

		$result = [];

		foreach ( $locales as $locale => $label ) {
			$result[] = [
				'locale' => $locale,
				'label'  => $label,
			];
		}

		return $result;
	}

	/**
	 * Get the current LightPOS interface locale.
	 *
	 * @return string
	 */
	public function get_current_interface_locale(): string {
		$available = wp_list_pluck( $this->get_interface_locales(), 'label', 'locale' );
		$cookie    = isset( $_COOKIE['minimal_pos_locale'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['minimal_pos_locale'] ) ) : '';
		$current   = determine_locale();
		if ( $cookie && isset( $available[ $cookie ] ) ) {
			return $cookie;
		}

		if ( isset( $available[ $current ] ) ) {
			return $current;
		}

		return isset( $available['cs_CZ'] ) ? 'cs_CZ' : (string) array_key_first( $available );
	}

	/**
	 * Get a human-readable locale label.
	 *
	 * @param string $locale Locale code.
	 * @return string
	 */
	private function get_locale_label( string $locale ): string {
		$labels = [
			'en_US' => 'English',
			'cs_CZ' => 'Čeština',
		];

		return $labels[ $locale ] ?? $locale;
	}

	/**
	 * Add an admin bar shortcut for users who can access POS.
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar instance.
	 * @return void
	 */
	public function register_admin_bar_link( WP_Admin_Bar $admin_bar ): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'minimal_pos_access' ) ) {
			return;
		}

		$admin_bar->add_node(
			[
				'id'    => 'lightpos-open',
				'title' => __( 'Open POS', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				'href'  => $this->get_pos_url(),
				'meta'  => [
					'class' => 'minimal-pos-open-admin-bar-link',
				],
			]
		);
	}

	/**
	 * Get the public POS URL.
	 *
	 * @return string
	 */
	public function get_pos_url(): string {
		$slug = sanitize_title( (string) $this->get( 'slug' ) );
		$slug = $slug ? $slug : 'pos';

		return home_url( '/' . trim( $slug, '/' ) . '/' );
	}
}
