<?php
/**
 * Plugin bootstrap class.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin container.
 */
class Minimal_POS_Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Minimal_POS_Plugin|null
	 */
	private static ?Minimal_POS_Plugin $instance = null;

	/**
	 * Boot flag.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Settings service.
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
	 * Currency manager.
	 *
	 * @var Minimal_POS_Currency_Manager
	 */
	private Minimal_POS_Currency_Manager $currency_manager;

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
	 * Customer service.
	 *
	 * @var Minimal_POS_Customer_Service
	 */
	private Minimal_POS_Customer_Service $customer_service;

	/**
	 * Checkout service.
	 *
	 * @var Minimal_POS_Checkout_Service
	 */
	private Minimal_POS_Checkout_Service $checkout_service;

	/**
	 * Order service.
	 *
	 * @var Minimal_POS_Order_Service
	 */
	private Minimal_POS_Order_Service $order_service;

	/**
	 * Email service.
	 *
	 * @var Minimal_POS_Email_Service
	 */
	private Minimal_POS_Email_Service $email_service;

	/**
	 * Router.
	 *
	 * @var Minimal_POS_Router
	 */
	private Minimal_POS_Router $router;

	/**
	 * Assets service.
	 *
	 * @var Minimal_POS_Assets
	 */
	private Minimal_POS_Assets $assets;

	/**
	 * REST controller.
	 *
	 * @var Minimal_POS_REST_Controller
	 */
	private Minimal_POS_REST_Controller $rest_controller;

	/**
	 * Get instance.
	 *
	 * @return Minimal_POS_Plugin
	 */
	public static function instance(): Minimal_POS_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Boot services.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		// Keep service wiring centralized here so optional integrations and hooks
		// can depend on stable constructor signatures instead of global state.
		$this->settings           = new Minimal_POS_Settings();
		$this->template_loader    = new Minimal_POS_Template_Loader();
		$this->currency_manager   = new Minimal_POS_Currency_Manager( $this->settings );
		$this->product_repository = new Minimal_POS_Product_Repository( $this->settings, $this->currency_manager );
		$this->email_service      = new Minimal_POS_Email_Service();
		$this->cart_service       = new Minimal_POS_Cart_Service( $this->settings, $this->currency_manager );
		$this->customer_service   = new Minimal_POS_Customer_Service( $this->settings );
		$this->order_service      = new Minimal_POS_Order_Service( $this->settings, $this->email_service );
		$this->checkout_service   = new Minimal_POS_Checkout_Service(
			$this->settings,
			$this->currency_manager,
			$this->cart_service,
			$this->customer_service,
			$this->email_service
		);
		$this->router            = new Minimal_POS_Router(
			$this->settings,
			$this->template_loader,
			$this->product_repository,
			$this->cart_service,
			$this->checkout_service,
			$this->currency_manager
		);
		$this->assets            = new Minimal_POS_Assets( $this->router );
		$this->rest_controller   = new Minimal_POS_REST_Controller(
			$this->settings,
			$this->product_repository,
			$this->cart_service,
			$this->customer_service,
			$this->checkout_service,
			$this->order_service,
			$this->currency_manager
		);

		Minimal_POS_Capabilities::add_roles();

		$this->settings->register_hooks();
		$this->email_service->register_hooks();
		$this->order_service->register_hooks();
		$this->cart_service->register_hooks();
		$this->router->register_hooks();
		$this->assets->register_hooks();
		$this->rest_controller->register_hooks();
		$this->boot_integrations();
		Minimal_POS_Profiler::register_hooks();
		Minimal_POS_Tax_Location::register_hooks();
		Minimal_POS_Payment_Labels::register_hooks();
		Minimal_POS_WCPDF_Invoice_Integration::register_hooks();

		// Prevent duplicate role registration and duplicate action callbacks when
		// another plugin or test bootstrap calls boot more than once.
		$this->booted = true;
	}

	/**
	 * Boot optional integrations.
	 *
	 * @return void
	 */
	private function boot_integrations(): void {
		/**
		 * Enables the optional WC Multi-Stock integration for LightPOS.
		 *
		 * This is disabled by default so the site can opt in explicitly and
		 * disable it later without removing the underlying code.
		 *
		 * @param bool $enabled Whether the integration should boot.
		 */
		$enable_wcms = (bool) apply_filters( 'minimal_pos_enable_wcms_stock_integration', false );

		if ( $enable_wcms && class_exists( 'WCMS_Stock' ) && class_exists( 'Minimal_POS_WCMS_Stock_Integration' ) ) {
			Minimal_POS_WCMS_Stock_Integration::instance()->register_hooks();
		}
	}
}
