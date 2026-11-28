<?php
/**
 * Customer CRUD and search.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles POS customer workflows.
 */
class Minimal_POS_Customer_Service {

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Request-local cache of configured custom meta keys.
	 *
	 * @var string[]|null
	 */
	private ?array $custom_meta_keys = null;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings $settings Settings.
	 */
	public function __construct( Minimal_POS_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Search customers.
	 *
	 * @param string $search Search term.
	 * @param int    $page Page number.
	 * @param int    $per_page Page size.
	 * @return array<string,mixed>
	 */
	public function search_customers( string $search = '', int $page = 1, int $per_page = 20 ): array {
		$ids = [];

		if ( '' !== $search ) {
			$query = new WP_User_Query(
				[
					'number'         => 200,
					'search'         => '*' . esc_attr( $search ) . '*',
					'search_columns' => [ 'user_email', 'user_login', 'display_name' ],
					'fields'         => 'ID',
					'role__in'       => [ 'customer', 'subscriber' ],
					'count_total'    => false,
				]
			);

			$ids = is_array( $query->get_results() ) ? array_map( 'absint', $query->get_results() ) : [];
			$ids = array_merge( $ids, $this->search_customers_by_meta( $search ) );
			$ids = array_values( array_unique( array_filter( $ids ) ) );
		} else {
			$query = new WP_User_Query(
				[
					'number'   => 200,
					'fields'   => 'ID',
					'orderby'  => 'registered',
					'order'    => 'DESC',
					'role__in' => [ 'customer', 'subscriber' ],
					'count_total' => false,
				]
			);

			$ids = is_array( $query->get_results() ) ? array_map( 'absint', $query->get_results() ) : [];
		}

		$offset   = max( 0, ( $page - 1 ) * $per_page );
		$slice    = array_slice( $ids, $offset, $per_page );
		$customers = [];

		// Prime users + all their meta in two queries instead of several per customer
		// (get_user_by, WC_Customer read and custom-meta lookups all hit the cache).
		if ( $slice ) {
			cache_users( $slice );
		}

		foreach ( $slice as $user_id ) {
			$customers[] = $this->get_customer( $user_id );
		}

		return [
			'items'    => array_values( array_filter( $customers ) ),
			'page'     => $page,
			'per_page' => $per_page,
			'has_more' => count( $ids ) > ( $offset + $per_page ),
		];
	}

	/**
	 * Get a customer by user ID.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array<string,mixed>|null
	 */
	public function get_customer( int $customer_id ): ?array {
		$user = get_user_by( 'id', $customer_id );

		if ( ! $this->is_pos_customer( $user ) ) {
			return null;
		}

		$customer = new WC_Customer( $customer_id );

		if ( ! $customer->get_id() ) {
			return null;
		}

		$custom_meta = $this->get_customer_custom_meta_values( $customer_id );

		return [
			'id'           => $customer->get_id(),
			'email'        => (string) $customer->get_email(),
			'display_name' => $user ? (string) $user->display_name : '',
			'billing'      => [
				'first_name' => (string) $customer->get_billing_first_name(),
				'last_name'  => (string) $customer->get_billing_last_name(),
				'company'    => (string) $customer->get_billing_company(),
				'address_1'  => (string) $customer->get_billing_address_1(),
				'address_2'  => (string) $customer->get_billing_address_2(),
				'city'       => (string) $customer->get_billing_city(),
				'postcode'   => (string) $customer->get_billing_postcode(),
				'country'    => (string) $customer->get_billing_country(),
				'state'      => (string) $customer->get_billing_state(),
				'phone'      => (string) $customer->get_billing_phone(),
				'email'      => (string) $customer->get_billing_email(),
				'ic'         => sanitize_text_field( (string) ( $custom_meta['billing_ic'] ?? get_user_meta( $customer_id, 'billing_ic', true ) ) ),
				'dic'        => sanitize_text_field( (string) ( $custom_meta['billing_dic'] ?? get_user_meta( $customer_id, 'billing_dic', true ) ) ),
				'icdph'      => sanitize_text_field( (string) ( $custom_meta['billing_dic_dph'] ?? get_user_meta( $customer_id, 'billing_dic_dph', true ) ) ),
			],
			'custom_meta'   => $custom_meta,
			'shipping'     => [
				'first_name' => (string) $customer->get_shipping_first_name(),
				'last_name'  => (string) $customer->get_shipping_last_name(),
				'company'    => (string) $customer->get_shipping_company(),
				'address_1'  => (string) $customer->get_shipping_address_1(),
				'address_2'  => (string) $customer->get_shipping_address_2(),
				'city'       => (string) $customer->get_shipping_city(),
				'postcode'   => (string) $customer->get_shipping_postcode(),
				'country'    => (string) $customer->get_shipping_country(),
				'state'      => (string) $customer->get_shipping_state(),
			],
		];
	}

	/**
	 * Create a new customer.
	 *
	 * @param array<string,mixed> $data Customer payload.
	 * @return array<string,mixed>
	 */
	public function create_customer( array $data ): array {
		$email = sanitize_email( (string) ( $data['email'] ?? $data['billing']['email'] ?? '' ) );

		if ( ! $email || ! is_email( $email ) ) {
			throw new InvalidArgumentException( esc_html__( 'A valid email is required to create a customer account.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		if ( email_exists( $email ) ) {
			throw new InvalidArgumentException( esc_html__( 'A customer with this email already exists.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$this->suspend_remote_user_sync();

		$username = $this->generate_username_from_email( $email );
		$user_id  = wp_insert_user(
			[
				'user_login' => $username,
				'user_email' => $email,
				'user_pass'  => wp_generate_password( 20, true, true ),
				'role'       => 'customer',
			]
		);

		if ( is_wp_error( $user_id ) ) {
			throw new RuntimeException( esc_html( wp_strip_all_tags( $user_id->get_error_message() ) ) );
		}

		$this->persist_customer_data( (int) $user_id, $data );
		return $this->get_customer( (int) $user_id );
	}

	/**
	 * Update an existing customer.
	 *
	 * @param int                $customer_id Customer ID.
	 * @param array<string,mixed> $data Customer payload.
	 * @return array<string,mixed>
	 */
	public function update_customer( int $customer_id, array $data ): array {
		$user = get_user_by( 'id', $customer_id );

		if ( ! $this->is_pos_customer( $user ) ) {
			throw new InvalidArgumentException( esc_html__( 'Customer not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$email = sanitize_email( (string) ( $data['email'] ?? $data['billing']['email'] ?? '' ) );

		if ( $email ) {
			$current_email = sanitize_email( (string) $user->user_email );

			if ( $current_email && $email !== $current_email ) {
				throw new InvalidArgumentException( esc_html__( 'Changing the account email of an existing customer is not supported.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
			}
		}

		$this->suspend_remote_user_sync();
		$this->persist_customer_data( $customer_id, $data );
		return $this->get_customer( $customer_id );
	}

	/**
	 * Keep WP Remote Users Sync out of POS customer saves.
	 *
	 * That plugin pushes every user create/update/meta change to remote sites and
	 * waits for a security token on each (1 s timeout + 5 s retry), which made POS
	 * customer saves take ~6 s. POS customers do not need to be synced, so its
	 * listeners are detached for the rest of this (POS-only) REST request.
	 *
	 * Disable with: add_filter( 'minimal_pos_skip_remote_user_sync', '__return_false' );
	 *
	 * @return void
	 */
	private function suspend_remote_user_sync(): void {
		global $wp_filter;

		if ( ! class_exists( 'Wprus_Api_Abstract', false ) || ! apply_filters( 'minimal_pos_skip_remote_user_sync', true ) ) {
			return;
		}

		$hooks = [
			'user_register',
			'profile_update',
			'wp_update_user',
			'set_user_role',
			'add_user_role',
			'remove_user_role',
			'wp_set_password',
			'update_user_metadata',
			'add_user_metadata',
			'delete_user_metadata',
			'shutdown',
		];

		foreach ( $hooks as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
				continue;
			}

			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'] ?? null;

					if ( ! is_array( $function ) || ! $function[0] instanceof Wprus_Api_Abstract ) {
						continue;
					}

					// On shutdown only drop the outgoing notifications; leave its
					// unrelated housekeeping (async login/logout queue) alone.
					if ( 'shutdown' === $hook && 'notify_remote' !== $function[1] ) {
						continue;
					}

					remove_filter( $hook, $function, $priority );
				}
			}
		}
	}

	/**
	 * Persist customer fields.
	 *
	 * @param int                $customer_id Customer ID.
	 * @param array<string,mixed> $data Payload.
	 * @return void
	 */
	private function persist_customer_data( int $customer_id, array $data ): void {
		$customer = new WC_Customer( $customer_id );
		$billing  = is_array( $data['billing'] ?? null ) ? $data['billing'] : [];
		$shipping = is_array( $data['shipping'] ?? null ) ? $data['shipping'] : [];

		$billing_map = [
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'postcode',
			'country',
			'state',
			'phone',
			'email',
		];

		foreach ( $billing_map as $field ) {
			$method = 'set_billing_' . $field;
			if ( method_exists( $customer, $method ) && array_key_exists( $field, $billing ) ) {
				// Country is set before state in the map, so the region is resolved against the new country.
				$customer->{$method}( 'state' === $field ? self::normalize_state( (string) $customer->get_billing_country(), $billing[ $field ] ) : $this->sanitize_customer_field_value( $field, $billing[ $field ] ) );
			}
		}

		$shipping_map = [
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'postcode',
			'country',
			'state',
		];

		foreach ( $shipping_map as $field ) {
			$method = 'set_shipping_' . $field;
			if ( method_exists( $customer, $method ) && array_key_exists( $field, $shipping ) ) {
				if ( 'country' === $field ) {
					$customer->{$method}( self::normalize_country( $shipping[ $field ] ) );
				} elseif ( 'state' === $field ) {
					$customer->{$method}( self::normalize_state( (string) $customer->get_shipping_country(), $shipping[ $field ] ) );
				} else {
					$customer->{$method}( sanitize_text_field( (string) $shipping[ $field ] ) );
				}
			}
		}

		// WC_Customer::save() always runs wp_update_user(), which fires profile_update and
		// every listener on it (analytics lookup, Wordfence, Remote Users Sync, ...). Skip it
		// when the core/billing/shipping fields did not actually change.
		if ( $customer->get_changes() ) {
			$customer->save();
		}

		$custom_meta = is_array( $data['custom_meta'] ?? null ) ? $data['custom_meta'] : [];

		// IČ/DIČ/IČ DPH are configurable custom fields (billing_ic, billing_dic,
		// billing_dic_dph) and the POS form submits them under `custom_meta`. Prefer that
		// value, fall back to the legacy `billing[ic|dic|icdph]` keys, and never overwrite
		// a stored value when the request did not send the field at all.
		$legacy = [
			'billing_ic'      => 'ic',
			'billing_dic'     => 'dic',
			'billing_dic_dph' => 'icdph',
		];

		$resolved = [];

		foreach ( $legacy as $meta_key => $billing_key ) {
			if ( array_key_exists( $meta_key, $custom_meta ) ) {
				$resolved[ $meta_key ] = sanitize_text_field( (string) $custom_meta[ $meta_key ] );
			} elseif ( array_key_exists( $billing_key, $billing ) ) {
				$resolved[ $meta_key ] = sanitize_text_field( (string) $billing[ $billing_key ] );
			}
		}

		foreach ( $resolved as $meta_key => $value ) {
			update_user_meta( $customer_id, $meta_key, $value );
		}

		foreach ( $this->get_customer_custom_meta_keys() as $meta_key ) {
			if ( isset( $resolved[ $meta_key ] ) || ! array_key_exists( $meta_key, $custom_meta ) ) {
				continue;
			}

			update_user_meta( $customer_id, $meta_key, sanitize_text_field( (string) $custom_meta[ $meta_key ] ) );
		}
	}

	/**
	 * Whether a user is an eligible POS customer record.
	 *
	 * POS customer management must not expose or mutate staff accounts.
	 *
	 * @param WP_User|false $user WordPress user object.
	 * @return bool
	 */
	private function is_pos_customer( $user ): bool {
		if ( ! $user instanceof WP_User ) {
			return false;
		}

		return (bool) array_intersect( [ 'customer', 'subscriber' ], (array) $user->roles );
	}

	/**
	 * Sanitize a billing/customer field before it is persisted.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw field value.
	 * @return string
	 */
	private function sanitize_customer_field_value( string $field, $value ): string {
		if ( 'email' === $field ) {
			return sanitize_email( (string) $value );
		}

		if ( 'country' === $field ) {
			return self::normalize_country( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Map a POS customer (user) meta key to the order meta key used for it.
	 *
	 * @param string $meta_key Customer (user) meta key.
	 * @return string
	 */
	public static function get_order_meta_key( string $meta_key ): string {
		$meta_key = sanitize_key( $meta_key );

		if ( '' === $meta_key || '_' === $meta_key[0] ) {
			return $meta_key;
		}

		// Same rule as WC_Checkout::create_order(): billing_/shipping_ fields
		// without a native order setter are stored on the order with a leading
		// underscore (user meta billing_ic -> order meta _billing_ic). That is
		// where WooCommerce, WPify Woo and invoice plugins read them.
		return preg_match( '/^(billing|shipping)_/', $meta_key ) ? '_' . $meta_key : $meta_key;
	}

	/**
	 * Read a customer field from an order, falling back to the unprefixed key
	 * that LightPOS stored before order keys followed the WooCommerce convention.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $meta_key Customer (user) meta key.
	 * @return string
	 */
	public static function get_order_customer_meta( WC_Order $order, string $meta_key ): string {
		$order_key = self::get_order_meta_key( $meta_key );
		$value     = (string) $order->get_meta( $order_key, true );

		if ( '' === $value && $order_key !== $meta_key ) {
			$value = (string) $order->get_meta( $meta_key, true );
		}

		return $value;
	}

	/**
	 * Write a customer field to an order under its WooCommerce order meta key
	 * and drop the legacy unprefixed copy.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $meta_key Customer (user) meta key.
	 * @param string   $value    Value.
	 * @return void
	 */
	public static function set_order_customer_meta( WC_Order $order, string $meta_key, string $value ): void {
		$order_key = self::get_order_meta_key( $meta_key );

		if ( '' === $order_key ) {
			return;
		}

		$order->update_meta_data( $order_key, $value );

		if ( $order_key !== $meta_key && $order->meta_exists( $meta_key ) ) {
			$order->delete_meta_data( $meta_key );
		}
	}

	/**
	 * Normalize a region to the WooCommerce state code for its country.
	 *
	 * Accepts a code or a region name (values typed into the old free-text
	 * field). Countries without a WooCommerce region list, and unrecognised
	 * values, are kept as entered.
	 *
	 * @param string $country ISO country code.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public static function normalize_state( string $country, $value ): string {
		$value = trim( sanitize_text_field( (string) $value ) );

		if ( '' === $value || '' === $country || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $value;
		}

		$states = WC()->countries->get_states( $country );
		if ( ! is_array( $states ) || ! $states ) {
			return $value;
		}

		$code = strtoupper( $value );
		if ( isset( $states[ $code ] ) ) {
			return $code;
		}

		$needle = mb_strtolower( $value );
		foreach ( $states as $state_code => $name ) {
			if ( mb_strtolower( html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) ) === $needle ) {
				return (string) $state_code;
			}
		}

		return $value;
	}

	/**
	 * Normalize a country value to the ISO code WooCommerce expects (see normalize_state() for regions).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_country( $value ): string {
		$value = trim( sanitize_text_field( (string) $value ) );

		if ( '' === $value || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $value;
		}

		$countries = (array) WC()->countries->get_countries();
		$code      = strtoupper( $value );

		if ( isset( $countries[ $code ] ) ) {
			return $code;
		}

		$needle = mb_strtolower( $value );

		foreach ( $countries as $country_code => $name ) {
			if ( mb_strtolower( html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) ) === $needle ) {
				return (string) $country_code;
			}
		}

		return $value;
	}

	/**
	 * Search customers through meta fields.
	 *
	 * @param string $search Search term.
	 * @return int[]
	 */
	private function search_customers_by_meta( string $search ): array {
		global $wpdb;

		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$meta_keys = array_values(
			array_unique(
				array_merge(
					[ 'billing_phone', 'billing_company', 'billing_ic', 'billing_dic', 'billing_dic_dph' ],
					$this->get_customer_custom_meta_keys()
				)
			)
		);
		$sql_keys  = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$meta_sql  = "
			SELECT DISTINCT user_id
			FROM {$wpdb->usermeta}
			WHERE meta_key IN ( {$sql_keys} )
				AND meta_value LIKE %s
		";

		$cache_key = 'customer_meta_search:' . md5( wp_json_encode( [ $meta_keys, $like ] ) );
		$results   = wp_cache_get( $cache_key, 'minimal_pos' );

		if ( false === $results ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Dynamic placeholder count is prepared here and cached immediately.
			$results = $wpdb->get_col( $wpdb->prepare( $meta_sql, array_merge( $meta_keys, [ $like ] ) ) );
			wp_cache_set( $cache_key, $results, 'minimal_pos', MINUTE_IN_SECONDS );
		}

		return is_array( $results ) ? array_map( 'absint', $results ) : [];
	}

	/**
	 * Generate a unique username.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private function generate_username_from_email( string $email ): string {
		$base = sanitize_user( current( explode( '@', $email ) ), true );
		$base = $base ? $base : 'customer';
		$user = $base;
		$i    = 1;

		while ( username_exists( $user ) ) {
			$user = $base . $i;
			++$i;
		}

		return $user;
	}

	/**
	 * Get configured POS customer meta keys.
	 *
	 * @return string[]
	 */
	private function get_customer_custom_meta_keys(): array {
		if ( null !== $this->custom_meta_keys ) {
			return $this->custom_meta_keys;
		}

		$fields = $this->settings->get_customer_meta_fields( false );
		$keys   = [];

		foreach ( $fields as $field ) {
			if ( empty( $field['meta_key'] ) ) {
				continue;
			}

			$keys[] = sanitize_key( (string) $field['meta_key'] );
		}

		$this->custom_meta_keys = array_values( array_unique( array_filter( $keys ) ) );

		return $this->custom_meta_keys;
	}

	/**
	 * Get configured POS customer meta values for one customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array<string,string>
	 */
	private function get_customer_custom_meta_values( int $customer_id ): array {
		$values = [];

		foreach ( $this->get_customer_custom_meta_keys() as $meta_key ) {
			$values[ $meta_key ] = sanitize_text_field( (string) get_user_meta( $customer_id, $meta_key, true ) );
		}

		return $values;
	}
}
