<?php
/**
 * POS REST API.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers REST routes for POS frontend actions.
 */
class Minimal_POS_REST_Controller {

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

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
	 * Currency manager.
	 *
	 * @var Minimal_POS_Currency_Manager
	 */
	private Minimal_POS_Currency_Manager $currency_manager;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings           $settings Settings.
	 * @param Minimal_POS_Product_Repository $product_repository Product repository.
	 * @param Minimal_POS_Cart_Service       $cart_service Cart service.
	 * @param Minimal_POS_Customer_Service   $customer_service Customer service.
	 * @param Minimal_POS_Checkout_Service   $checkout_service Checkout service.
	 * @param Minimal_POS_Order_Service      $order_service Order service.
	 * @param Minimal_POS_Currency_Manager   $currency_manager Currency manager.
	 */
	public function __construct(
		Minimal_POS_Settings $settings,
		Minimal_POS_Product_Repository $product_repository,
		Minimal_POS_Cart_Service $cart_service,
		Minimal_POS_Customer_Service $customer_service,
		Minimal_POS_Checkout_Service $checkout_service,
		Minimal_POS_Order_Service $order_service,
		Minimal_POS_Currency_Manager $currency_manager
	) {
		$this->settings           = $settings;
		$this->product_repository = $product_repository;
		$this->cart_service       = $cart_service;
		$this->customer_service   = $customer_service;
		$this->checkout_service   = $checkout_service;
		$this->order_service      = $order_service;
		$this->currency_manager   = $currency_manager;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );

		// The POS calls POST /background/dispatch after checkout, so add-ons can
		// queue jobs without starting the runner inside the checkout request.
		add_filter( 'minimal_pos_dispatches_background_jobs', '__return_true' );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'minimal-pos/v1',
			'/config',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_config' ],
				'permission_callback' => [ $this, 'can_access_pos' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/products',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_products' ],
				'permission_callback' => [ $this, 'can_access_pos' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/products/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_product_detail' ],
				'permission_callback' => [ $this, 'can_access_pos' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_cart' ],
				'permission_callback' => [ $this, 'can_access_pos' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/clear',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'clear_cart' ],
				'permission_callback' => [ $this, 'can_manage_cart' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/currency',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'set_currency' ],
				'permission_callback' => [ $this, 'can_access_pos' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/customer',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'set_customer' ],
				'permission_callback' => [ $this, 'can_manage_customers' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/items',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_cart_item' ],
				'permission_callback' => [ $this, 'can_manage_cart' ],
			]
		);

		register_rest_route( 'minimal-pos/v1', '/cart/custom-items', [
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => [ $this, 'add_custom_cart_item' ],
			'permission_callback' => [ $this, 'can_manage_cart' ],
		] );

		register_rest_route(
			'minimal-pos/v1',
			'/cart/items/(?P<key>[\w]+)',
			[
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_cart_item' ],
					'permission_callback' => [ $this, 'can_manage_cart' ],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'remove_cart_item' ],
					'permission_callback' => [ $this, 'can_manage_cart' ],
				],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/coupons',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'apply_coupon' ],
				'permission_callback' => [ $this, 'can_apply_discounts' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/coupons/(?P<code>[\w\-]+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'remove_coupon' ],
				'permission_callback' => [ $this, 'can_apply_discounts' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/fees',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_fee_line' ],
				'permission_callback' => [ $this, 'can_add_fee_line' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/fees/(?P<id>[\w\-]+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'remove_fee_line' ],
				'permission_callback' => [ $this, 'can_remove_fee_line' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/shipping',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'add_shipping_line' ],
				'permission_callback' => [ $this, 'can_add_shipping' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/cart/shipping/(?P<id>[\w\-]+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'remove_shipping_line' ],
				'permission_callback' => [ $this, 'can_add_shipping' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/customers',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'search_customers' ],
					'permission_callback' => [ $this, 'can_manage_customers' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_customer' ],
					'permission_callback' => [ $this, 'can_manage_customers' ],
				],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/customers/(?P<id>\d+)',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_customer' ],
					'permission_callback' => [ $this, 'can_manage_customers' ],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_customer' ],
					'permission_callback' => [ $this, 'can_manage_customers' ],
				],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/checkout',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'checkout' ],
				'permission_callback' => [ $this, 'can_checkout' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/background/dispatch',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'dispatch_background_jobs' ],
				'permission_callback' => [ $this, 'can_checkout' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_orders' ],
				'permission_callback' => [ $this, 'can_manage_orders' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_order' ],
				'permission_callback' => [ $this, 'can_manage_orders' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders/(?P<id>\d+)/customer',
			[
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'update_order_customer' ],
				'permission_callback' => [ $this, 'can_manage_orders' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders/(?P<id>\d+)/cancel',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'cancel_order' ],
				'permission_callback' => [ $this, 'can_manage_orders' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders/(?P<id>\d+)/refund',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'refund_order' ],
				'permission_callback' => [ $this, 'can_manage_orders' ],
			]
		);

		register_rest_route(
			'minimal-pos/v1',
			'/orders/(?P<id>\d+)/send-receipt',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'send_receipt' ],
				'permission_callback' => [ $this, 'can_send_receipts' ],
			]
		);
	}

	/**
	 * Get config payload.
	 *
	 * The filter vocabularies (categories, tags, brands, languages, locations) are
	 * already embedded in the server-rendered POS page, so they are only built here
	 * on request via `?include_filters=1`.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return WP_REST_Response
	 */
	public function get_config( ?WP_REST_Request $request = null ): WP_REST_Response {
		$include_filters = $request instanceof WP_REST_Request && rest_sanitize_boolean( $request->get_param( 'include_filters' ) );

		$config = [
				'currencies'             => $this->currency_manager->get_available_currencies(),
				'current_currency'       => $this->currency_manager->get_current_currency(),
				'currency_source'        => $this->currency_manager->get_source_key(),
				'payment_methods'        => $this->checkout_service->get_payment_methods(),
				'order_statuses'         => $this->order_service->get_status_options(),
				'settings'               => [
					'products_per_page'     => max( 50, (int) $this->settings->get( 'products_per_page' ) ),
					'default_stock_status'  => (string) $this->settings->get( 'default_stock_status' ),
					'guest_checkout'        => 'yes' === $this->settings->get( 'guest_checkout' ),
					'allow_currency_switch' => 'yes' === $this->settings->get( 'allow_currency_switch' ),
					'receipt_printing'      => 'yes' === $this->settings->get( 'receipt_printing' ),
				],
				'custom_product_tax_rates' => $this->get_custom_product_tax_rates(),
		];

		if ( $include_filters ) {
			$config = [ 'filters' => $this->product_repository->get_filter_options() ] + $config;
		}

		return rest_ensure_response( $config );
	}

	private function get_custom_product_tax_rates(): array {
		$rates = [];
		foreach ( array_merge( [ '' ], WC_Tax::get_tax_class_slugs() ) as $tax_class ) {
			foreach ( (array) WC_Tax::get_rates_for_tax_class( $tax_class ) as $rate ) {
				$label = sprintf( '%s%% — %s', wc_format_decimal( $rate->tax_rate, 2 ), $rate->tax_rate_name ?: __( 'VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
				// WooCommerce stores one row per country/region; the POS only submits the
				// tax class, so identical entries are listed once.
				$rates[ $tax_class . '|' . $label ] = [ 'tax_class' => $tax_class, 'label' => $label ];
			}
		}
		$rates = array_values( $rates );
		return $rates ?: [ [ 'tax_class' => '', 'label' => __( 'No VAT rate', 'lightpos-point-of-sale-pos-for-woocommerce' ) ] ];
	}

	/**
	 * Get POS orders.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_orders( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->order_service->get_orders(
				[
					'search'   => $request->get_param( 'search' ),
					'status'   => $request->get_param( 'status' ),
					'page'     => $request->get_param( 'page' ),
					'per_page' => $request->get_param( 'per_page' ),
				]
			)
		);
	}

	/**
	 * Get one POS order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_order( WP_REST_Request $request ) {
		$order = $this->order_service->get_order( absint( $request['id'] ) );

		if ( ! $order ) {
			return new WP_Error( 'minimal_pos_order_not_found', __( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( $order );
	}

	/**
	 * Get products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_products( WP_REST_Request $request ): WP_REST_Response {
		$data = $this->product_repository->get_products(
			[
				'search'       => $request->get_param( 'search' ),
				'stock_status' => $request->get_param( 'stock_status' ),
				'page'         => $request->get_param( 'page' ),
				'cursor'       => (string) $request->get_param( 'cursor' ),
				'per_page'     => $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : max( 50, (int) $this->settings->get( 'products_per_page' ) ),
				'category'     => $request->get_param( 'category' ),
				'brand'        => $request->get_param( 'brand' ),
				'tag'          => $request->get_param( 'tag' ),
				'location'     => $request->get_param( 'location' ),
				'language'     => $request->get_param( 'language' ),
				'sort'         => $request->get_param( 'sort' ),
			]
		);

		return rest_ensure_response( $data );
	}

	/**
	 * Get product detail.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_product_detail( WP_REST_Request $request ) {
		$product = $this->product_repository->get_product_detail(
			absint( $request['id'] ),
			sanitize_text_field( (string) $request->get_param( 'stock_status' ) )
		);

		if ( ! $product ) {
			return new WP_Error( 'minimal_pos_product_not_found', __( 'Product not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( $product );
	}

	/**
	 * Get cart payload.
	 *
	 * @return WP_REST_Response
	 */
	public function get_cart(): WP_REST_Response {
		return rest_ensure_response( $this->with_selected_customer( $this->cart_service->get_cart_data() ) );
	}

	/**
	 * Attach the full selected customer record to a serialized cart.
	 *
	 * @param array<string,mixed> $cart Serialized cart.
	 * @return array<string,mixed>
	 */
	private function with_selected_customer( array $cart ): array {
		if ( ! empty( $cart['selected_customer_id'] ) ) {
			$cart['selected_customer'] = $this->customer_service->get_customer( (int) $cart['selected_customer_id'] );
		}

		return $cart;
	}

	/**
	 * Clear the active POS sale.
	 *
	 * @return WP_REST_Response
	 */
	public function clear_cart(): WP_REST_Response {
		$this->cart_service->clear_pos_state();
		return $this->get_cart();
	}

	/**
	 * Set current currency.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function set_currency( WP_REST_Request $request ): WP_REST_Response {
		try {
			return rest_ensure_response(
				$this->cart_service->set_currency( (string) $request->get_param( 'currency' ) )
			);
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error(
				'minimal_pos_currency_switch_failed',
				$exception->getMessage(),
				[ 'status' => 400 ]
			);
		}
	}

	/**
	 * Set selected customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function set_customer( WP_REST_Request $request ): WP_REST_Response {
		// Same payload as GET /cart, so the client can apply it directly instead of
		// following up with a second cart request (and a second totals calculation).
		return rest_ensure_response(
			$this->with_selected_customer(
				$this->cart_service->set_selected_customer_id( absint( $request->get_param( 'customer_id' ) ) )
			)
		);
	}

	/**
	 * Add cart item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_cart_item( WP_REST_Request $request ) {
		try {
			$result = $this->cart_service->add_item(
				absint( $request->get_param( 'product_id' ) ),
				absint( $request->get_param( 'quantity' ) ),
				absint( $request->get_param( 'variation_id' ) ),
				(array) $request->get_param( 'variation' ),
				(array) $request->get_param( 'cart_item_data' ),
				! empty( $request->get_param( 'allow_overstock' ) )
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return rest_ensure_response( $result );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_cart_error', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	public function add_custom_cart_item( WP_REST_Request $request ) {
		try {
			return rest_ensure_response( $this->cart_service->add_custom_item( (string) $request->get_param( 'title' ), (string) $request->get_param( 'sku' ), (float) $request->get_param( 'price' ), (string) $request->get_param( 'tax_class' ) ) );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_custom_product_error', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Update cart item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_cart_item( WP_REST_Request $request ) {
		try {
			$result = $this->cart_service->update_item(
				(string) $request['key'],
				absint( $request->get_param( 'quantity' ) ),
				! empty( $request->get_param( 'allow_overstock' ) )
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return rest_ensure_response( $result );
		} catch ( Throwable $throwable ) {
			return rest_ensure_response(
				new WP_Error( 'minimal_pos_cart_error', $throwable->getMessage(), [ 'status' => 400 ] )
			);
		}
	}

	/**
	 * Remove cart item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function remove_cart_item( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->cart_service->remove_item( (string) $request['key'] )
		);
	}

	/**
	 * Apply coupon.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply_coupon( WP_REST_Request $request ) {
		try {
			return rest_ensure_response(
				$this->cart_service->apply_coupon( (string) $request->get_param( 'code' ) )
			);
		} catch ( Throwable $throwable ) {
			return rest_ensure_response(
				new WP_Error( 'minimal_pos_coupon_error', $throwable->getMessage(), [ 'status' => 400 ] )
			);
		}
	}

	/**
	 * Remove coupon.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function remove_coupon( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->cart_service->remove_coupon( (string) $request['code'] )
		);
	}

	/**
	 * Add fee line.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function add_fee_line( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( $this->cart_service->add_fee_line( $request->get_json_params() ) );
	}

	/**
	 * Remove fee line.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function remove_fee_line( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( $this->cart_service->remove_fee_line( (string) $request['id'] ) );
	}

	/**
	 * Add shipping line.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function add_shipping_line( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( $this->cart_service->add_shipping_line( $request->get_json_params() ) );
	}

	/**
	 * Remove shipping line.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function remove_shipping_line( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( $this->cart_service->remove_shipping_line( (string) $request['id'] ) );
	}

	/**
	 * Search customers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function search_customers( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->customer_service->search_customers(
				sanitize_text_field( (string) $request->get_param( 'search' ) ),
				max( 1, absint( $request->get_param( 'page' ) ) ),
				max( 1, min( 50, absint( $request->get_param( 'per_page' ) ?: 20 ) ) )
			)
		);
	}

	/**
	 * Get customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_customer( WP_REST_Request $request ) {
		$customer = $this->customer_service->get_customer( absint( $request['id'] ) );
		if ( ! $customer ) {
			return new WP_Error( 'minimal_pos_customer_not_found', __( 'Customer not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( $customer );
	}

	/**
	 * Create customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_customer( WP_REST_Request $request ) {
		try {
			$customer = $this->customer_service->create_customer( $request->get_json_params() );
			return rest_ensure_response( $this->maybe_select_saved_customer( $request, $customer ) );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_customer_create_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Update customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_customer( WP_REST_Request $request ) {
		try {
			$customer = $this->customer_service->update_customer(
				absint( $request['id'] ),
				$request->get_json_params()
			);
			return rest_ensure_response( $this->maybe_select_saved_customer( $request, $customer ) );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_customer_update_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Optionally select a just-saved customer in the POS cart in the same request.
	 *
	 * When the client sends `select_customer: true`, the response becomes
	 * `{ customer, cart }` (cart shaped like GET /cart), saving the follow-up
	 * POST /cart/customer round-trip and a second WordPress bootstrap. Without the
	 * flag the response is the plain customer record, as before.
	 *
	 * @param WP_REST_Request     $request Request.
	 * @param array<string,mixed> $customer Saved customer record.
	 * @return array<string,mixed>
	 */
	private function maybe_select_saved_customer( WP_REST_Request $request, array $customer ): array {
		if ( ! rest_sanitize_boolean( $request->get_param( 'select_customer' ) ) || empty( $customer['id'] ) ) {
			return $customer;
		}

		$cart                      = $this->cart_service->set_selected_customer_id( (int) $customer['id'] );
		$cart['selected_customer'] = $customer;

		return [
			'customer' => $customer,
			'cart'     => $cart,
		];
	}

	/**
	 * Checkout.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function checkout( WP_REST_Request $request ) {
		// Keep loopback requests out of the request the cashier waits for. WP-Cron's
		// spawn is a "non-blocking" HTTP request to this site that can still take
		// ~1 s; it runs on the next request instead (the POS reloads the cart and
		// products right after checkout). Background jobs queued during checkout
		// (EET, notifications) are started by POST /background/dispatch.
		remove_action( 'shutdown', '_wp_cron' );

		try {
			return rest_ensure_response( $this->checkout_service->checkout( $request->get_json_params() ) );
		} catch ( Minimal_POS_Tax_Guard_Exception $exception ) {
			return new WP_Error(
				'minimal_pos_tax_unavailable',
				$exception->getMessage(),
				[
					'status' => 409,
					'items'  => $exception->get_item_names(),
				]
			);
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_checkout_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Start Action Scheduler now for jobs queued during checkout.
	 *
	 * Called by the POS right after the order-complete screen is shown, so the
	 * loopback request that starts the background runner is paid here instead of
	 * inside the checkout request. If this call never happens (closed tab), the
	 * jobs still run on the next WP-Cron tick.
	 *
	 * @return WP_REST_Response
	 */
	public function dispatch_background_jobs(): WP_REST_Response {
		$dispatched = false;

		if ( class_exists( 'ActionScheduler' ) && class_exists( 'ActionScheduler_AsyncRequest_QueueRunner' ) ) {
			try {
				( new ActionScheduler_AsyncRequest_QueueRunner( ActionScheduler::store() ) )->maybe_dispatch();
				$dispatched = true;
			} catch ( Throwable $throwable ) {
				$dispatched = false;
			}
		}

		return rest_ensure_response( [ 'dispatched' => $dispatched ] );
	}

	/**
	 * Send receipt.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_receipt( WP_REST_Request $request ) {
		try {
			return rest_ensure_response(
				$this->order_service->send_invoice(
					absint( $request['id'] ),
					sanitize_email( (string) $request->get_param( 'email' ) )
				)
			);
		} catch ( Throwable $throwable ) {
			// Intentionally enabled while diagnosing invoice-send failures. Do not
			// include the recipient address here: PHP's error log is not a secure
			// store for customer data.
			error_log(
				sprintf(
					'LightPOS send-receipt failed for order %d: %s in %s:%d%s%s',
					absint( $request['id'] ),
					$throwable->getMessage(),
					$throwable->getFile(),
					$throwable->getLine(),
					PHP_EOL,
					$throwable->getTraceAsString()
				)
			);

			return new WP_Error( 'minimal_pos_receipt_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Update POS order customer details.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_order_customer( WP_REST_Request $request ) {
		try {
			return rest_ensure_response(
				$this->order_service->update_order_customer(
					absint( $request['id'] ),
					$request->get_json_params()
				)
			);
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_order_customer_update_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Cancel POS order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel_order( WP_REST_Request $request ) {
		try {
			return rest_ensure_response( $this->order_service->cancel_order( absint( $request['id'] ) ) );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_order_cancel_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Refund POS order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function refund_order( WP_REST_Request $request ) {
		try {
			return rest_ensure_response(
				$this->order_service->refund_order(
					absint( $request['id'] ),
					$request->get_json_params()
				)
			);
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_order_refund_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Access check.
	 *
	 * @return bool
	 */
	public function can_access_pos(): bool {
		$can_access = $this->is_pos_enabled() && current_user_can( 'minimal_pos_access' );

		if ( $can_access ) {
			// Product endpoints do not otherwise need the cart, but they must share
			// the active register currency with cart and checkout endpoints.
			$this->cart_service->ensure_context();
		}

		return $can_access;
	}

	/**
	 * Cart capability check.
	 *
	 * @return bool
	 */
	public function can_manage_cart(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_manage_cart' );
	}

	/**
	 * Discount capability check.
	 *
	 * @return bool
	 */
	public function can_apply_discounts(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_manage_cart' ) && current_user_can( 'minimal_pos_apply_discounts' );
	}

	/**
	 * Fee or discount creation capability check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_add_fee_line( WP_REST_Request $request ): bool {
		if ( ! $this->is_pos_enabled() || ! current_user_can( 'minimal_pos_manage_cart' ) ) {
			return false;
		}

		$type = sanitize_key( (string) $request->get_param( 'type' ) );

		if ( 'discount' === $type ) {
			return current_user_can( 'minimal_pos_apply_discounts' );
		}

		return current_user_can( 'minimal_pos_add_fees' );
	}

	/**
	 * Fee or discount removal capability check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_remove_fee_line( WP_REST_Request $request ): bool {
		if ( ! $this->is_pos_enabled() || ! current_user_can( 'minimal_pos_manage_cart' ) ) {
			return false;
		}

		$line = $this->get_fee_line_by_id( (string) $request['id'] );

		if ( isset( $line['type'] ) && 'discount' === $line['type'] ) {
			return current_user_can( 'minimal_pos_apply_discounts' );
		}

		return current_user_can( 'minimal_pos_add_fees' );
	}

	/**
	 * Shipping capability check.
	 *
	 * @return bool
	 */
	public function can_add_shipping(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_manage_cart' ) && current_user_can( 'minimal_pos_add_shipping' );
	}

	/**
	 * Customer capability check.
	 *
	 * @return bool
	 */
	public function can_manage_customers(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_manage_customers' );
	}

	/**
	 * Order capability check.
	 *
	 * @return bool
	 */
	public function can_manage_orders(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_manage_orders' );
	}

	/**
	 * Checkout capability check.
	 *
	 * @return bool
	 */
	public function can_checkout(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_checkout' );
	}

	/**
	 * Receipt capability check.
	 *
	 * @return bool
	 */
	public function can_send_receipts(): bool {
		return $this->is_pos_enabled() && current_user_can( 'minimal_pos_send_receipts' );
	}

	/**
	 * Whether POS requests are currently enabled.
	 *
	 * @return bool
	 */
	private function is_pos_enabled(): bool {
		return 'yes' === $this->settings->get( 'enabled' );
	}

	/**
	 * Find one fee or discount line by ID.
	 *
	 * @param string $line_id Fee line ID.
	 * @return array<string,mixed>|null
	 */
	private function get_fee_line_by_id( string $line_id ): ?array {
		foreach ( $this->cart_service->get_fee_lines() as $line ) {
			if ( isset( $line['id'] ) && $line_id === (string) $line['id'] ) {
				return $line;
			}
		}

		return null;
	}
}
