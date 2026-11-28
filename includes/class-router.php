<?php

/**
 * POS route handling.
 *
 * @package Minimal_POS
 */

defined('ABSPATH') || exit;

/**
 * Handles the /pos route.
 */
class Minimal_POS_Router
{

	/**
	 * Query var name.
	 *
	 * @var string
	 */
	public const QUERY_VAR = 'minimal_pos';

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Template loader.
	 *
	 * @var Minimal_POS_Template_Loader
	 */
	private Minimal_POS_Template_Loader $template_loader;

	/**
	 * Product repository.
	 *
	 * @var Minimal_POS_Product_Repository
	 */
	private Minimal_POS_Product_Repository $product_repository;

	/**
	 * Cart service.
	 *
	 * @var Minimal_POS_Cart_Service
	 */
	private Minimal_POS_Cart_Service $cart_service;

	/**
	 * Checkout service.
	 *
	 * @var Minimal_POS_Checkout_Service
	 */
	private Minimal_POS_Checkout_Service $checkout_service;

	/**
	 * Currency manager.
	 *
	 * @var Minimal_POS_Currency_Manager
	 */
	private Minimal_POS_Currency_Manager $currency_manager;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings           $settings Settings.
	 * @param Minimal_POS_Template_Loader    $template_loader Template loader.
	 * @param Minimal_POS_Product_Repository $product_repository Product repository.
	 * @param Minimal_POS_Cart_Service       $cart_service Cart service.
	 * @param Minimal_POS_Checkout_Service   $checkout_service Checkout service.
	 * @param Minimal_POS_Currency_Manager   $currency_manager Currency manager.
	 */
	public function __construct(
		Minimal_POS_Settings $settings,
		Minimal_POS_Template_Loader $template_loader,
		Minimal_POS_Product_Repository $product_repository,
		Minimal_POS_Cart_Service $cart_service,
		Minimal_POS_Checkout_Service $checkout_service,
		Minimal_POS_Currency_Manager $currency_manager
	) {
		$this->settings           = $settings;
		$this->template_loader    = $template_loader;
		$this->product_repository = $product_repository;
		$this->cart_service       = $cart_service;
		$this->checkout_service   = $checkout_service;
		$this->currency_manager   = $currency_manager;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void
	{
		add_action('init', [$this, 'apply_pos_locale'], 1);
		add_action('init', [$this, 'add_rewrite_rules']);
		add_filter('query_vars', [$this, 'add_query_var']);
		add_filter('show_admin_bar', [$this, 'filter_admin_bar_visibility']);
		add_filter('cmplz_site_needs_cookiewarning', [$this, 'disable_complianz_on_pos']);
		add_action('template_redirect', [$this, 'maybe_render_pos']);
		add_action('admin_post_minimal_pos_receipt', [$this, 'render_receipt']);
	}

	/**
	 * Build a printable receipt URL for a POS order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function get_receipt_url(int $order_id): string
	{
		return add_query_arg(
			[
				'action'   => 'minimal_pos_receipt',
				'order_id' => $order_id,
				'_wpnonce' => wp_create_nonce('minimal_pos_receipt_' . $order_id),
			],
			admin_url('admin-post.php')
		);
	}

	/**
	 * Register rewrite rules using current slug.
	 *
	 * @param string|null $slug Optional slug override.
	 * @return void
	 */
	public static function register_rewrite_rules(?string $slug = null): void
	{
		// Normalizing here keeps activation-time rewrites and settings-time
		// rewrites in sync even when callers pass an empty or padded value.
		$slug = $slug ? $slug : 'pos';
		add_rewrite_rule(
			'^' . preg_quote(trim($slug, '/'), '/') . '/?$',
			'index.php?' . self::QUERY_VAR . '=1',
			'top'
		);
	}

	/**
	 * Add rules.
	 *
	 * @return void
	 */
	public function add_rewrite_rules(): void
	{
		self::register_rewrite_rules((string) $this->settings->get('slug'));
	}

	/**
	 * Apply the selected POS locale for POS and receipt requests.
	 *
	 * @return void
	 */
	public function apply_pos_locale(): void
	{
		if (! $this->is_pos_locale_request()) {
			return;
		}

		// POS responses contain a per-user REST nonce and an inline translation
		// catalog. Tell common WordPress cache plugins as early as possible not to
		// cache this route, before it reaches the template_redirect renderer.
		if (! defined('DONOTCACHEPAGE')) {
			define('DONOTCACHEPAGE', true);
		}

		nocache_headers();

		$locale = $this->settings->get_current_interface_locale();

		if ($locale && determine_locale() !== $locale) {
			switch_to_locale($locale);
		}

		$this->load_pos_textdomain($locale);
	}

	/**
	 * Load the POS translation catalog for its independently selected locale.
	 *
	 * The POS can use a locale different from the WordPress site/admin locale,
	 * so relying on WordPress's just-in-time plugin translation loading leaves
	 * the frontend catalog in the source language after a locale switch.
	 *
	 * @param string $locale POS locale.
	 * @return void
	 */
	private function load_pos_textdomain(string $locale): void
	{
		if (! $locale) {
			return;
		}

		$path = MINIMAL_POS_PATH . 'languages/lightpos-point-of-sale-pos-for-woocommerce-' . $locale . '.mo';
		if (is_readable($path)) {
			load_textdomain('lightpos-point-of-sale-pos-for-woocommerce', $path, $locale);
		}
	}

	/**
	 * Add query var.
	 *
	 * @param string[] $vars Current query vars.
	 * @return string[]
	 */
	public function add_query_var(array $vars): array
	{
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Whether current request is the POS.
	 *
	 * @return bool
	 */
	public function is_pos_request(): bool
	{
		return (bool) get_query_var(self::QUERY_VAR);
	}

	/**
	 * Hide the WordPress admin bar on the POS route.
	 *
	 * @param bool $show Whether the admin bar should be shown.
	 * @return bool
	 */
	public function filter_admin_bar_visibility(bool $show): bool
	{
		if ($this->is_pos_request()) {
			return false;
		}

		return $show;
	}

	/**
	 * Turn off Complianz on the POS route.
	 *
	 * The POS is a staff-only tool, so the visitor consent banner, the
	 * manage-consent box and the cookie blocker don't belong there.
	 *
	 * @param mixed $needs_warning Whether Complianz should run.
	 * @return mixed
	 */
	public function disable_complianz_on_pos($needs_warning)
	{
		if ($this->is_pos_request()) {
			return false;
		}

		return $needs_warning;
	}

	/**
	 * Render POS page if needed.
	 *
	 * @return void
	 */
	public function maybe_render_pos(): void
	{
		if (! $this->is_pos_request()) {
			return;
		}

		if ('yes' !== $this->settings->get('enabled')) {
			wp_die(esc_html__('POS is currently disabled.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 403]);
		}

		if (! is_user_logged_in()) {
			auth_redirect();
		}

		if (! current_user_can('minimal_pos_access')) {
			wp_die(esc_html__('You do not have permission to access the POS.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 403]);
		}

		$this->cart_service->ensure_context();
		// Treat each POS page load as a fresh register session so lingering
		// WooCommerce cart/customer session state never bleeds into a new sale.
		$this->cart_service->clear_pos_state();
		$this->currency_manager->maybe_apply_default_currency();
		$this->cart_service->set_currency($this->currency_manager->get_current_currency());

		// Bootstrap the initial shell with real server-side data so the POS stays
		// usable during slow REST responses and remains easier to theme.
		$filters = $this->product_repository->get_filter_options();

		$args = [
			'filters'         => $filters,
			'search_placeholder' => $this->product_repository->get_search_placeholder(),
			'initial_products' => $this->product_repository->get_products(
				[
					'page'         => 1,
					'per_page'     => max(50, (int) $this->settings->get('products_per_page')),
					'stock_status' => (string) $this->settings->get('default_stock_status'),
					'language'     => (string) ($filters['selected_language'] ?? ''),
				]
			),
			'cart'            => $this->cart_service->get_cart_data(),
			'payment_methods' => $this->checkout_service->get_payment_methods(),
			'customer_meta_fields' => $this->settings->get_customer_meta_fields(true),
			'currencies'      => $this->currency_manager->get_available_currencies(),
			'current_currency' => $this->currency_manager->get_current_currency(),
			'interface_locales' => $this->settings->get_interface_locales(),
			'current_interface_locale' => $this->settings->get_current_interface_locale(),
		];

		status_header(200);
		nocache_headers();

		do_action('minimal_pos_before_render');
		$this->template_loader->render('pos/layout.php', $args);
		do_action('minimal_pos_after_render');
		exit;
	}

	/**
	 * Render printable receipt page for a POS order.
	 *
	 * @return void
	 */
	public function render_receipt(): void
	{
		// admin-post.php has no WP_Screen. Its standalone print document must
		// not render the admin toolbar through wp_footer().
		show_admin_bar(false);
		remove_action('wp_footer', 'wp_admin_bar_render', 1000);
		remove_action('wp_body_open', 'wp_admin_bar_render', 0);
		remove_action('wp_head', 'wp_admin_bar_header');
		remove_action('wp_head', '_admin_bar_bump_cb');
		$order_id = absint($_GET['order_id'] ?? 0);

		if ($order_id <= 0 || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'minimal_pos_receipt_' . $order_id)) {
			wp_die(esc_html__('Invalid receipt request.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 403]);
		}

		if (! is_user_logged_in()) {
			auth_redirect();
		}

		if (! current_user_can('minimal_pos_access')) {
			wp_die(esc_html__('You do not have permission to access the POS.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 403]);
		}

		$order = wc_get_order($order_id);

		if (! $order instanceof WC_Order || 'yes' !== $order->get_meta('_minimal_pos_order', true)) {
			wp_die(esc_html__('POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 404]);
		}

		if ('yes' !== $this->settings->get('receipt_printing')) {
			wp_die(esc_html__('Receipt printing is disabled.', 'lightpos-point-of-sale-pos-for-woocommerce'), '', ['response' => 403]);
		}

		$receipt_css = MINIMAL_POS_PATH . 'assets/css/receipt.css';
		$receipt_js  = MINIMAL_POS_PATH . 'assets/js/receipt.js';
		$style_hash  = is_readable($receipt_css) ? md5_file($receipt_css) : false;
		$script_hash = is_readable($receipt_js) ? md5_file($receipt_js) : false;
		$style_ver   = $style_hash ? MINIMAL_POS_VERSION . '.' . substr($style_hash, 0, 12) : MINIMAL_POS_VERSION;
		$script_ver  = $script_hash ? MINIMAL_POS_VERSION . '.' . substr($script_hash, 0, 12) : MINIMAL_POS_VERSION;

		wp_enqueue_style(
			'minimal-pos-receipt',
			MINIMAL_POS_URL . 'assets/css/receipt.css',
			[],
			$style_ver
		);
		wp_enqueue_script(
			'minimal-pos-receipt',
			MINIMAL_POS_URL . 'assets/js/receipt.js',
			[],
			$script_ver,
			true
		);

		status_header(200);
		nocache_headers();

		$this->template_loader->render(
			'receipt.php',
			[
				'order'    => $order,
				'settings' => $this->settings->all(),
				'store'    => [
					'name'      => get_bloginfo('name'),
					'address_1' => get_option('woocommerce_store_address', ''),
					'address_2' => get_option('woocommerce_store_address_2', ''),
					'city'      => get_option('woocommerce_store_city', ''),
					'postcode'  => get_option('woocommerce_store_postcode', ''),
					'country'   => WC()->countries->countries[WC()->countries->get_base_country()] ?? WC()->countries->get_base_country(),
				],
			]
		);
		exit;
	}

	/**
	 * Whether the current request needs the POS locale applied.
	 *
	 * @return bool
	 */
	private function is_pos_locale_request(): bool
	{
		if (isset($_REQUEST['action']) && 'minimal_pos_receipt' === sanitize_key((string) wp_unslash($_REQUEST['action']))) {
			return true;
		}

		$request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '';
		$slug        = sanitize_title((string) $this->settings->get('slug'));
		$slug        = $slug ? $slug : 'pos';

		return false !== strpos($request_uri, '/' . trim($slug, '/'));
	}
}
