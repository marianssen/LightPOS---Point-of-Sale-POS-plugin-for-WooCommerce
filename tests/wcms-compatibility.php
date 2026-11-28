<?php
/** Run through WCMS tests/stock-lifecycle.php; all fixtures use its enclosing rollback. */
if (!function_exists('check_stock') || !class_exists('WCMS_Inventory')) {
	exit(1);
}
(static function (): void {
	global $wpdb;
	$admin_recipients = get_field('completed_order_admin_emails', 'option');
	update_field('field_68acc4b44cb17', [['field_68acc4f94cb18' => 'pos-admin-test@example.invalid']], 'option');
	$admin_messages = [];
	$admin_mail = static function ($result, $args) use (&$admin_messages) {
		if (in_array('pos-admin-test@example.invalid', (array) $args['to'], true)) {
			$admin_messages[] = $args['message'];
		}
		return true;
	};
	add_filter('pre_wp_mail', $admin_mail, PHP_INT_MAX, 2);
	$no_document = static fn() => false;
	add_filter('wpo_wcpdf_document_is_allowed', $no_document, PHP_INT_MAX);
	add_filter('pre_http_request', static fn() => new WP_Error('test_no_network', 'Network disabled during stock regression.'), PHP_INT_MAX);
	$stock = WCMS_Stock::instance();
	$a = WCMS_Location::instance()->insert(['name' => 'LightPOS regression A', 'slug' => uniqid('lp-a-')]);
	$b = WCMS_Location::instance()->insert(['name' => 'LightPOS regression B', 'slug' => uniqid('lp-b-')]);
	$product = new WC_Product_Simple();
	$product->set_name('LightPOS stock compatibility regression');
	$product->set_status('publish');
	$product->set_regular_price(10);
	$product->set_virtual(true);
	$product->save();
	$pid = $product->get_id();
	$stock->update_product_mode($pid, 'locations');
	$stock->set_quantity($a, $pid, 0, 10);
	$stock->set_quantity($b, $pid, 0, 10);
	$settings = new Minimal_POS_Settings();
	$currency = new Minimal_POS_Currency_Manager($settings);
	$cart = new Minimal_POS_Cart_Service($settings, $currency);
	$checkout = new Minimal_POS_Checkout_Service($settings, $currency, $cart, new Minimal_POS_Customer_Service($settings), new Minimal_POS_Email_Service());
	$orders = new Minimal_POS_Order_Service($settings, new Minimal_POS_Email_Service());
	$integration = Minimal_POS_WCMS_Stock_Integration::instance();
	$integration->register_hooks();
	$cart->clear_pos_state();
	$qty = static fn($loc) => $stock->get_quantity($loc, $pid, 0);
	$completed = 0;
	$complete_hook = static function () use (&$completed): void { $completed++; };
	add_action('minimal_pos_after_checkout', $complete_hook);
	$invoice_attempts = 0;
	$invoice_hook = static function ($document, $type, $order, $init) use (&$invoice_attempts) {
		if ($init) { $invoice_attempts++; }
		return $document;
	};
	add_filter('wcpdf_get_document', $invoice_hook, PHP_INT_MAX, 4);

	// Online reservations reduce POS display availability and block cashier overrides.
	$held = wc_create_order();
	$held_id = $held->add_product($product, 9);
	$held_item = $held->get_item($held_id);
	$held_item->update_meta_data(WCMS_Cart::META_KEY, $a);
	$held_item->update_meta_data(WCMS_Cart::SOURCE_META_KEY, 'cart_item_meta');
	$held_item->save();
	WCMS_Inventory::reserve($held);
	$prior_awaiting = WC()->session->get('order_awaiting_payment');
	WC()->session->set('order_awaiting_payment', $held->get_id());
	$payload = $integration->filter_product_stock_data([], $product);
	$shown = array_column($payload['stock_locations'], 'quantity', 'id');
	check_stock($shown[$a] === 1.0, 'LightPOS stock display subtracts online reservations');
	$result = $cart->add_item($pid, 2, 0, [], ['wcms_location_id' => $a], true);
	check_stock(is_wp_error($result) && !$result->get_error_data()['requires_confirmation'], 'LightPOS cannot override reserved location stock');
	WC()->session->set('order_awaiting_payment', $prior_awaiting);
	$result = $cart->add_item($pid, 1, 0, [], ['wcms_location_id' => $a]);
	check_stock(!is_wp_error($result), 'LightPOS accepts quantity within reservation-adjusted availability');
	$key = array_key_first(WC()->cart->get_cart());
	$result = $cart->update_item($key, 2, true);
	check_stock(is_wp_error($result) && WC()->cart->get_cart_item($key)['quantity'] === 1, 'LightPOS quantity update cannot override location shortage');
	WCMS_Inventory::release($held);
	$cart->clear_pos_state();

	// A sale racing with checkout must fail before final status/invoice/cart cleanup.
	$cart->add_item($pid, 2, 0, [], ['wcms_location_id' => $a]);
	$failed_id = 0;
	$race = static function ($item, $values, $order) use ($stock, $a, $pid, &$failed_id): void {
		$failed_id = $order->get_id();
		$stock->set_quantity($a, $pid, 0, 1);
	};
	add_action('minimal_pos_checkout_order_item_created', $race, 10, 3);
	$failed = false;
	try { $checkout->checkout(['payment_method' => 'cash']); } catch (RuntimeException $e) { $failed = true; }
	remove_action('minimal_pos_checkout_order_item_created', $race);
	check_stock($failed && $failed_id && wc_get_order($failed_id)->has_status('failed'), 'LightPOS checkout reports an intervening stock shortage as failure');
	check_stock($qty($a) === 1.0 && $qty($b) === 10.0, 'LightPOS never silently substitutes another location');
	check_stock(WC()->cart->get_cart_contents_count() === 2 && $completed === 0 && $invoice_attempts === 0, 'failed LightPOS allocation retains cart and skips completion and invoice creation');

	// Retry the same retained cart with corrected stock; mixed inventory deducts once.
	$stock->set_quantity($a, $pid, 0, 10);
	$native = new WC_Product_Simple();
	$native->set_name('LightPOS native compatibility regression');
	$native->set_status('publish');
	$native->set_regular_price(10);
	$native->set_virtual(true);
	$native->set_manage_stock(true);
	$native->set_stock_quantity(5);
	$native->save();
	$cart->add_item($native->get_id(), 1);
	$result = $checkout->checkout(['payment_method' => 'cash']);
	$success = wc_get_order($result['order_id']);
	check_stock(count($admin_messages) === 1 && str_contains($admin_messages[0], 'LightPOS') && $success->get_meta('_kceditions_pos_admin_email_sent') === 'yes', 'successful POS checkout sends the theme admin email once; failed checkout sends none');
	do_action('minimal_pos_after_checkout', $success->get_id(), $result);
	do_action('woocommerce_order_status_completed_notification', $success->get_id(), wc_get_order($success->get_id()));
	check_stock(count($admin_messages) === 1, 'repeated POS completion and later completed notification do not duplicate admin email');
	$completed--; // The replay also reaches the existing completion-event counter.
	check_stock($qty($a) === 8.0 && $qty($b) === 10.0 && (float) wc_get_product($native->get_id())->get_stock_quantity() === 4.0, 'real LightPOS checkout deducts mixed native/location inventory once');
	check_stock(WC()->cart->is_empty() && $completed === 1, 'successful LightPOS checkout clears cart and emits completion');
	$lp_item_id = 0;
	$native_item_id = 0;
	foreach ($success->get_items() as $item) {
		if ($item->get_product_id() === $pid) { $lp_item_id = $item->get_id(); }
		else { $native_item_id = $item->get_id(); }
	}
	check_stock((int) WCMS_Inventory::row($lp_item_id)->location_id === $a, 'LightPOS ledger preserves the cashier location');
	WCMS_Order::instance()->reduce_stock_for_order($success->get_id());
	check_stock($qty($a) === 8.0, 'later WooCommerce callback does not double-deduct a LightPOS sale');

	// Refund payload uses explicit quantities for both inventory modes.
	$view = $orders->get_order($success->get_id());
	$lines = array_column($view['line_items'], null, 'item_id');
	check_stock($lines[$lp_item_id]['refundable_quantity'] === 2.0, 'LightPOS exposes line IDs and remaining refundable quantities');
	$orders->refund_order($success->get_id(), ['restock_items' => true, 'line_items' => [
		$lp_item_id => ['qty' => 1, 'refund_total' => $lines[$lp_item_id]['refundable_amount'] / $lines[$lp_item_id]['refundable_quantity']],
		$native_item_id => ['qty' => 1, 'refund_total' => $lines[$native_item_id]['refundable_amount']],
	]]);
	check_stock($qty($a) === 9.0 && (float) wc_get_product($native->get_id())->get_stock_quantity() === 5.0, 'LightPOS partial refund restocks explicit native and location quantities');
	$invalid = false;
	try { $orders->refund_order($success->get_id(), ['amount' => 1, 'restock_items' => true, 'line_items' => [$lp_item_id => ['qty' => 2]]]); }
	catch (InvalidArgumentException $e) { $invalid = true; }
	check_stock($invalid && $qty($a) === 9.0, 'LightPOS rejects refund quantities exceeding unrefunded units');
	$invalid = false;
	try { $orders->refund_order($success->get_id(), ['restock_items' => false]); }
	catch (InvalidArgumentException $e) { $invalid = true; }
	check_stock($invalid && $qty($a) === 9.0, 'LightPOS requires at least one itemised refund line');
	$money_only_amount = $lines[$lp_item_id]['refundable_amount'] / $lines[$lp_item_id]['refundable_quantity'] / 2;
	$orders->refund_order($success->get_id(), ['restock_items' => true, 'line_items' => [$lp_item_id => ['qty' => 0, 'refund_amount' => $money_only_amount]]]);
	check_stock($qty($a) === 9.0, 'LightPOS allows a money-only item refund without restocking stock');
	$orders->refund_order($success->get_id(), ['restock_items' => false, 'line_items' => [$lp_item_id => ['qty' => 1, 'refund_amount' => $money_only_amount]]]);
	check_stock($qty($a) === 9.0, 'LightPOS refund without restock leaves inventory unchanged');
	check_stock(wc_get_order($success->get_id())->has_status('refunded'), 'LightPOS fully refunds an order through its selected item rows');
	remove_action('minimal_pos_after_checkout', $complete_hook);
	remove_filter('wcpdf_get_document', $invoice_hook, PHP_INT_MAX);
	remove_filter('wpo_wcpdf_document_is_allowed', $no_document, PHP_INT_MAX);
	remove_filter('pre_wp_mail', $admin_mail, PHP_INT_MAX);
	update_field('field_68acc4b44cb17', $admin_recipients ?: [], 'option');
})();
