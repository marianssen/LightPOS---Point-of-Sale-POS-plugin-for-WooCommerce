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
					'role__in'       => [ 'customer', 'subscriber', 'minimal_pos_cashier', 'shop_manager' ],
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
				]
			);

			$ids = is_array( $query->get_results() ) ? array_map( 'absint', $query->get_results() ) : [];
		}

		$offset   = max( 0, ( $page - 1 ) * $per_page );
		$slice    = array_slice( $ids, $offset, $per_page );
		$customers = [];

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
		$customer = new WC_Customer( $customer_id );

		if ( ! $customer->get_id() ) {
			return null;
		}

		$user = get_user_by( 'id', $customer_id );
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

		if ( ! $user instanceof WP_User ) {
			throw new InvalidArgumentException( esc_html__( 'Customer not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$email = sanitize_email( (string) ( $data['email'] ?? $data['billing']['email'] ?? '' ) );

		if ( $email ) {
			$current_email = sanitize_email( (string) $user->user_email );

			if ( $current_email && $email !== $current_email ) {
				throw new InvalidArgumentException( esc_html__( 'Changing the account email of an existing customer is not supported.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
			}
		}

		$this->persist_customer_data( $customer_id, $data );
		return $this->get_customer( $customer_id );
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
				$customer->{$method}( $this->sanitize_customer_field_value( $field, $billing[ $field ] ) );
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
				$customer->{$method}( sanitize_text_field( (string) $shipping[ $field ] ) );
			}
		}

		$customer->save();

		$custom_meta = is_array( $data['custom_meta'] ?? null ) ? $data['custom_meta'] : [];
		$ic    = sanitize_text_field( (string) ( $billing['ic'] ?? '' ) );
		$dic   = sanitize_text_field( (string) ( $billing['dic'] ?? '' ) );
		$icdph = sanitize_text_field( (string) ( $custom_meta['billing_dic_dph'] ?? $billing['icdph'] ?? '' ) );

		update_user_meta( $customer_id, 'billing_ic', $ic );
		update_user_meta( $customer_id, 'billing_dic', $dic );
		update_user_meta( $customer_id, 'billing_dic_dph', $icdph );

		foreach ( $this->get_customer_custom_meta_keys() as $meta_key ) {
			$value = sanitize_text_field( (string) ( $custom_meta[ $meta_key ] ?? '' ) );

			if ( 'billing_ic' === $meta_key ) {
				$value = $ic;
			} elseif ( 'billing_dic' === $meta_key ) {
				$value = $dic;
			} elseif ( 'billing_dic_dph' === $meta_key ) {
				$value = $icdph;
			}

			update_user_meta( $customer_id, $meta_key, $value );
		}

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

		return sanitize_text_field( (string) $value );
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
		$fields = $this->settings->get_customer_meta_fields( false );
		$keys   = [];

		foreach ( $fields as $field ) {
			if ( empty( $field['meta_key'] ) ) {
				continue;
			}

			$keys[] = sanitize_key( (string) $field['meta_key'] );
		}

		return array_values( array_unique( array_filter( $keys ) ) );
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
