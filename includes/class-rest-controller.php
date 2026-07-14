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
	 * @return WP_REST_Response
	 */
	public function get_config(): WP_REST_Response {
		return rest_ensure_response(
			[
				'filters'                => $this->product_repository->get_filter_options(),
				'currencies'             => $this->currency_manager->get_available_currencies(),
				'current_currency'       => $this->currency_manager->get_current_currency(),
				'currency_source'        => $this->currency_manager->get_source_key(),
				'payment_methods'        => $this->checkout_service->get_payment_methods(),
				'order_statuses'         => $this->order_service->get_status_options(),
				'settings'               => [
					'products_per_page'     => max( 50, (int) $this->settings->get( 'products_per_page' ) ),
					'default_stock_status'  => (string) $this->settings->get( 'default_stock_status' ),
					'guest_checkout'        => 'yes' === $this->settings->get( 'guest_checkout' ),
					'send_receipt_default'  => 'yes' === $this->settings->get( 'send_receipt_default' ),
					'allow_currency_switch' => 'yes' === $this->settings->get( 'allow_currency_switch' ),
					'receipt_printing'      => 'yes' === $this->settings->get( 'receipt_printing' ),
				],
			]
		);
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
		$cart = $this->cart_service->get_cart_data();
		if ( ! empty( $cart['selected_customer_id'] ) ) {
			$cart['selected_customer'] = $this->customer_service->get_customer( (int) $cart['selected_customer_id'] );
		}

		return rest_ensure_response( $cart );
	}

	/**
	 * Set current currency.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function set_currency( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->cart_service->set_currency( (string) $request->get_param( 'currency' ) )
		);
	}

	/**
	 * Set selected customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function set_customer( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->cart_service->set_selected_customer_id( absint( $request->get_param( 'customer_id' ) ) )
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
	 * @return WP_REST_Response
	 */
	public function apply_coupon( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response(
			$this->cart_service->apply_coupon( (string) $request->get_param( 'code' ) )
		);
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
				max( 1, min( 50, absint( $request->get_param( 'per_page' ) ) ) )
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
			return rest_ensure_response( $this->customer_service->create_customer( $request->get_json_params() ) );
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
			return rest_ensure_response(
				$this->customer_service->update_customer(
					absint( $request['id'] ),
					$request->get_json_params()
				)
			);
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_customer_update_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
	}

	/**
	 * Checkout.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function checkout( WP_REST_Request $request ) {
		try {
			return rest_ensure_response( $this->checkout_service->checkout( $request->get_json_params() ) );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'minimal_pos_checkout_failed', $throwable->getMessage(), [ 'status' => 400 ] );
		}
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
		return current_user_can( 'minimal_pos_access' );
	}

	/**
	 * Cart capability check.
	 *
	 * @return bool
	 */
	public function can_manage_cart(): bool {
		return current_user_can( 'minimal_pos_manage_cart' );
	}

	/**
	 * Discount capability check.
	 *
	 * @return bool
	 */
	public function can_apply_discounts(): bool {
		return current_user_can( 'minimal_pos_manage_cart' ) && current_user_can( 'minimal_pos_apply_discounts' );
	}

	/**
	 * Fee or discount creation capability check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_add_fee_line( WP_REST_Request $request ): bool {
		if ( ! current_user_can( 'minimal_pos_manage_cart' ) ) {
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
		if ( ! current_user_can( 'minimal_pos_manage_cart' ) ) {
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
		return current_user_can( 'minimal_pos_manage_cart' ) && current_user_can( 'minimal_pos_add_shipping' );
	}

	/**
	 * Customer capability check.
	 *
	 * @return bool
	 */
	public function can_manage_customers(): bool {
		return current_user_can( 'minimal_pos_manage_customers' );
	}

	/**
	 * Order capability check.
	 *
	 * @return bool
	 */
	public function can_manage_orders(): bool {
		return current_user_can( 'minimal_pos_manage_orders' );
	}

	/**
	 * Checkout capability check.
	 *
	 * @return bool
	 */
	public function can_checkout(): bool {
		return current_user_can( 'minimal_pos_checkout' );
	}

	/**
	 * Receipt capability check.
	 *
	 * @return bool
	 */
	public function can_send_receipts(): bool {
		return current_user_can( 'minimal_pos_send_receipts' );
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
