const state = {
	cart: null,
	config: null,
	products: [],
	productPage: 0,
	productHasMore: false,
	productCursor: '',
	productLoading: false,
	productQueryKey: '',
	productRequestId: 0,
	productObserver: null,
	orders: null,
	activeOrder: null,
	selectedCustomer: null,
	customerFormManagement: false,
	activeProduct: null,
	lastOrder: null,
	pendingStockConfirmation: null,
};

const els = {
	filters: document.getElementById('minimal-pos-filters'),
	resetFilters: document.getElementById('minimal-pos-reset-filters'),
	products: document.getElementById('minimal-pos-products'),
	productCount: document.getElementById('minimal-pos-product-count'),
	productStatus: document.getElementById('minimal-pos-products-status'),
	productColumns: document.getElementById('minimal-pos-product-columns'),
	productColumnsControl: document.getElementById('minimal-pos-product-columns-control'),
	openSettings: document.getElementById('minimal-pos-open-settings'),
	settingsDialog: document.getElementById('minimal-pos-settings-dialog'),
	settingsForm: document.getElementById('minimal-pos-settings-form'),
	settingsCurrency: document.getElementById('minimal-pos-settings-currency'),
	settingsLanguage: document.getElementById('minimal-pos-settings-language'),
	cartPanel: document.querySelector('.minimal-pos-cart'),
	productDialog: document.getElementById('minimal-pos-product-dialog'),
	productDetail: document.getElementById('minimal-pos-product-detail'),
	openOrders: document.getElementById('minimal-pos-open-orders'),
	openCustomers: document.getElementById('minimal-pos-open-customers'),
	ordersDialog: document.getElementById('minimal-pos-orders-dialog'),
	ordersFilterForm: document.getElementById('minimal-pos-orders-filter-form'),
	ordersList: document.getElementById('minimal-pos-orders-list'),
	orderDetail: document.getElementById('minimal-pos-order-detail'),
	checkoutDialog: document.getElementById('minimal-pos-checkout-dialog'),
	checkoutForm: document.getElementById('minimal-pos-checkout-form'),
	checkoutTotal: document.getElementById('minimal-pos-checkout-total'),
	cashPayment: document.getElementById('minimal-pos-cash-payment'),
	cashReceived: document.querySelector('#minimal-pos-cash-payment [name="cash_received"]'),
	cashChange: document.getElementById('minimal-pos-cash-change'),
	qrPayment: document.getElementById('minimal-pos-qr-payment'),
	customerSearchDialog: document.getElementById('minimal-pos-customer-search-dialog'),
	customerSearchForm: document.getElementById('minimal-pos-customer-search-form'),
	customerResults: document.getElementById('minimal-pos-customer-results'),
	customerFormDialog: document.getElementById('minimal-pos-customer-form-dialog'),
	customerForm: document.getElementById('minimal-pos-customer-form'),
	customerFormTitle: document.getElementById('minimal-pos-customer-form-title'),
	selectedCustomer: document.getElementById('minimal-pos-selected-customer'),
	checkoutCustomer: document.getElementById('minimal-pos-checkout-customer'),
	orderDialog: document.getElementById('minimal-pos-order-complete-dialog'),
	orderContent: document.getElementById('minimal-pos-order-complete-content'),
	stockConfirmDialog: document.getElementById('minimal-pos-stock-confirm-dialog'),
	stockConfirmForm: document.getElementById('minimal-pos-stock-confirm-form'),
	stockConfirmTitle: document.getElementById('minimal-pos-stock-confirm-title'),
	stockConfirmMessage: document.getElementById('minimal-pos-stock-confirm-message'),
	stockConfirmAvailable: document.getElementById('minimal-pos-stock-confirm-available'),
	stockConfirmRequested: document.getElementById('minimal-pos-stock-confirm-requested'),
	stockConfirmQuantity: document.getElementById('minimal-pos-stock-confirm-quantity'),
	stockConfirmSubmit: document.getElementById('minimal-pos-stock-confirm-submit'),
	customProductDialog: document.getElementById('minimal-pos-custom-product-dialog'),
	customProductForm: document.getElementById('minimal-pos-custom-product-form'),
	customProductTaxRate: document.getElementById('minimal-pos-custom-product-tax-rate'),
	search: document.getElementById('minimal-pos-search'),
	liveRegion: document.getElementById('minimal-pos-live-region'),
};

let searchTimer = 0;
let noticeTimer = 0;
let cartMutationQueue = Promise.resolve();
const dialogReturnFocus = new WeakMap();
// Declared up here (not next to the functions using them) because boot() runs
// before the rest of this file is evaluated; a later let/const would throw.
const variationLabelCollator = typeof Intl !== 'undefined' && Intl.Collator
	? new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' })
	: null;
let wcStateConfigCache = null;
const eetPollers = {};
// Customer and order searches run like the product search: shortly after typing
// stops, each with its own timer; older responses are ignored when a newer
// search has started.
const SEARCH_DELAY_MS = 180;
let customerSearchTimer = 0;
let customerSearchSeq = 0;
let orderSearchTimer = 0;
let orderSearchSeq = 0;
// Order list paging: filters of the list on screen, last loaded page, and the
// observer that loads the next page when the end of the list scrolls into view.
let ordersQuery = null;
let ordersPage = 1;
let ordersLoadingMore = false;
let ordersMoreObserver = null;

function t(key, fallback) {
	if (
		window.MinimalPOSConfig &&
		window.MinimalPOSConfig.i18n &&
		window.MinimalPOSConfig.i18n[key]
	) {
		return window.MinimalPOSConfig.i18n[key];
	}

	return fallback;
}

function formatProductCount(count) {
	const productCount = Number(count) || 0;
	const translationKey = productCount === 1
		? 'productCountOne'
		: productCount >= 2 && productCount <= 4
			? 'productCountFew'
			: 'productCountMany';

	return sprintf(t(translationKey, productCount === 1 ? '%s product' : '%s products'), productCount);
}

boot().catch(showError);

async function boot() {
	hydrateInitialState();
	bindEvents();
	setProductView(getStoredProductView());
	setProductColumns(getStoredProductColumns());

	// The initial page already contains the cart and first product page. Do not
	// replace that markup after first paint: it causes a visible flash and delays
	// all controls. Configuration is the only data that still needs loading here.
	await loadConfig();
}

function hydrateInitialState() {
	const bootstrap = document.getElementById('minimal-pos-initial-state');
	if (!bootstrap || !bootstrap.textContent) {
		return;
	}

	try {
		const initial = JSON.parse(bootstrap.textContent);
		const products = initial && initial.products ? initial.products : {};

		if (initial && initial.cart) {
			state.cart = initial.cart;
			state.selectedCustomer = state.cart.selected_customer || null;
		}

		state.products = Array.isArray(products.items) ? products.items : [];
		state.productPage = Number(products.page || 1);
		state.productHasMore = !!products.has_more;
		state.productCursor = typeof products.next_cursor === 'string' ? products.next_cursor : '';
		state.productQueryKey = JSON.stringify(collectFilters(els.filters));
	} catch (error) {
		// The REST calls used by later interactions remain a safe fallback if the
		// embedded state is unavailable or malformed.
		state.products = [];
		state.productPage = 0;
		state.productHasMore = false;
		state.productCursor = '';
	}
}

function bindEvents() {
	bindDialogs();
	window.addEventListener('unhandledrejection', function (event) {
		event.preventDefault();
		showError(event.reason instanceof Error ? event.reason : new Error(t('somethingWentWrong', 'Something went wrong.')));
	});

	if (els.filters) {
		els.filters.addEventListener('change', function () {
			syncFilterState();
			debounceLoadProducts();
		});
		syncFilterState();
	}
	if (els.search) {
		els.search.addEventListener('input', function () {
			syncFilterState();
			debounceLoadProducts();
		});
	}
	if (els.productColumns) {
		els.productColumns.addEventListener('change', function () {
			setProductColumns(els.productColumns.value);
		});
	}
	if (els.resetFilters) {
		els.resetFilters.addEventListener('click', function () {
			if (els.filters) {
				els.filters.reset();
			}
			if (els.search) {
				els.search.value = '';
			}
			syncFilterState();
			loadProducts().catch(showError);
		});
	}
	setupProductPaginationObserver();
	window.addEventListener('scroll', handleProductScroll, { passive: true });
	window.requestAnimationFrame(handleProductScroll);

	if (els.openSettings && els.settingsDialog) {
		els.openSettings.addEventListener('click', () => {
			syncSettingsControls();
			openDialog(els.settingsDialog, 'select');
		});
	}

	if (els.settingsForm) {
		els.settingsForm.addEventListener('submit', async function (event) {
			event.preventDefault();
			const submitButton = els.settingsForm.querySelector('[type="submit"]');
			const selectedCurrency = els.settingsCurrency ? els.settingsCurrency.value : '';
			const selectedLocale = els.settingsLanguage ? els.settingsLanguage.value : '';
			const currentCurrency = state.cart && state.cart.currency ? state.cart.currency : '';
			const currentLocale = els.settingsForm.dataset.currentLocale || '';

			if (submitButton) {
				submitButton.disabled = true;
			}

			try {
				if (selectedCurrency && selectedCurrency !== currentCurrency) {
					// CURCY reads its active and checkout-fallback currencies from storage
					// at the beginning of every request. Its server-side Set-Cookie
					// response can arrive too late for the two REST refreshes below in
					// some browsers. When multi-currency payment is enabled, CURCY also
					// restores `wmc_current_currency_old` over a changed active currency.
					// Mirror both of CURCY's cookies before the refreshes so they agree.
					document.cookie = `wmc_current_currency=${encodeURIComponent(selectedCurrency)}; path=/; max-age=86400; SameSite=Lax`;
					document.cookie = `wmc_current_currency_old=${encodeURIComponent(selectedCurrency)}; path=/; max-age=86400; SameSite=Lax`;

					const updatedCart = await post('currency', { currency: selectedCurrency });
					if (!updatedCart || String(updatedCart.currency || '').toUpperCase() !== selectedCurrency.toUpperCase()) {
						throw new Error(t('requestFailed', 'Request failed.'));
					}

					applyCart(updatedCart);
					await Promise.all([loadProducts(), loadCart()]);
				}

				if (selectedLocale && selectedLocale !== currentLocale) {
					document.cookie = `minimal_pos_locale=${encodeURIComponent(selectedLocale)}; path=/; max-age=31536000; SameSite=Lax`;
					window.location.reload();
					return;
				}

				closeDialog(els.settingsDialog);
			} catch (error) {
				showError(error);
			} finally {
				if (submitButton) {
					submitButton.disabled = false;
				}
			}
		});
	}

	document.addEventListener('click', async (event) => {
		try {
			const button = event.target.closest('button');
			if (!button) {
				return;
			}

		if (button.dataset.action === 'close-dialog') {
			const dialog = document.getElementById(button.dataset.target);
			if (dialog) {
				if (dialog === els.customerSearchDialog) {
					resetCustomerDirectory();
				}
				closeDialog(dialog);
			}
			return;
		}

		if (button.dataset.action === 'close-stock-confirm') {
			closeStockConfirmDialog();
			return;
		}

		if (button.dataset.action === 'set-product-view') {
			setProductView(button.dataset.productView);
			return;
		}

		if (button.dataset.action === 'toggle-cart-tool') {
			const tool = document.getElementById(button.getAttribute('aria-controls'));
			if (tool) {
				const expanded = button.getAttribute('aria-expanded') === 'true';
				button.setAttribute('aria-expanded', String(!expanded));
				tool.hidden = expanded;
				if (!expanded) {
					const firstInput = tool.querySelector('input, select, textarea');
					if (firstInput) firstInput.focus();
				}
			}
			return;
		}

		const productCard = button.closest('[data-product-id]');
		if (button.dataset.action === 'add-product' && productCard) {
			await addProduct(Number(productCard.dataset.productId));
			return;
		}

		if (button.dataset.action === 'open-product' && productCard) {
			await openProductDetail(Number(productCard.dataset.productId));
			return;
		}

		const cartItem = button.closest('[data-cart-item-key]');
		if (cartItem) {
			const key = cartItem.dataset.cartItemKey;
			const current = state.cart.items.find((item) => item.key === key);

			if (button.dataset.action === 'increase-qty' && current) {
				const updated = await confirmableQuantityUpdate(key, current.quantity + 1);
				if (updated) {
					return loadCart();
				}
				return;
			}

			if (button.dataset.action === 'decrease-qty' && current) {
				await patch(`cart/items/${key}`, { quantity: Math.max(0, current.quantity - 1) });
				return loadCart();
			}

			if (button.dataset.action === 'remove-cart-item') {
				await del(`cart/items/${key}`);
				return loadCart();
			}
		}

		if (button.dataset.action === 'remove-coupon') {
			await del(`cart/coupons/${button.dataset.coupon}`);
			return loadCart();
		}

		if (button.dataset.action === 'remove-fee') {
			await del(`cart/fees/${button.dataset.feeId}`);
			return loadCart();
		}

		if (button.dataset.action === 'remove-shipping') {
			await del(`cart/shipping/${button.dataset.shippingId}`);
			return loadCart();
		}

		if (button.id === 'minimal-pos-edit-customer-inline') {
			if (!state.selectedCustomer) {
				return;
			}

			resetCustomerFormContext();
			fillCustomerForm(els.customerForm, state.selectedCustomer);
			openDialog(els.customerFormDialog, 'input:not([type="hidden"])');
			return;
		}

		if (button.dataset.action === 'open-customer-search') {
			await openCustomerDirectory();
			return;
		}

		if (button.dataset.action === 'open-customer-form') {
			openCustomerForm(null, button.dataset.customerManagement === 'true');
			return;
		}

		if (button.dataset.action === 'edit-customer') {
			const card = button.closest('[data-customer-id]');
			if (!card) {
				return;
			}
			const customer = await get(`customers/${Number(card.dataset.customerId)}`);
			openCustomerForm(customer, true);
			return;
		}

		if (button.dataset.action === 'select-customer') {
			const card = button.closest('[data-customer-id]');
			await selectCustomer(Number(card.dataset.customerId));
			closeDialog(els.customerSearchDialog);
			return;
		}

		if (button.dataset.action === 'open-order') {
			await openOrderDetail(Number(button.dataset.orderId));
			return;
		}

		if (button.dataset.action === 'load-more-orders') {
			await loadMoreOrders();
			return;
		}

		if (button.dataset.action === 'edit-order-customer') {
			await openOrderCustomerEditor(Number(button.dataset.orderId));
			return;
		}

		if (button.dataset.action === 'send-eet') {
			const isResend = button.textContent.trim() === t('eetResend', 'Odeslat znovu do EET');
			if (isResend && !window.confirm(t('eetResendConfirm', 'Tato objednávka už má potvrzení. Odeslat znovu?'))) {
				return;
			}

			const order = await post(`orders/${button.dataset.orderId}/eet/send`, {});

			if (els.orderDialog && !els.orderDialog.hasAttribute('hidden') && els.orderDialog.open) {
				state.activeOrder = order;
				renderOrderDetail(els.orderDetail, order);
			}

			if (els.orderContent && document.getElementById('minimal-pos-eet-card-complete')) {
				renderOrderComplete(els.orderContent, order);
			}

			announce(t('eetSendTriggered', 'Odeslání do EET bylo spuštěno.'));
			return;
		}

		if (button.dataset.action === 'cancel-order') {
			if (!window.confirm(t('cancelOrderConfirm', 'Cancel this POS order?'))) {
				return;
			}

			const order = await post(`orders/${button.dataset.orderId}/cancel`, {});
			state.activeOrder = order;
			renderOrderDetail(els.orderDetail, order);
			await loadOrders();
			announce(t('orderCancelled', 'Order cancelled.'));
			return;
		}

		if (button.dataset.action === 'toggle-refund-editor') {
			const card = button.closest('.minimal-pos-refund-card');
			const editor = card && card.querySelector('[data-refund-editor]');
			if (!editor) {
				return;
			}
			editor.hidden = false;
			button.hidden = true;
			button.setAttribute('aria-expanded', 'true');
			const firstQuantity = editor.querySelector('[data-refund-quantity]');
			if (firstQuantity) firstQuantity.focus();
			return;
		}
		} catch (error) {
			showError(error);
		}
	});

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-open-checkout')) {
		els.cartPanel.querySelector('#minimal-pos-open-checkout').addEventListener('click', () => {
			if (!state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length) {
				return;
			}

			hideTaxGuardNotice();
			syncCheckoutTotal();
			syncCashPaymentFields(true);
			openDialog(els.checkoutDialog, '[name="payment_method"]');
		});
	}

	const cancelSaleButtons = document.querySelectorAll('#minimal-pos-cancel-sale, #minimal-pos-cancel-sale-checkout');
	if (cancelSaleButtons.length) {
		cancelSaleButtons.forEach(function (cancelSaleButton) { cancelSaleButton.addEventListener('click', async () => {
			if (!state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length) {
				return;
			}
			if (!window.confirm(t('cancelSaleConfirm', 'Cancel the current sale and clear the cart?'))) {
				return;
			}

			await post('cart/clear', {});
			document.querySelectorAll('[data-cart-tool]').forEach(function (form) { form.reset(); });
			closeDialog(els.checkoutDialog);
			await loadCart();
			announce(t('saleCancelled', 'Sale cancelled.'));
		}); });
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-coupon-form')) {
		els.cartPanel.querySelector('#minimal-pos-coupon-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			const code = form.code.value.trim();
			await post('cart/coupons', { code });
			form.reset();
			closeCartTool(form);
			await loadCart();
			announce(sprintf(t('couponApplied', 'Coupon %s applied.'), code));
		});
	}

	function closeCartTool(form) {
		form.hidden = true;
		const toggle = document.querySelector(`[data-action="toggle-cart-tool"][aria-controls="${form.id}"]`);
		if (toggle) {
			toggle.setAttribute('aria-expanded', 'false');
		}
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-fee-form')) {
		els.cartPanel.querySelector('#minimal-pos-fee-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/fees', {
				name: form.name.value,
				amount: form.amount.value,
				type: 'fee',
				amount_type: form.amount_type.value
			});
			form.reset();
			closeCartTool(form);
			await loadCart();
		});
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-discount-form')) {
		els.cartPanel.querySelector('#minimal-pos-discount-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/fees', {
				amount: form.amount.value,
				type: 'discount',
				amount_type: form.amount_type.value
			});
			form.reset();
			closeCartTool(form);
			await loadCart();
		});
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-shipping-form')) {
		els.cartPanel.querySelector('#minimal-pos-shipping-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/shipping', { method_title: form.method_title.value, amount: form.amount.value });
			form.reset();
			closeCartTool(form);
			await loadCart();
		});
	}

	if (els.checkoutForm) {
		els.checkoutForm.addEventListener('change', function (event) {
			if (event.target.name === 'payment_method') {
				syncCashPaymentFields();
				syncQrPayment();
			}
		});

		if (els.cashReceived) {
			els.cashReceived.addEventListener('input', function () {
				// The cashier typed their own amount; stop following the order total.
				els.cashReceived.dataset.autofilled = '0';
				updateCashChange();
			});
		}

		els.checkoutForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (!state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length) {
				return;
			}

			const submitButton = els.checkoutForm.querySelector('[type="submit"]');
			if (submitButton) {
				submitButton.disabled = true;
			}
			els.checkoutForm.setAttribute('aria-busy', 'true');
			hideTaxGuardNotice();

			try {
				const formData = new FormData(els.checkoutForm);
				const payload = {
					customer_id: state.selectedCustomer && state.selectedCustomer.id ? state.selectedCustomer.id : 0,
					payment_method: formData.get('payment_method'),
					order_note: formData.get('order_note'),
				};
				const order = await post('checkout', payload);
				state.lastOrder = order;
				// The sale is recorded; the next one starts with an empty "Přijatá hotovost".
				if (els.cashReceived) {
					els.cashReceived.value = '';
				}
				if (els.cashChange) {
					els.cashChange.hidden = true;
					els.cashChange.textContent = '';
				}
				closeDialog(els.checkoutDialog);
				renderOrderComplete(els.orderContent, order);
				openDialog(els.orderDialog, 'a, input, button');
				// Start the jobs queued by this sale (EET, notifications) without
				// making the cashier wait for it; failures fall back to WP-Cron.
				post('background/dispatch', {}).catch(function () {});
				await Promise.all([loadCart(), loadProducts()]);
			} catch (error) {
				// The server refused the sale because a taxable line had no VAT.
				// Nothing was recorded; keep the dialog and cart and show the cashier
				// what to do instead of a transient notice.
				if (error && error.code === 'minimal_pos_tax_unavailable') {
					showTaxGuardNotice(error);
					return;
				}
				throw error;
			} finally {
				els.checkoutForm.removeAttribute('aria-busy');
				if (submitButton) {
					submitButton.disabled = !state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length;
				}
			}
		});
	}

	if (els.openOrders) {
		els.openOrders.addEventListener('click', async () => {
			openDialog(els.ordersDialog, 'input[type="search"]');
			await loadOrders();
		});
	}

	if (els.openCustomers) {
		els.openCustomers.addEventListener('click', openCustomerDirectory);
	}

	if (document.getElementById('minimal-pos-open-custom-product')) {
		document.getElementById('minimal-pos-open-custom-product').addEventListener('click', async () => {
			// The VAT rates arrive with the config request; if it has not finished
			// (or failed), fetch it now instead of showing an empty rate list.
			if (!state.config || !Array.isArray(state.config.custom_product_tax_rates)) {
				try {
					await loadConfig();
				} catch (error) {
					window.console.error('LightPOS config load failed', error);
				}
			}
			populateCustomProductTaxRates();
			openDialog(els.customProductDialog, '[name="title"]');
		});
	}

	if (els.customProductForm) {
		els.customProductForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = new FormData(els.customProductForm);
			await post('cart/custom-items', Object.fromEntries(form.entries()));
			closeDialog(els.customProductDialog);
			els.customProductForm.reset();
			await loadCart();
		});
	}

	if (els.ordersFilterForm) {
		els.ordersFilterForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			window.clearTimeout(orderSearchTimer);
			await loadOrders();
		});

		els.ordersFilterForm.addEventListener('input', debounceLoadOrders);
		els.ordersFilterForm.addEventListener('change', debounceLoadOrders);
	}

	if (els.customerSearchForm) {
		els.customerSearchForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			window.clearTimeout(customerSearchTimer);
			await loadCustomerDirectory(String(new FormData(els.customerSearchForm).get('search') || ''));
		});

		els.customerSearchForm.addEventListener('input', function (event) {
			if (!event.target || event.target.name !== 'search') {
				return;
			}
			const search = String(event.target.value || '');
			window.clearTimeout(customerSearchTimer);
			customerSearchTimer = window.setTimeout(function () {
				loadCustomerDirectory(search).catch(showError);
			}, SEARCH_DELAY_MS);
		});
	}

	if (document.getElementById('minimal-pos-choose-customer')) {
		document.getElementById('minimal-pos-choose-customer').addEventListener('click', async () => {
			await openCustomerDirectory();
		});
	}

	if (document.getElementById('minimal-pos-new-customer')) {
			document.getElementById('minimal-pos-new-customer').addEventListener('click', () => {
			openCustomerForm(null, false);
		});
	}

	if (els.customerForm) {
		// Changing the country swaps the region field to that country's options.
		els.customerForm.addEventListener('change', (event) => {
			if (!event.target.matches('select[data-country-select]')) {
				return;
			}

			const prefix = String(event.target.name || '').split('[')[0];
			updateStateField(els.customerForm, prefix, '');
		});

		// Regions for the initially preselected (store) country.
		['billing', 'shipping'].forEach(function (prefix) {
			updateStateField(els.customerForm, prefix, '');
		});

		els.customerForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			const context = els.customerForm.querySelector('[name="context"]').value;
			const payload = serializeCustomerForm(els.customerForm);

			if (context === 'order') {
				const orderId = Number(els.customerForm.querySelector('[name="order_id"]').value || 0);
				const order = await patch(`orders/${orderId}/customer`, payload);
				state.activeOrder = order;
				renderOrderDetail(els.orderDetail, order);
				await loadOrders();
				resetCustomerFormContext();
				closeDialog(els.customerFormDialog);
				announce(t('orderUpdated', 'Order updated.'));
				return;
			}

			const customerId = els.customerForm.querySelector('[name="customer_id"]').value;
			const submitButtons = els.customerForm.querySelectorAll('button[type="submit"], input[type="submit"]');

			if (els.customerForm.dataset.saving === 'true') {
				return; // Ignore double submits while a save is in flight.
			}

			els.customerForm.dataset.saving = 'true';
			els.customerForm.setAttribute('aria-busy', 'true');
			submitButtons.forEach(function (button) { button.disabled = true; });

			try {
				// The saved customer is selected for the sale outside customer management,
				// and a newly created customer always (also from the customer directory).
				// Ask the server to do that in the same request instead of a second one.
				const selectsCustomer = !state.customerFormManagement || !customerId;
				if (selectsCustomer) {
					payload.select_customer = true;
				}

				const result = customerId ? await patch(`customers/${customerId}`, payload) : await post('customers', payload);
				const customer = result && result.customer ? result.customer : result;

				if (!selectsCustomer) {
					state.customerFormManagement = false;
					resetCustomerFormContext();
					closeDialog(els.customerFormDialog);
					await openCustomerDirectory();
					announce(t('customerSaved', 'Customer saved.'));
					return;
				}

				state.customerFormManagement = false;
				if (result && result.cart) {
					applyCart(result.cart);
				} else {
					await selectCustomer(customer.id);
				}
				resetCustomerFormContext();
				closeDialog(els.customerFormDialog);
				announce(customerId ? t('customerSaved', 'Customer saved.') : t('customerSavedAndSelected', 'Customer saved and selected.'));
			} catch (error) {
				// A rejected save must be visible; otherwise the dialog just appears to do nothing.
				showError(error);
			} finally {
				delete els.customerForm.dataset.saving;
				els.customerForm.removeAttribute('aria-busy');
				submitButtons.forEach(function (button) { button.disabled = false; });
			}
		});
	}

	if (els.orderContent) {
		els.orderContent.addEventListener('submit', async (event) => {
			if (event.target.dataset.actionForm !== 'send-invoice') {
				return;
			}

			event.preventDefault();
			const form = event.target;
			await post(`orders/${form.dataset.orderId}/send-receipt`, { email: form.email.value });
			showInvoiceFormFeedback(form, t('invoiceSent', 'Invoice sent.'));
			announce(t('invoiceSent', 'Invoice sent.'));
		});
	}

	if (els.orderDetail) {
		els.orderDetail.addEventListener('input', (event) => {
			if (!event.target.matches('[data-refund-quantity], [data-refund-amount-id]')) {
				return;
			}

			const input = event.target;
			const row = input.closest('[data-refund-line-id]');
			const lineId = row && row.dataset.refundLineId;
			const quantity = row && row.querySelector('[data-refund-quantity]');
			const amount = row && row.querySelector('[data-refund-amount-id]');
			const tax = els.orderDetail.querySelector(`[data-refund-tax-id="${lineId}"]`);
			const refundableAmount = Number(row && row.dataset.refundNet) || 0;
			const refundableTax = Number(row && row.dataset.refundTax) || 0;

			if (!row || !amount) {
				return;
			}

			if (input.matches('[data-refund-amount-id]')) {
				if (tax) {
					tax.value = String(roundCurrencyAmount((Number(amount.value) || 0) * (refundableTax / (refundableAmount + refundableTax || 1))));
				}
				return;
			}

			const maxQuantity = Number(quantity.max) || 0;
			if (maxQuantity <= 0) {
				return;
			}

			const selectedQuantity = Math.max(0, Math.min(Number(quantity.value) || 0, maxQuantity));
			const refundableAmountIncludingTax = refundableAmount + refundableTax;
			const calculatedAmount = refundableAmountIncludingTax * (selectedQuantity / maxQuantity);
			amount.max = String(roundCurrencyAmount(refundableAmountIncludingTax));
			amount.value = String(roundCurrencyAmount(calculatedAmount));
			if (tax) {
				tax.value = String(roundCurrencyAmount(refundableTax * (selectedQuantity / maxQuantity)));
			}
		});

		els.orderDetail.addEventListener('submit', async (event) => {
			if (event.target.dataset.actionForm === 'send-invoice') {
				event.preventDefault();
				const form = event.target;
				const result = await post(`orders/${form.dataset.orderId}/send-receipt`, { email: form.email.value });
				await openOrderDetail(Number(form.dataset.orderId));
				const message = result && result.sent ? t('invoiceSent', 'Invoice sent.') : t('requestFailed', 'Request failed.');
				showInvoiceFormFeedback(els.orderDetail.querySelector('[data-action-form="send-invoice"]'), message, !(result && result.sent));
				announce(message, result && result.sent ? undefined : 'error');
				return;
			}

			if (event.target.dataset.actionForm === 'refund-order') {
				event.preventDefault();
				const form = event.target;
				const order = await post(`orders/${form.dataset.orderId}/refund`, {
					reason: form.reason.value,
					restock_items: form.elements.restock_items.checked,
					line_items: Object.fromEntries(Array.from(form.querySelectorAll('[data-refund-line-id]')).map(row => {
						const quantity = row.querySelector('[data-refund-quantity]');
						const amount = row.querySelector('[data-refund-amount-id]');
						return [row.dataset.refundLineId, { qty: quantity ? Number(quantity.value) : 0, refund_amount: Number(amount && amount.value) }];
					})),
				});
				state.activeOrder = order;
				renderOrderDetail(els.orderDetail, order);
				await loadOrders();
				announce(t('orderRefunded', 'Order refunded.'));
			}
		});
	}

	if (els.stockConfirmForm) {
		els.stockConfirmForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (!state.pendingStockConfirmation) {
				closeStockConfirmDialog();
				return;
			}

			const quantity = Number(els.stockConfirmQuantity.value || 0);

			if (quantity <= 0) {
				els.stockConfirmQuantity.focus();
				return;
			}

			const pending = state.pendingStockConfirmation;
			try {
				let shouldCloseProductDialog = false;
				if (pending.mode === 'add') {
					const payload = Object.assign({}, pending.payload || {}, {
						quantity,
						allow_overstock: 1,
					});
					await post('cart/items', payload);
					shouldCloseProductDialog = !!(pending.closeProductDialogOnSuccess && els.productDialog && els.productDialog.open);
				} else {
					await patch(`cart/items/${pending.cartItemKey}`, {
						quantity,
						allow_overstock: 1,
					});
				}
				closeStockConfirmDialog();
				if (shouldCloseProductDialog) {
					closeDialog(els.productDialog);
				}
				await loadCart();
			} catch (error) {
				showError(error);
			}
		});
	}
}

function bindDialogs() {
	document.querySelectorAll('dialog.minimal-pos-dialog').forEach(function (dialog) {
		dialog.addEventListener('keydown', function (event) {
			dialog.classList.remove('is-initial-focus');
			if (event.key === 'Escape') {
				event.preventDefault();
				closeDialog(dialog);
			}
		});

		dialog.addEventListener('pointerdown', function () {
			dialog.classList.remove('is-initial-focus');
		});

		dialog.addEventListener('click', function (event) {
			// The customer form holds unsaved typing: close it only with × or Escape.
			if (event.target !== dialog || dialog === els.customerFormDialog) {
				return;
			}

			const bounds = dialog.getBoundingClientRect();
			const clickedOutside = event.clientX < bounds.left ||
				event.clientX > bounds.right ||
				event.clientY < bounds.top ||
				event.clientY > bounds.bottom;

			if (clickedOutside) {
				closeDialog(dialog);
			}
		});

		dialog.addEventListener('cancel', function () {
			if (dialog === els.stockConfirmDialog) {
				state.pendingStockConfirmation = null;
			}
		});

			dialog.addEventListener('close', function () {
				dialog.classList.remove('is-initial-focus');
				if (dialog === els.stockConfirmDialog) {
					state.pendingStockConfirmation = null;
				}
				restoreNoticeToPage();

			const returnTarget = dialogReturnFocus.get(dialog);
			dialogReturnFocus.delete(dialog);
			if (returnTarget && returnTarget.isConnected && typeof returnTarget.focus === 'function') {
				returnTarget.focus();
			}
		});
	});
}

function openDialog(dialog, focusSelector) {
	if (!dialog || dialog.open) {
		return;
	}

	if (document.activeElement instanceof HTMLElement) {
		dialogReturnFocus.set(dialog, document.activeElement);
	}

	dialog.classList.add('is-initial-focus');
	dialog.showModal();
	moveNoticeIntoActiveDialog();
	if (!focusSelector) {
		return;
	}

	window.requestAnimationFrame(function () {
		const focusTarget = dialog.querySelector(focusSelector);
		if (focusTarget && typeof focusTarget.focus === 'function') {
			focusTarget.focus();
		}
	});
}

function closeDialog(dialog) {
	if (!dialog || !dialog.open) {
		return;
	}

	if (dialog === els.stockConfirmDialog) {
		state.pendingStockConfirmation = null;
	}

	dialog.close();
}

function moveNoticeIntoActiveDialog() {
	if (!els.liveRegion) {
		return;
	}

	const activeDialog = Array.from(document.querySelectorAll('dialog[open]')).pop();
	if (activeDialog && els.liveRegion.dataset.dialogNotice !== 'false' && els.liveRegion.parentElement !== activeDialog) {
		activeDialog.insertBefore(els.liveRegion, activeDialog.firstChild);
	}
}

function restoreNoticeToPage() {
	if (els.liveRegion && els.liveRegion.parentElement !== document.body) {
		document.body.appendChild(els.liveRegion);
	}
}

function syncCashPaymentFields(forcePrefill) {
	if (!els.checkoutForm || !els.cashPayment) {
		return;
	}

	const selectedMethod = els.checkoutForm.querySelector('[name="payment_method"]:checked');
	const isCash = selectedMethod && selectedMethod.value === 'cash';
	els.cashPayment.hidden = !isCash;
	if (els.cashReceived) {
		els.cashReceived.required = !!isCash;
		if (!isCash) {
			els.cashReceived.value = '';
			els.cashReceived.dataset.autofilled = '0';
		} else {
			prefillCashReceived(!!forcePrefill);
		}
	}
	updateCashChange();
}

/**
 * Pre-fill "Přijatá hotovost" with the order total so an exact cash payment
 * needs no typing. A value the cashier typed is kept unless `force` is set
 * (opening the checkout dialog); an auto-filled value follows total changes.
 */
function prefillCashReceived(force) {
	if (!els.cashReceived || !els.cashPayment || els.cashPayment.hidden) {
		return;
	}

	const total = Number(state.cart && state.cart.totals ? state.cart.totals.total : NaN);
	if (!Number.isFinite(total)) {
		return;
	}

	if (!force) {
		// Only follow total changes while the checkout dialog is open; cart
		// renders behind a closed dialog (e.g. right after a sale) must not
		// refill the field that the sale just cleared.
		if (!els.checkoutDialog || !els.checkoutDialog.open) {
			return;
		}
		if (els.cashReceived.value && els.cashReceived.dataset.autofilled !== '1') {
			return;
		}
	}

	// Exact total at the input's 0.01 step, without trailing zeros (1250, 22.5).
	// Not rounded to the store's price decimals: with 0 decimals and a
	// fractional total (e.g. another currency) that would pre-fill less than
	// the total, or a value the step="0.01" input rejects.
	els.cashReceived.value = String(Math.round(total * 100) / 100);
	els.cashReceived.dataset.autofilled = '1';
}

function syncCheckoutTotal() {
	if (!els.checkoutTotal) {
		return;
	}

	els.checkoutTotal.innerHTML = state.cart && state.cart.totals ? (state.cart.totals.total_html || '') : '';
	prefillCashReceived(false);
	updateCashChange();
	syncQrPayment();
}

function syncQrPayment() {
	const settings = window.MinimalPOSConfig && window.MinimalPOSConfig.qrPayments;
	if (!els.qrPayment || !els.checkoutForm || !settings) return;
	const method = els.checkoutForm.querySelector('[name="payment_method"]:checked');
	const currency = String(state.cart && state.cart.currency || '').toUpperCase();
	if (!settings.enabled || !method || method.value !== 'bank_transfer' || !['CZK', 'EUR'].includes(currency)) { els.qrPayment.hidden = true; els.qrPayment.textContent = ''; return; }
	const amount = Number(state.cart && state.cart.totals && state.cart.totals.total || 0).toFixed(2);
	const bankReference = String(state.cart && state.cart.bank_reference || '');
	let payload = '';
	const czkAccount = String(settings.czkAccount || '').replace(/\s/g, '');
	const ibanSetting = String(settings.iban || '').replace(/\s/g, '').toUpperCase();
	const swiftSetting = String(settings.swift || '').replace(/\s/g, '').toUpperCase();
	if (currency === 'CZK' && isValidCzechAccount(czkAccount) && /^[1-9]\d{9}$/.test(bankReference)) {
		const iban = czechAccountToIban(czkAccount);
		if (iban) payload = `SPD*1.0*ACC:${iban}*AM:${amount}*CC:CZK*X-VS:${bankReference}`;
	} else if (currency === 'EUR' && isValidIban(ibanSetting) && /^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/.test(swiftSetting) && /^[1-9]\d{9}$/.test(bankReference)) {
		const recipient = String(settings.recipient || 'MERCHANT').replace(/[\r\n]+/g, ' ').trim().slice(0, 70) || 'MERCHANT';
		payload = `BCD\n002\n1\nSCT\n${swiftSetting}\n${recipient}\n${ibanSetting}\nEUR${amount}\n\n\nORDER ${bankReference}`;
	}
	if (!payload || typeof qrcode !== 'function') { els.qrPayment.hidden = true; return; }
	try {
		const qr = qrcode(0, 'M');
		qr.addData(payload, 'Byte');
		qr.make();
		els.qrPayment.innerHTML = `<span>${escapeHtml(t('qrPayment', 'QR platba'))}</span>${qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true })}`;
		els.qrPayment.hidden = false;
	} catch (error) {
		// QR is an optional checkout aid; a malformed payload must never block
		// cart refreshes or adding subsequent products.
		els.qrPayment.hidden = true;
		els.qrPayment.textContent = '';
		window.console.error(error);
	}
}

function czechAccountToIban(value) {
	const match = String(value).replace(/\s/g, '').match(/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/);
	if (!match) return '';
	const bban = match[3] + String(match[1] || '').padStart(6, '0') + match[2].padStart(10, '0');
	const numeric = bban + '123500'; let remainder = 0;
	for (const digit of numeric) remainder = (remainder * 10 + Number(digit)) % 97;
	return `CZ${String(98 - remainder).padStart(2, '0')}${bban}`;
}

function isValidCzechAccount(value) {
	const match = String(value).match(/^(?:(\d{1,6})-)?(\d{2,10})\/(\d{4})$/);
	if (!match || Number(match[2]) <= 0) return false;
	const parts = [String(match[1] || '').padStart(6, '0'), match[2].padStart(10, '0')];
	const weights = [[10, 5, 8, 4, 2, 1], [6, 3, 7, 9, 10, 5, 8, 4, 2, 1]];
	return parts.every(function (part, index) {
		return part.split('').reduce(function (sum, digit, position) {
			return sum + Number(digit) * weights[index][position];
		}, 0) % 11 === 0;
	});
}

function isValidIban(value) {
	const iban = String(value);
	if (!/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/.test(iban)) return false;
	const rearranged = `${iban.slice(4)}${iban.slice(0, 4)}`;
	let remainder = 0;
	for (const character of rearranged) {
		const digits = /[A-Z]/.test(character) ? String(character.charCodeAt(0) - 55) : character;
		for (const digit of digits) remainder = (remainder * 10 + Number(digit)) % 97;
	}
	return remainder === 1;
}

function updateCashChange() {
	if (!els.cashChange || !els.cashReceived || !els.cashPayment || els.cashPayment.hidden) {
		return;
	}

	const received = Number(els.cashReceived.value);
	const total = Number(state.cart && state.cart.totals ? state.cart.totals.total : 0);
	if (!els.cashReceived.value || !Number.isFinite(received) || !Number.isFinite(total)) {
		els.cashChange.hidden = true;
		els.cashChange.textContent = '';
		return;
	}

	const difference = received - total;
	const label = difference >= 0 ? t('changeDue', 'K vrácení') : t('amountStillDue', 'Zbývá doplatit');
	els.cashChange.textContent = `${label}: ${formatCashAmount(Math.abs(difference))}`;
	els.cashChange.hidden = false;
}

function formatCashAmount(amount) {
	const format = state.cart && state.cart.currency_format ? state.cart.currency_format : null;
	if (!format) {
		return String(Math.round(amount * 100) / 100);
	}

	const decimals = Math.max(0, Number(format.decimals) || 0);
	const parts = Number(amount).toFixed(decimals).split('.');
	const whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, format.thousand_separator || '');
	const value = parts.length > 1 ? `${whole}${format.decimal_separator || '.'}${parts[1]}` : whole;
	const symbol = format.symbol || '';

	switch (format.position) {
		case 'left_space':
			return `${symbol}\u00a0${value}`;
		case 'right':
			return `${value}${symbol}`;
		case 'right_space':
			return `${value}\u00a0${symbol}`;
		case 'left':
		default:
			return `${symbol}${value}`;
	}
}

function showInvoiceFormFeedback(form, message, isError) {
	if (!form) {
		return;
	}

	const feedback = form.querySelector('.minimal-pos-invoice-feedback');
	if (!feedback) {
		return;
	}
	feedback.textContent = message;
	feedback.hidden = false;
	feedback.classList.toggle('is-error', !!isError);
}

async function loadConfig() {
	state.config = await get('config');
	populateCustomProductTaxRates();
	populateOrderStatusFilter(state.config.order_statuses || []);
}

async function loadProducts() {
	return loadProductsPage({ append: false });
}

async function loadCart() {
	applyCart(await get('cart'));
}

function applyCart(cart) {
	state.cart = cart;
	state.selectedCustomer = state.cart.selected_customer || null;
	renderCart(els.cartPanel, state.cart);
	renderSelectedCustomer(els.selectedCustomer, state.selectedCustomer);
	renderSelectedCustomer(els.checkoutCustomer, state.selectedCustomer);
}

async function loadOrders() {
	if (!els.ordersList || !els.ordersFilterForm) {
		return;
	}

	const requestId = ++orderSearchSeq;
	els.ordersList.setAttribute('aria-busy', 'true');
	try {
		const formData = new FormData(els.ordersFilterForm);
		const query = {
			search: String(formData.get('search') || ''),
			status: String(formData.get('status') || ''),
		};
		const sameQuery = !!ordersQuery && ordersQuery.search === query.search && ordersQuery.status === query.status;
		const params = new URLSearchParams(query);

		const orders = await get(`orders?${params.toString()}`);
		if (requestId !== orderSearchSeq) {
			return; // A newer search is running; don't overwrite its results.
		}
		ordersQuery = query;
		ordersPage = Number(orders && orders.page) || 1;
		ordersLoadingMore = false;
		state.orders = orders;
		populateOrderStatusFilter(state.orders.status_list || []);
		renderOrdersList(els.ordersList, state.orders);

		if (state.activeOrder && state.activeOrder.order_id) {
			const match = state.orders.items.find((item) => Number(item.order_id) === Number(state.activeOrder.order_id));
			// A refresh of the same list keeps the open order even if it sits on a
			// later page that is not reloaded.
			if (match || sameQuery) {
				await openOrderDetail(Number(state.activeOrder.order_id));
				return;
			}
		}

		state.activeOrder = null;
		if (els.orderDetail) {
			els.orderDetail.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('selectOrderPrompt', 'Select a POS order to view and manage it.'))}</p>`;
		}
	} finally {
		if (requestId === orderSearchSeq) {
			els.ordersList.removeAttribute('aria-busy');
		}
	}
}

/**
 * Append the next page of POS orders for the filters currently shown.
 */
async function loadMoreOrders() {
	const items = state.orders && Array.isArray(state.orders.items) ? state.orders.items : [];
	if (!ordersQuery || ordersLoadingMore || Number(state.orders && state.orders.total || 0) <= items.length) {
		return;
	}

	const requestId = orderSearchSeq; // A new search bumps this and voids this page.
	ordersLoadingMore = true;
	renderOrdersList(els.ordersList, state.orders);

	try {
		const params = new URLSearchParams(Object.assign({}, ordersQuery, { page: String(ordersPage + 1) }));
		const next = await get(`orders?${params.toString()}`);
		if (requestId !== orderSearchSeq) {
			return;
		}

		const seen = new Set(items.map(function (item) { return Number(item.order_id); }));
		const added = (next && Array.isArray(next.items) ? next.items : []).filter(function (item) {
			return !seen.has(Number(item.order_id));
		});

		state.orders.items = items.concat(added);
		state.orders.total = added.length ? Number(next.total || 0) : state.orders.items.length;
		ordersPage = Number(next && next.page) || ordersPage + 1;
	} finally {
		if (requestId === orderSearchSeq) {
			ordersLoadingMore = false;
			renderOrdersList(els.ordersList, state.orders);
		}
	}
}

function observeOrdersMore(container) {
	if (!container || typeof window.IntersectionObserver !== 'function') {
		return;
	}

	if (!ordersMoreObserver) {
		ordersMoreObserver = new window.IntersectionObserver(function (entries) {
			if (entries.some(function (entry) { return entry.isIntersecting; })) {
				loadMoreOrders().catch(showError);
			}
		}, { root: container, rootMargin: '0px 0px 120px 0px' });
	}

	ordersMoreObserver.disconnect();
	const sentinel = container.querySelector('[data-orders-more]');
	if (sentinel && !ordersLoadingMore) {
		ordersMoreObserver.observe(sentinel);
	}
}

async function addProduct(productId) {
	const products = Array.isArray(state.products)
		? state.products
		: Array.isArray(state.config && state.config.lastProducts)
			? state.config.lastProducts
			: [];
	const product = products.find(function (item) { return Number(item.id) === Number(productId); });

	if (product && product.stock_source === 'wcms_locations') {
		if (Array.isArray(product.stock_locations) && product.stock_locations.length === 1) {
			const added = await confirmableAddToCart({
				product_id: productId,
				quantity: 1,
				cart_item_data: {
					wcms_location_id: product.stock_locations[0].id,
				},
			});
			if (!added) {
				return;
			}
			applyCart(added);
			announce(t('cartUpdated', 'Cart updated.'), undefined, false);
			return;
		}

		await openProductDetail(productId);
		return;
	}

	const added = await confirmableAddToCart({ product_id: productId, quantity: 1 });
	if (!added) {
		return;
	}
	applyCart(added);
	announce(t('cartUpdated', 'Cart updated.'), undefined, false);
}

async function openProductDetail(productId) {
	const stockStatus = collectFilters(els.filters).stock_status || 'all';
	const product = await get(`products/${productId}?stock_status=${encodeURIComponent(stockStatus)}`);
	if (!productDetailNeedsChoice(product)) {
		const selectedVariation = Array.isArray(product.variations) && product.variations.length === 1
			? product.variations[0]
			: null;
		const payload = {
			product_id: product.id,
			quantity: 1,
			variation_id: selectedVariation ? Number(selectedVariation.id) : 0,
			variation: selectedVariation ? buildVariationPayload(selectedVariation) : {},
		};

		const locationSource = selectedVariation || product;

		if (locationSource && locationSource.stock_source === 'wcms_locations' && Array.isArray(locationSource.stock_locations) && locationSource.stock_locations.length === 1) {
			payload.cart_item_data = {
				wcms_location_id: locationSource.stock_locations[0].id,
			};
		}

		const added = await confirmableAddToCart(payload);
		if (!added) {
			return;
		}
		applyCart(added);
		announce(t('cartUpdated', 'Cart updated.'), undefined, false);
		return;
	}

	state.activeProduct = product;
	els.productDetail.innerHTML = renderProductDetail(product);
	openDialog(els.productDialog, 'input:not([type="hidden"]), select, button[type="submit"]');
	if (els.productDetail.querySelector('form')) {
		const form = els.productDetail.querySelector('form');
		const locationField = els.productDetail.querySelector('[data-role="location-field"]');
		const syncLocationField = function () {
			if (locationField) {
				locationField.innerHTML = renderLocationField(product, getCurrentLocationSource(product, form));
			}
		};

		form.addEventListener('change', function (event) {
			if (event.target && event.target.name === 'variation_id') {
				syncLocationField();
			}
		});

		syncLocationField();

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			try {
				const formData = new FormData(event.currentTarget);
				const stockSource = getCurrentLocationSource(product, event.currentTarget);
				const selectedSource = stockSource || product;
				const locationId = Number(formData.get('wcms_location_id') || 0);

				if (!selectedSource || selectedSource.has_price === false) {
					throw new Error(t('priceNotSet', 'Price is not set for this product.'));
				}

				if (stockSource && Array.isArray(stockSource.stock_locations) && stockSource.stock_locations.length > 1 && !locationId) {
					throw new Error(t('locationRequired', 'Choose a stock location.'));
				}

				const added = await confirmableAddToCart({
					product_id: product.id,
					variation_id: Number(formData.get('variation_id') || 0),
					variation: buildVariationPayload(stockSource),
					quantity: Number(formData.get('quantity') || 1),
					cart_item_data: locationId ? { wcms_location_id: locationId } : {},
				}, {
					closeProductDialogOnSuccess: true,
				});
				if (!added) {
					return;
				}
				applyCart(added);
			} catch (error) {
				showError(error);
			}
		});
	}
}

async function selectCustomer(customerId) {
	// The response carries the full cart incl. selected_customer (same as GET cart).
	applyCart(await post('cart/customer', { customer_id: customerId }));
	announce(t('customerSelected', 'Customer selected.'));
}

async function openOrderDetail(orderId) {
	const order = await get(`orders/${orderId}`);
	const isSameOrder = state.activeOrder && Number(state.activeOrder.order_id) === Number(orderId);
	state.activeOrder = order;
	if (state.orders) {
		renderOrdersList(els.ordersList, state.orders);
	}
	renderOrderDetail(els.orderDetail, order);
	// The detail column scrolls on its own; start a newly opened order at the top,
	// but keep the position when the same order is refreshed after an action.
	if (!isSameOrder) {
		els.orderDetail.scrollTop = 0;
	}
}

async function openOrderCustomerEditor(orderId) {
	const order = state.activeOrder && Number(state.activeOrder.order_id) === Number(orderId)
		? state.activeOrder
		: await get(`orders/${orderId}`);

	state.activeOrder = order;
	setCustomerFormContext('order', order.order_id);
	fillCustomerForm(els.customerForm, order.customer || null);
	if (els.customerFormTitle) {
		els.customerFormTitle.textContent = t('orderCustomerFormTitle', 'Order customer details');
	}
	openDialog(els.customerFormDialog, 'input:not([type="hidden"])');
}

function setCustomerFormContext(context, orderId) {
	if (!els.customerForm) {
		return;
	}

	const contextInput = els.customerForm.querySelector('[name="context"]');
	const orderInput = els.customerForm.querySelector('[name="order_id"]');

	if (contextInput) {
		contextInput.value = context;
	}

	if (orderInput) {
		orderInput.value = orderId ? String(orderId) : '';
	}
}

/**
 * Label the customer form's save button by what saving does: a new customer
 * (customer context, no customer ID) is saved and selected for the sale;
 * edits and order customer details are just saved.
 */
function syncCustomerFormSubmitLabel(form) {
	const button = form ? form.querySelector('button[type="submit"]') : null;
	if (!button) {
		return;
	}

	const contextInput = form.querySelector('[name="context"]');
	const idInput = form.querySelector('[name="customer_id"]');
	const isNewCustomer = (!contextInput || contextInput.value === 'customer') && !(idInput && idInput.value);
	button.textContent = isNewCustomer
		? t('saveAndSelectCustomer', 'Uložit a vybrat zákazníka')
		: t('saveCustomer', 'Save customer');
}

function resetCustomerFormContext() {
	setCustomerFormContext('customer', '');

	if (els.customerFormTitle) {
		els.customerFormTitle.textContent = t('customerFormTitle', 'Customer');
	}
}

function openCustomerForm(customer, isManagement) {
	state.customerFormManagement = !!isManagement;
	resetCustomerFormContext();
	fillCustomerForm(els.customerForm, customer);
	if (state.customerFormManagement) {
		closeDialog(els.customerSearchDialog);
	}
	openDialog(els.customerFormDialog, 'input:not([type="hidden"])');
}

async function openCustomerDirectory() {
	state.customerFormManagement = false;
	resetCustomerDirectory();
	openDialog(els.customerSearchDialog, 'input[type="search"]');
	await loadCustomerDirectory('');
}

function populateCustomProductTaxRates() {
	if (!els.customProductTaxRate) {
		return;
	}

	const taxRates = (state.config && state.config.custom_product_tax_rates) || [{ tax_class: '', label: t('noVatRate', 'No VAT rate') }];
	els.customProductTaxRate.innerHTML = taxRates.map(function (taxRate) {
		return `<option value="${escapeAttribute(taxRate.tax_class || '')}">${escapeHtml(taxRate.label || '')}</option>`;
	}).join('');
}

function resetCustomerDirectory() {
	if (els.customerSearchForm) {
		els.customerSearchForm.reset();
	}
	if (els.customerResults) {
		els.customerResults.innerHTML = '';
	}
}

async function loadCustomerDirectory(search) {
	if (!els.customerResults) {
		return;
	}

	const requestId = ++customerSearchSeq;
	els.customerResults.setAttribute('aria-busy', 'true');
	try {
		const results = await get(`customers?search=${encodeURIComponent(search)}&per_page=50`);
		if (requestId !== customerSearchSeq) {
			return; // A newer search is running; don't overwrite its results.
		}
		renderCustomerResults(els.customerResults, Array.isArray(results.items) ? results.items : []);
	} finally {
		if (requestId === customerSearchSeq) {
			els.customerResults.removeAttribute('aria-busy');
		}
	}
}

function renderProductDetail(product) {
	const variationOptions = sortVariationsByLabel(product.variations).map((variation) => `
		<label>
			<input type="radio" name="variation_id" value="${variation.id}" required ${variation.has_price ? '' : 'disabled'}>
			<span>${escapeHtml(renderVariationLabel(variation))}</span>
			${renderStockMeta(variation, { hideLocationLabel: true })}
			<strong>${variation.price_html}</strong>
		</label>
	`).join('');

	return `
		<div class="minimal-pos-detail-layout">
			<img src="${escapeAttribute((product.image && product.image.url) || '')}" alt="${escapeAttribute((product.image && product.image.alt) || '')}">
			<div>
				<h3>${escapeHtml(product.title)}</h3>
				<p class="minimal-pos-price">${product.price_html}</p>
				${renderStockMeta(product, { hideLocationLabel: true })}
				<p>${escapeHtml(product.description || '')}</p>
				<form class="minimal-pos-stacked-form">
					${product.variations && product.variations.length ? `<fieldset class="minimal-pos-detail-variations"><legend>${escapeHtml(t('chooseOptions', 'Choose options'))}</legend>${variationOptions}</fieldset>` : ''}
					<div data-role="location-field"></div>
					<label>
						<span>${escapeHtml(t('quantity', 'Quantity'))}</span>
						<input type="number" name="quantity" min="1" step="1" value="1" inputmode="numeric" required>
					</label>
					<button type="submit" class="minimal-pos-button" ${product.has_price || (product.variations && product.variations.length) ? '' : 'disabled'}>${escapeHtml(t('addToCart', 'Add to cart'))}</button>
				</form>
			</div>
		</div>
	`;
}

/**
 * Sort variations by their visible label in natural order, so numbers compare
 * by value ("Číslo série: 5/80" before "50/80", "3/80" before "11/80").
 * Returns a sorted copy; product.variations keeps its original order.
 */
function sortVariationsByLabel(variations) {
	if (!Array.isArray(variations)) {
		return [];
	}

	return variations.slice().sort(function (a, b) {
		const labelA = renderVariationLabel(a);
		const labelB = renderVariationLabel(b);

		return variationLabelCollator
			? variationLabelCollator.compare(labelA, labelB)
			: labelA.localeCompare(labelB, undefined, { numeric: true, sensitivity: 'base' });
	});
}

function renderVariationLabel(variation) {
	if (variation.summary) {
		return variation.summary;
	}

	if (Array.isArray(variation.attributes)) {
		return variation.attributes.map(function (attribute) {
			return `${attribute.label}: ${attribute.value}`;
		}).join(', ');
	}

	return '';
}

function debounceLoadProducts() {
	window.clearTimeout(searchTimer);
	searchTimer = window.setTimeout(() => {
		loadProductsPage({ append: false }).catch(showError);
	}, 180);
}

function setupProductPaginationObserver() {
	if (!els.productStatus || typeof window.IntersectionObserver !== 'function') {
		return;
	}

	if (state.productObserver) {
		state.productObserver.disconnect();
	}

	state.productObserver = new window.IntersectionObserver(function (entries) {
		const entry = entries[0];

		if (!entry || !entry.isIntersecting) {
			return;
		}

		handleProductScroll();
	}, {
		root: null,
		rootMargin: '300px 0px',
		threshold: 0,
	});

	state.productObserver.observe(els.productStatus);
}

async function loadProductsPage(options) {
	const append = !!(options && options.append);
	const filters = collectFilters(els.filters);
	const queryKey = JSON.stringify(filters);
	const nextPage = append && state.productQueryKey === queryKey ? state.productPage + 1 : 1;

	if (state.productLoading && append) {
		return;
	}

	if (append && (!state.productHasMore || state.productQueryKey !== queryKey)) {
		return;
	}

	state.productLoading = true;
	updateProductStatus();

	const requestId = ++state.productRequestId;
	try {
		// Later pages resume after the previous page's last product (keyset cursor)
		// instead of re-scanning the catalogue from the start. The numeric page stays
		// as the fallback when the server did not return a cursor.
		const useCursor = append && !!state.productCursor && state.productQueryKey === queryKey;
		const params = new URLSearchParams({
			...filters,
			page: String(nextPage),
		});
		if (useCursor) {
			params.set('cursor', state.productCursor);
		}
		const response = await get(`products?${params.toString()}`);

		if (requestId !== state.productRequestId) {
			return;
		}

		const newItems = Array.isArray(response.items) ? response.items : [];
		state.products = append ? state.products.concat(newItems) : newItems;
		state.productPage = Number(response.page || nextPage);
		state.productHasMore = !!response.has_more;
		state.productCursor = typeof response.next_cursor === 'string' ? response.next_cursor : '';
		state.productQueryKey = queryKey;
		state.config = state.config || {};
		state.config.lastProducts = state.products;
		// Append only the newly loaded cards; a fresh query still replaces the grid.
		renderProducts(els.products, append ? newItems : state.products, { append: append && newItems.length > 0 && !!els.products.querySelector('.minimal-pos-product-card') });
		const productCountLabel = formatProductCount(state.products.length);
		els.productCount.textContent = productCountLabel;
		els.productCount.setAttribute('aria-label', productCountLabel);
		setupProductPaginationObserver();
		window.requestAnimationFrame(handleProductScroll);
	} finally {
		if (requestId === state.productRequestId) {
			state.productLoading = false;
			updateProductStatus();
		}
	}
}

function handleProductScroll() {
	if (
		!els.products ||
		state.productLoading ||
		!state.productHasMore
	) {
		return;
	}

	const sentinel = els.productStatus || els.products;
	const rect = sentinel.getBoundingClientRect();
	if (rect.top - window.innerHeight <= 300) {
		loadProductsPage({ append: true }).catch(showError);
	}
}

function updateProductStatus() {
	if (!els.productStatus) {
		return;
	}
	if (els.products) {
		els.products.setAttribute('aria-busy', state.productLoading ? 'true' : 'false');
	}

	if (state.productLoading && state.productPage > 0) {
		els.productStatus.textContent = t('loading', 'Loading…');
		return;
	}

	els.productStatus.textContent = '';
}

function debounceLoadOrders() {
	window.clearTimeout(orderSearchTimer);
	orderSearchTimer = window.setTimeout(() => {
		loadOrders().catch(showError);
	}, SEARCH_DELAY_MS);
}

function populateOrderStatusFilter(statuses) {
	if (!els.ordersFilterForm || !state.config) {
		return;
	}

	const select = els.ordersFilterForm.querySelector('[name="status"]');
	if (!select) {
		return;
	}

	const currentValue = select.value;
	const options = Array.isArray(statuses) ? statuses : [];

	select.innerHTML = `<option value="">${escapeHtml(t('allStatuses', 'All statuses'))}</option>${options.map(function (status) {
		return `<option value="${escapeHtml(status.id)}">${escapeHtml(status.title)}</option>`;
	}).join('')}`;

	if (currentValue && options.some(function (status) { return status.id === currentValue; })) {
		select.value = currentValue;
	}
}

/**
 * Show the in-dialog notice for a sale refused because VAT was missing.
 *
 * @param {Error & {data?: {items?: string[]}}} error REST error.
 */
function showTaxGuardNotice(error) {
	if (!els.checkoutForm) {
		showError(error);
		return;
	}

	let notice = document.getElementById('minimal-pos-tax-guard-notice');
	if (!notice) {
		notice = document.createElement('div');
		notice.id = 'minimal-pos-tax-guard-notice';
		notice.className = 'minimal-pos-tax-guard-notice';
		notice.setAttribute('role', 'alert');
		const actions = els.checkoutForm.querySelector('.minimal-pos-checkout-actions');
		els.checkoutForm.insertBefore(notice, actions || null);
	}

	const items = error && error.data && Array.isArray(error.data.items) ? error.data.items : [];
	notice.innerHTML =
		'<p class="minimal-pos-tax-guard-title">' + escapeHtml(t('taxGuardTitle', 'Prodej nebyl dokončen – nepodařilo se spočítat DPH')) + '</p>' +
		(items.length
			? '<p>' + escapeHtml(t('taxGuardItems', 'Týká se položek:')) + ' <strong>' + items.map(escapeHtml).join(', ') + '</strong></p>'
			: '') +
		'<p>' + escapeHtml(t('taxGuardNothingSaved', 'Nic nebylo zaznamenáno – žádná objednávka, EET, faktura ani pohyb skladu. Košík zůstal beze změny.')) + '</p>' +
		'<ol>' +
		'<li>' + escapeHtml(t('taxGuardStepRetry', 'Klikněte na „Přepočítat DPH a zaznamenat platbu“.')) + '</li>' +
		'<li>' + escapeHtml(t('taxGuardStepReload', 'Pokud se prodej znovu nedokončí, obnovte stránku pokladny (košík zůstane uložený), znovu otevřete platbu a zaznamenejte ji.')) + '</li>' +
		'<li>' + escapeHtml(t('taxGuardStepSettings', 'Pokud ani to nepomůže, zkontrolujte nastavení DPH (nebo o to požádejte správce): pro zemi obchodu (WooCommerce → Nastavení → Obecné) musí ve WooCommerce → Nastavení → Daň existovat sazba DPH pro každou daňovou třídu prodávaných položek. Sazbu doplňte, nebo – pokud obchod DPH neuplatňuje – daně ve WooCommerce → Nastavení → Obecné vypněte.')) + '</li>' +
		'<li>' + escapeHtml(t('taxGuardStepAdmin', 'Dokud prodej nelze dokončit, nezaznamenávejte ho jiným způsobem. Správce už dostal e-mail s podrobnostmi; prodej dokončíte, jakmile bude nastavení opravené.')) + '</li>' +
		'</ol>' +
		'<button type="button" class="minimal-pos-button" data-tax-guard-retry>' + escapeHtml(t('taxGuardRetry', 'Přepočítat DPH a zaznamenat platbu')) + '</button>';
	notice.hidden = false;

	const retry = notice.querySelector('[data-tax-guard-retry]');
	retry.addEventListener('click', async function () {
		retry.disabled = true;
		try {
			// Refresh the cart (server recalculates totals and VAT), then submit
			// the same payment again; checkout recalculates VAT once more.
			await loadCart();
			syncCheckoutTotal();
		} catch (loadError) {
			window.console.error(loadError);
		}
		if (typeof els.checkoutForm.requestSubmit === 'function') {
			els.checkoutForm.requestSubmit();
		} else {
			els.checkoutForm.dispatchEvent(new Event('submit', { cancelable: true }));
		}
	});
	notice.scrollIntoView({ block: 'nearest' });
}

/** Remove the missing-VAT notice from the payment dialog. */
function hideTaxGuardNotice() {
	const notice = document.getElementById('minimal-pos-tax-guard-notice');
	if (notice) {
		notice.remove();
	}
}

function showError(error) {
	announce(error.message || t('somethingWentWrong', 'Something went wrong.'), 'error');
	window.console.error(error);
}

function escapeHtml(value) {
	return String(value)
		.split('&').join('&amp;')
		.split('<').join('&lt;')
		.split('>').join('&gt;')
		.split('"').join('&quot;')
		.split("'").join('&#039;');
}

function escapeAttribute(value) {
	return escapeHtml(value);
}

async function request(path, options) {
	const response = await fetch(`${window.MinimalPOSConfig.restUrl}${path}`, {
		method: (options && options.method) || 'GET',
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': window.MinimalPOSConfig.nonce,
		},
		body: options && options.body ? JSON.stringify(options.body) : undefined,
	});

	const responseText = await response.text();
	let data = {};

	try {
		data = responseText ? JSON.parse(responseText) : {};
	} catch (error) {
		// Keep the raw response for diagnosis when WordPress/PHP returns an
		// HTML error page instead of the normal REST JSON error payload.
		data = {};
	}

	if (!response.ok) {
		window.console.error('LightPOS REST request failed', {
			path: path,
			method: (options && options.method) || 'GET',
			status: response.status,
			statusText: response.statusText,
			response: data,
			rawResponse: responseText,
		});
		const error = new Error(data.message || t('requestFailed', 'Request failed.'));
		error.code = data.code || '';
		error.data = data.data || {};
		throw error;
	}

	return data;
}

function get(path) {
	return request(path);
}

function post(path, body) {
	return request(path, { method: 'POST', body: body || {} });
}

function patch(path, body) {
	return request(path, { method: 'PATCH', body: body || {} });
}

function del(path) {
	return request(path, { method: 'DELETE' });
}

async function confirmableAddToCart(payload, options) {
	const dialogOptions = options || {};

	return queueCartMutation(async function () {
		try {
			const cart = await post('cart/items', payload);
			if (dialogOptions.closeProductDialogOnSuccess && els.productDialog && els.productDialog.open) {
				closeDialog(els.productDialog);
			}
			return cart;
		} catch (error) {
			if (!requiresStockConfirmation(error)) {
				throw error;
			}

			openStockConfirmDialog({
				mode: 'add',
				payload: payload,
				closeProductDialogOnSuccess: !!dialogOptions.closeProductDialogOnSuccess,
				quantity: payload.quantity || 1,
				message: error.message,
				availableQuantity: error.data && error.data.available_quantity != null ? error.data.available_quantity : '',
				requestedQuantity: error.data && error.data.requested_quantity != null ? error.data.requested_quantity : (payload.quantity || 1),
			});
			return false;
		}
	});
}

function queueCartMutation(callback) {
	const request = cartMutationQueue.then(callback, callback);
	cartMutationQueue = request.catch(function () {
		// Keep subsequent cart changes usable after a failed request.
	});
	return request;
}

async function confirmableQuantityUpdate(cartItemKey, quantity) {
	try {
		await patch(`cart/items/${cartItemKey}`, { quantity });
		return true;
	} catch (error) {
		if (!requiresStockConfirmation(error)) {
			throw error;
		}
		openStockConfirmDialog({
			mode: 'update',
			cartItemKey,
			quantity,
			message: error.message,
			availableQuantity: error.data && error.data.available_quantity != null ? error.data.available_quantity : '',
			requestedQuantity: error.data && error.data.requested_quantity != null ? error.data.requested_quantity : quantity,
		});
		return false;
	}
}

function requiresStockConfirmation(error) {
	return !!(
		error &&
		error.code === 'minimal_pos_stock_confirmation' &&
		error.data &&
		error.data.requires_confirmation
	);
}

function openStockConfirmDialog(payload) {
	state.pendingStockConfirmation = payload;

	if (els.stockConfirmTitle) {
		els.stockConfirmTitle.textContent = t('stockWarning', 'Stock warning');
	}

	if (els.stockConfirmMessage) {
		const fallbackMessage = payload.mode === 'add'
			? t('confirmOverstockAdd', 'Add to cart anyway?')
			: t('confirmOverstockIncrease', 'Increase quantity anyway?');
		els.stockConfirmMessage.textContent = payload.message || fallbackMessage;
	}

	if (els.stockConfirmAvailable) {
		els.stockConfirmAvailable.textContent = formatQuantityValue(payload.availableQuantity);
	}

	if (els.stockConfirmRequested) {
		els.stockConfirmRequested.textContent = formatQuantityValue(payload.requestedQuantity);
	}

	if (els.stockConfirmQuantity) {
		els.stockConfirmQuantity.value = String(payload.quantity || payload.requestedQuantity || 1);
	}

	if (els.stockConfirmSubmit) {
		els.stockConfirmSubmit.textContent = payload.mode === 'add'
			? t('addToCartAction', 'Add to cart')
			: t('updateQuantityAction', 'Update quantity');
	}

	if (els.stockConfirmDialog) {
		openDialog(els.stockConfirmDialog, '#minimal-pos-stock-confirm-quantity');
	}

	if (els.stockConfirmQuantity) {
		window.setTimeout(function () {
			els.stockConfirmQuantity.focus();
			els.stockConfirmQuantity.select();
		}, 20);
	}
}

function closeStockConfirmDialog() {
	state.pendingStockConfirmation = null;

	closeDialog(els.stockConfirmDialog);
}

function formatQuantityValue(quantity) {
	const value = Number(quantity || 0);

	if (!Number.isFinite(value)) {
		return String(quantity || '');
	}

	return Number.isInteger(value) ? String(value) : String(value);
}

function announce(message, type, dialogNotice) {
	const region = els.liveRegion;
	if (!region) {
		return;
	}

	moveNoticeIntoActiveDialog();
	window.clearTimeout(noticeTimer);
	region.dataset.dialogNotice = dialogNotice === false ? 'false' : 'true';
	region.hidden = false;
	region.classList.toggle('is-error', type === 'error');
	region.setAttribute('role', type === 'error' ? 'alert' : 'status');
	region.textContent = '';
	window.setTimeout(function () {
		region.textContent = message;
	}, 20);
	noticeTimer = window.setTimeout(function () {
		region.hidden = true;
		region.textContent = '';
	}, type === 'error' ? 8000 : 4500);
}

function collectFilters(form) {
	return {
		search: document.getElementById('minimal-pos-search') ? document.getElementById('minimal-pos-search').value : '',
		stock_status: form.querySelector('[name="stock_status"]') ? form.querySelector('[name="stock_status"]').value : 'instock',
		category: form.querySelector('[name="category"]') ? form.querySelector('[name="category"]').value : '',
		brand: form.querySelector('[name="brand"]') ? form.querySelector('[name="brand"]').value : '',
		tag: form.querySelector('[name="tag"]') ? form.querySelector('[name="tag"]').value : '',
		location: form.querySelector('[name="location"]') ? form.querySelector('[name="location"]').value : '',
		language: form.querySelector('[name="language"]') ? form.querySelector('[name="language"]').value : '',
		sort: form.querySelector('[name="sort"]') ? form.querySelector('[name="sort"]').value : 'title_asc',
	};
}

function syncFilterState() {
	if (!els.filters) return;

	els.filters.querySelectorAll('.minimal-pos-filter-control').forEach(function (control) {
		const select = control.querySelector('select');
		if (!select) return;
		const isDefault = (select.name === 'stock_status' && select.value === 'all') ||
			(select.name === 'language' && select.value === 'all') ||
			(select.name === 'sort' && select.value === 'title_asc') ||
			(!select.value);
		control.classList.toggle('is-active', !isDefault);
	});

	if (els.resetFilters) {
		const hasChangedSelect = Array.from(els.filters.querySelectorAll('select')).some(function (select) {
			if (!Object.prototype.hasOwnProperty.call(select.dataset, 'defaultValue')) {
				select.dataset.defaultValue = select.value;
			}
			return select.value !== select.dataset.defaultValue;
		});
		const hasSearch = !!(els.search && els.search.value.trim());
		els.resetFilters.hidden = !hasChangedSelect && !hasSearch;
	}
}

function getStoredProductView() {
	try {
		return window.localStorage.getItem('minimalPosProductView') === 'list' ? 'list' : 'grid';
	} catch (error) {
		return 'grid';
	}
}

function setProductView(view) {
	const productView = view === 'list' ? 'list' : 'grid';

	if (els.products) {
		els.products.classList.toggle('is-list-view', productView === 'list');
	}
	if (els.productColumnsControl) {
		els.productColumnsControl.hidden = productView !== 'grid';
	}

	document.querySelectorAll('[data-action="set-product-view"]').forEach(function (button) {
		button.setAttribute('aria-pressed', String(button.dataset.productView === productView));
	});

	try {
		window.localStorage.setItem('minimalPosProductView', productView);
	} catch (error) {
		// The switcher remains functional when local storage is unavailable.
	}
}

function getStoredProductColumns() {
	try {
		return Number(window.localStorage.getItem('minimalPosProductColumns') || 5);
	} catch (error) {
		return 5;
	}
}

function setProductColumns(columns) {
	const columnCount = Math.min(6, Math.max(2, Number(columns) || 5));

	if (els.products) {
		els.products.style.setProperty('--minimal-pos-product-columns', String(columnCount));
		// Fewer grid columns have room for larger product imagery: 2 → 240px,
		// 3 → 210px, 4 → 180px, 5 → 150px, 6 → 120px.
		els.products.style.setProperty('--minimal-pos-product-image-height', `${Math.max(120, 300 - (30 * columnCount))}px`);
	}
	if (els.productColumns) {
		els.productColumns.value = String(columnCount);
	}
	try {
		window.localStorage.setItem('minimalPosProductColumns', String(columnCount));
	} catch (error) {
		// The density selector remains functional when local storage is unavailable.
	}
}

function syncSettingsControls() {
	if (els.settingsCurrency && state.cart && state.cart.currency) {
		els.settingsCurrency.value = state.cart.currency;
	}
	if (els.settingsLanguage && els.settingsForm && els.settingsForm.dataset.currentLocale) {
		els.settingsLanguage.value = els.settingsForm.dataset.currentLocale;
	}
}

function renderProducts(container, items, options) {
	const append = !!(options && options.append);

	if (!items.length) {
		if (!append) {
			container.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('noProductsFound', 'No products found. Try changing your search or filters.'))}</p>`;
		}
		return;
	}

	const html = items.map(function (product) {
		const needsChoice = product.is_variable || productNeedsLocationChoice(product);
		const actionDisabled = !product.has_price;
		const productTitle = product.title || '';
		const image = product.image || {};
		const actionLabel = needsChoice
			? sprintf(t('chooseOptionsFor', 'Choose options for %s'), productTitle)
			: sprintf(t('addProductToCart', 'Add %s to cart'), productTitle);

		return `
			<article class="minimal-pos-product-card" data-product-id="${escapeAttribute(product.id)}" data-product-type="${escapeAttribute(product.type || '')}">
				<div class="minimal-pos-product-image-wrap">
					<img src="${escapeAttribute(image.url || '')}" alt="${escapeAttribute(image.alt || '')}" class="minimal-pos-product-image" loading="lazy" decoding="async">
					${product.is_variable ? `<p class="minimal-pos-product-type">${escapeHtml(t('variantOptions', 'Variants'))}</p>` : ''}
				</div>
				<div class="minimal-pos-product-meta">
					<h3>${escapeHtml(productTitle)}</h3>
					<div class="minimal-pos-product-details">
						${renderStockMeta(product, { hideLocationLabel: true, separateLines: true })}
						${actionDisabled ? `<p class="minimal-pos-error">${escapeHtml(t('priceNotSet', 'Price is not set for this product.'))}</p>` : ''}
					</div>
					<p class="minimal-pos-price">${product.price_html}</p>
				</div>
				<button type="button" class="minimal-pos-product-card-action" data-action="${needsChoice ? 'open-product' : 'add-product'}" aria-label="${escapeAttribute(actionLabel)}" ${actionDisabled ? 'disabled' : ''}></button>
			</article>
		`;
	}).join('');

	if (append) {
		container.insertAdjacentHTML('beforeend', html);
	} else {
		container.innerHTML = html;
	}
}

function productNeedsLocationChoice(product) {
	return !!(
		product &&
		product.stock_source === 'wcms_locations' &&
		Array.isArray(product.stock_locations) &&
		product.stock_locations.length > 1 &&
		Number(product.stock_quantity || 0) > 0
	);
}

function productDetailNeedsChoice(product) {
	const singleVariation = product && Array.isArray(product.variations) && product.variations.length === 1
		? product.variations[0]
		: null;

	return !!(
		(product && Array.isArray(product.variations) && product.variations.length > 1) ||
		productNeedsLocationChoice(product) ||
		productNeedsLocationChoice(singleVariation)
	);
}

function renderStockMeta(item, options) {
	const hideLocationLabel = !!(options && options.hideLocationLabel);
	if (!item || (!item.is_in_stock && !item.stock_locations?.length)) {
		return `<p class="minimal-pos-result-meta">${escapeHtml(t('outOfStock', 'Out of stock'))}</p>`;
	}

	const parts = [];

	if (item.stock_quantity !== null && item.stock_quantity !== undefined && item.stock_quantity !== '') {
		parts.push(`${t('availableStock', 'Available stock')}: ${formatStockQuantity(item.stock_quantity)}`);
	}

	if (Array.isArray(item.stock_locations) && item.stock_locations.length) {
		const locationList = item.stock_locations.map(function (location) {
			return `${location.name} (${formatStockQuantity(location.quantity)})`;
		}).join(', ');
		parts.push(hideLocationLabel ? locationList : `${t('stockAtLocations', 'Stock by location')}: ${locationList}`);
	}

	if (!parts.length) {
		return '';
	}

	// Product tiles show quantity and locations on separate lines; elsewhere they share one line.
	const separateLines = !!(options && options.separateLines);
	return `<p class="minimal-pos-result-meta">${separateLines ? parts.map(escapeHtml).join('<br>') : escapeHtml(parts.join(' • '))}</p>`;
}

function formatStockQuantity(quantity) {
	const value = Number(quantity);

	if (!Number.isFinite(value)) {
		return '';
	}

	return Number.isInteger(value) ? String(value) : String(value);
}

function getCurrentLocationSource(product, form) {
	if (!product || product.stock_source !== 'wcms_locations') {
		return null;
	}

	if (!product.variations || !product.variations.length) {
		return product;
	}

	const variationId = Number(new FormData(form).get('variation_id') || 0);
	if (!variationId) {
		return null;
	}

	return product.variations.find(function (variation) {
		return Number(variation.id) === variationId;
	}) || null;
}

function renderLocationField(product, stockSource) {
	if (!product || product.stock_source !== 'wcms_locations') {
		return '';
	}

	if (product.variations && product.variations.length && !stockSource) {
		return `<p class="minimal-pos-result-meta">${escapeHtml(t('selectVariationFirst', 'Select a variation first'))}</p>`;
	}

	const source = stockSource || product;
	if (!source || !Array.isArray(source.stock_locations) || !source.stock_locations.length) {
		return `<p class="minimal-pos-result-meta">${escapeHtml(t('outOfStock', 'Out of stock'))}</p>`;
	}

	if (source.stock_locations.length === 1) {
		const location = source.stock_locations[0];
		return `
			<input type="hidden" name="wcms_location_id" value="${location.id}">
			<p class="minimal-pos-result-meta">${escapeHtml(t('stockLocation', 'Stock location'))}: ${escapeHtml(location.name)}</p>
		`;
	}

	return `
		<label>
			<span>${escapeHtml(t('stockLocation', 'Stock location'))}</span>
			<select name="wcms_location_id" required>
				<option value="">${escapeHtml(t('chooseLocation', 'Choose location'))}</option>
				${source.stock_locations.map(function (location) {
					return `<option value="${location.id}">${escapeHtml(location.name)} (${escapeHtml(formatStockQuantity(location.quantity))})</option>`;
				}).join('')}
			</select>
		</label>
	`;
}

function buildVariationPayload(stockSource) {
	if (!stockSource || !Array.isArray(stockSource.attributes)) {
		return {};
	}

	return stockSource.attributes.reduce(function (payload, attribute) {
		if (!attribute || !attribute.key) {
			return payload;
		}

		payload[`attribute_${attribute.key}`] = attribute.slug || '';
		return payload;
	}, {});
}

function renderVariation(variation) {
	if (Array.isArray(variation)) {
		return variation.map(function (attribute) {
			return `${attribute.label}: ${attribute.value}`;
		}).join(', ');
	}

	return '';
}

function renderCart(container, cart) {
	const itemsEl = container.querySelector('#minimal-pos-cart-items');
	const totalsEl = container.querySelector('#minimal-pos-cart-totals');
	const countEl = container.querySelector('#minimal-pos-cart-count');
	const checkoutButton = container.querySelector('#minimal-pos-open-checkout');
	const cancelSaleButton = container.querySelector('#minimal-pos-cancel-sale');
	const createOrderButton = document.getElementById('minimal-pos-create-order');
	const canReachCheckout = Array.isArray(cart.items) && cart.items.length > 0;

	countEl.textContent = String(cart.items.length);
	countEl.setAttribute('aria-label', sprintf(t('cartItemsCount', 'Items in cart: %s'), cart.items.length));
	if (checkoutButton) {
		checkoutButton.disabled = !canReachCheckout;
	}
	if (cancelSaleButton) {
		cancelSaleButton.disabled = !canReachCheckout;
	}
	if (createOrderButton) {
		createOrderButton.disabled = !canReachCheckout;
	}

	if (!cart.items.length) {
		itemsEl.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('cartEmpty', 'Cart is empty.'))}</p>`;
	} else {
		itemsEl.innerHTML = cart.items.map(function (item) {
			const itemTitle = item.title || '';
			return `
			<div class="minimal-pos-cart-item" data-cart-item-key="${escapeAttribute(item.key)}">
				<div class="minimal-pos-cart-item-header">
					<div>
						<strong>${escapeHtml(itemTitle)}</strong>
						${item.variation_id ? `<div class="minimal-pos-result-meta">${escapeHtml(item.variation_summary || renderVariation(item.variation))}</div>` : ''}
						${item.location_name ? `<div class="minimal-pos-result-meta">${escapeHtml(t('stockLocation', 'Stock location'))}: ${escapeHtml(item.location_name)}</div>` : ''}
					</div>
					<button type="button" class="minimal-pos-icon-button" data-action="remove-cart-item" aria-label="${escapeAttribute(sprintf(t('removeProduct', 'Remove %s'), itemTitle))}">×</button>
				</div>
				<div class="minimal-pos-cart-line">
					<div class="minimal-pos-row quantity-controls">
						<button type="button" class="minimal-pos-icon-button" data-action="decrease-qty" aria-label="${escapeAttribute(sprintf(t('decreaseQuantityFor', 'Decrease quantity for %s'), itemTitle))}">−</button>
						<span aria-label="${escapeAttribute(sprintf(t('currentQuantityFor', 'Current quantity for %s: %s'), itemTitle, item.quantity))}">${escapeHtml(item.quantity)}</span>
						<button type="button" class="minimal-pos-icon-button" data-action="increase-qty" aria-label="${escapeAttribute(sprintf(t('increaseQuantityFor', 'Increase quantity for %s'), itemTitle))}">+</button>
					</div>
					<div>${item.line_total_html || ''}</div>
				</div>
			</div>
			`;
		}).join('');
	}

	const feeRows = cart.fees.map(function (fee) {
		const removeFeeLabel = fee.type === 'discount'
			? t('removeDiscount', 'Remove discount')
			: t('removeFee', 'Remove fee');

		return `
		<div class="minimal-pos-totals-row">
			<div>
				<span>${escapeHtml(fee.name)}</span>
				<div class="minimal-pos-result-meta">${escapeHtml(fee.mode_label || '')}</div>
			</div>
			<div class="minimal-pos-row minimal-pos-totals-actions">
				<strong>${fee.amount_html || ''}</strong>
				<button type="button" class="minimal-pos-icon-button" data-action="remove-fee" data-fee-id="${fee.id}" aria-label="${escapeHtml(removeFeeLabel)}">×</button>
			</div>
		</div>
	`;
	}).join('');
	const shippingRows = cart.shipping_lines.map(function (line) {
		return `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(line.method_title)}</span>
			<div class="minimal-pos-row minimal-pos-totals-actions">
				<strong>${line.amount_html || ''}</strong>
				<button type="button" class="minimal-pos-icon-button" data-action="remove-shipping" data-shipping-id="${line.id}" aria-label="${escapeHtml(t('removeShipping', 'Remove shipping'))}">×</button>
			</div>
		</div>
	`;
	}).join('');
	const couponRows = cart.coupons.map(function (coupon) {
		return `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(coupon)}</span>
			<button type="button" class="minimal-pos-icon-button" data-action="remove-coupon" data-coupon="${escapeAttribute(coupon)}" aria-label="${escapeHtml(t('removeCoupon', 'Remove coupon'))}">×</button>
		</div>
	`;
	}).join('');
	const taxRows = (cart.totals.tax_lines || []).map(function (taxLine) {
		return `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(t('vat', 'VAT'))}: ${escapeHtml(taxLine.label || '')}</span>
			<strong>${taxLine.amount_html || ''}</strong>
		</div>
	`;
	}).join('');
	const fallbackTaxRow = !taxRows && cart.totals.tax_total_html ? `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(t('vat', 'VAT'))}</span>
			<strong>${cart.totals.tax_total_html || ''}</strong>
		</div>
	` : '';

	totalsEl.innerHTML = `
		${couponRows}
		${feeRows}
		${shippingRows}
		<div class="minimal-pos-totals-row"><span>${escapeHtml(t('subtotalInclVat', 'Subtotal incl. VAT'))}</span><strong>${cart.totals.subtotal_html || ''}</strong></div>
		<div class="minimal-pos-totals-row"><span>${escapeHtml(t('subtotalExVat', 'Subtotal excl. VAT'))}</span><strong>${cart.totals.subtotal_ex_tax_html || ''}</strong></div>
		${taxRows || fallbackTaxRow}
		<div class="minimal-pos-totals-row"><span>${escapeHtml(t('total', 'Total'))}</span><strong>${cart.totals.total_html || ''}</strong></div>
	`;
	syncCheckoutTotal();
}

function renderSelectedCustomer(container, customer) {
	if (!container) {
		return;
	}

	if (!customer) {
		const showCartActions = container.id === 'minimal-pos-selected-customer';
		const emptyActions = showCartActions ? `
			<div class="minimal-pos-row minimal-pos-selected-actions">
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-search">${escapeHtml(t('chooseCustomer', 'Choose customer'))}</button>
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-form">${escapeHtml(t('newCustomer', 'New customer'))}</button>
			</div>
		` : '';

		container.innerHTML = `
			<div class="minimal-pos-selected-card">
					<span class="minimal-pos-result-meta">${escapeHtml(t('customerLabel', 'Zákazník'))}</span>
				<strong>${escapeHtml(t('guestCustomer', 'Guest customer'))}</strong>
				${emptyActions}
			</div>
		`;
		return;
	}

	const showInlineEdit = container.id === 'minimal-pos-checkout-customer';
	const showCartActions = container.id === 'minimal-pos-selected-customer';
	const inlineEditButton = showInlineEdit ? `
		<button type="button" class="minimal-pos-button minimal-pos-button-secondary minimal-pos-inline-edit" id="minimal-pos-edit-customer-inline">
			<span class="minimal-pos-inline-edit-icon" aria-hidden="true">&#9998;</span>
			<span>${escapeHtml(t('edit', 'Edit'))}</span>
		</button>
	` : '';
	const cartActions = showCartActions ? `
		<div class="minimal-pos-row minimal-pos-selected-actions">
			<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-search">${escapeHtml(t('changeCustomer', 'Change customer'))}</button>
			<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-form">${escapeHtml(t('newCustomer', 'New customer'))}</button>
		</div>
	` : '';

	container.innerHTML = `
		<div class="minimal-pos-selected-card">
			${inlineEditButton}
			<span class="minimal-pos-result-meta">${escapeHtml(t('customerLabel', 'Zákazník'))}</span>
			<strong>${escapeHtml(customer.display_name || customer.email || t('customer', 'Customer'))}</strong>
			<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
			<div class="minimal-pos-result-meta">${escapeHtml((customer.billing && customer.billing.phone) || '')}</div>
			${cartActions}
		</div>
	`;
}

function renderCustomerResults(container, customers) {
	if (!customers.length) {
		container.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('noCustomersFound', 'No customers found.'))}</p>`;
		return;
	}

	container.innerHTML = customers.map(function (customer) {
		const customerName = customer.display_name || customer.email || t('customer', 'Customer');
		return `
			<div class="minimal-pos-customer-result" data-customer-id="${escapeAttribute(customer.id)}">
				<div class="minimal-pos-customer-result-head">
					<div>
						<strong>${escapeHtml(customerName)}</strong>
						<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
						<div class="minimal-pos-result-meta">${escapeHtml((customer.billing && customer.billing.phone) || '')}</div>
					</div>
					<div class="minimal-pos-row">
						<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="edit-customer" aria-label="${escapeAttribute(sprintf(t('editCustomerDetails', 'Edit customer details'), customerName))}">${escapeHtml(t('edit', 'Edit'))}</button>
						<button type="button" class="minimal-pos-button" data-action="select-customer" aria-label="${escapeAttribute(sprintf(t('selectCustomerNamed', 'Select %s'), customerName))}">${escapeHtml(t('select', 'Select'))}</button>
					</div>
				</div>
			</div>
		`;
	}).join('');
}

function fillCustomerForm(form, customer) {
	form.reset();
	form.querySelector('[name="customer_id"]').value = customer && customer.id ? customer.id : '';
	syncCustomerFormSubmitLabel(form);

	const fields = {
		email: customer && customer.email ? customer.email : '',
		'billing[first_name]': customer && customer.billing ? customer.billing.first_name || '' : '',
		'billing[last_name]': customer && customer.billing ? customer.billing.last_name || '' : '',
		'billing[company]': customer && customer.billing ? customer.billing.company || '' : '',
		'billing[phone]': customer && customer.billing ? customer.billing.phone || '' : '',
		'billing[email]': customer && customer.billing ? customer.billing.email || customer.email || '' : '',
		'billing[address_1]': customer && customer.billing ? customer.billing.address_1 || '' : '',
		'billing[address_2]': customer && customer.billing ? customer.billing.address_2 || '' : '',
		'billing[city]': customer && customer.billing ? customer.billing.city || '' : '',
		'billing[postcode]': customer && customer.billing ? customer.billing.postcode || '' : '',
		'billing[country]': customer && customer.billing ? customer.billing.country || '' : '',
		'billing[state]': customer && customer.billing ? customer.billing.state || '' : '',
		'shipping[first_name]': customer && customer.shipping ? customer.shipping.first_name || '' : '',
		'shipping[last_name]': customer && customer.shipping ? customer.shipping.last_name || '' : '',
		'shipping[company]': customer && customer.shipping ? customer.shipping.company || '' : '',
		'shipping[address_1]': customer && customer.shipping ? customer.shipping.address_1 || '' : '',
		'shipping[address_2]': customer && customer.shipping ? customer.shipping.address_2 || '' : '',
		'shipping[city]': customer && customer.shipping ? customer.shipping.city || '' : '',
		'shipping[postcode]': customer && customer.shipping ? customer.shipping.postcode || '' : '',
		'shipping[country]': customer && customer.shipping ? customer.shipping.country || '' : '',
		'shipping[state]': customer && customer.shipping ? customer.shipping.state || '' : '',
	};

	Object.entries(fields).forEach(function (entry) {
		const input = form.querySelector(`[name="${entry[0]}"]`);
		if (!input) {
			return;
		}

		if (input.matches('[data-state-input]')) {
			return; // Regions are applied below, once the country is known.
		}

		if (input.matches('select[data-country-select]')) {
			// New customer: keep the store's base country preselected by reset().
			if (customer) {
				setCountrySelectValue(input, entry[1]);
			} else {
				input.querySelectorAll('option[data-legacy-country]').forEach(function (option) {
					option.remove();
				});
			}
			return;
		}

		input.value = entry[1];
	});

	['billing', 'shipping'].forEach(function (prefix) {
		const address = customer && customer[prefix] ? customer[prefix] : null;
		updateStateField(form, prefix, address ? address.state || '' : '');
	});

	if (customer && customer.custom_meta) {
		Object.keys(customer.custom_meta).forEach(function (metaKey) {
			const input = form.querySelector(`[name="custom_meta[${metaKey}]"]`);
			if (input) {
				input.value = customer.custom_meta[metaKey] || '';
			}
		});
	}
}

/**
 * Select a country by ISO code, falling back to a name match for values typed
 * into the old free-text field. A value that matches nothing (or a country
 * outside the store's selling list) is kept as an extra option instead of
 * being silently cleared on save.
 */
function setCountrySelectValue(select, value) {
	select.querySelectorAll('option[data-legacy-country]').forEach(function (option) {
		option.remove();
	});

	const raw = String(value || '').trim();
	if (!raw) {
		select.value = '';
		return;
	}

	const options = Array.from(select.options);
	const byCode = options.find(function (option) {
		return option.value && option.value.toUpperCase() === raw.toUpperCase();
	});
	const byName = byCode || options.find(function (option) {
		return option.value && option.textContent.trim().toLowerCase() === raw.toLowerCase();
	});

	if (byName) {
		select.value = byName.value;
		return;
	}

	const legacy = document.createElement('option');
	legacy.value = raw;
	legacy.textContent = raw;
	legacy.dataset.legacyCountry = 'true';
	select.appendChild(legacy);
	select.value = raw;
}

function getWcStateConfig(form) {
	if (!wcStateConfigCache) {
		try {
			wcStateConfigCache = JSON.parse(form.dataset.wcStates || '{}');
		} catch (error) {
			wcStateConfigCache = {};
		}
	}

	return {
		states: wcStateConfigCache.states || {},
		hidden: Array.isArray(wcStateConfigCache.hidden) ? wcStateConfigCache.hidden : [],
	};
}

/**
 * Show the region field the way WooCommerce does for the selected country:
 * a dropdown when WooCommerce has a region list, nothing when the country has
 * no regions (e.g. CZ, SK), and a text input otherwise. Only the visible
 * control is enabled, so only it is submitted; a hidden field sends nothing and
 * the stored value is left untouched.
 */
function updateStateField(form, prefix, value) {
	const wrapper = form.querySelector(`[data-state-field="${prefix}"]`);
	const countrySelect = form.querySelector(`[name="${prefix}[country]"]`);
	if (!wrapper || !countrySelect) {
		return;
	}

	const input = wrapper.querySelector('[data-state-input]');
	const select = wrapper.querySelector('[data-state-select]');
	const config = getWcStateConfig(form);
	const country = String(countrySelect.value || '').toUpperCase();
	const list = Object.prototype.hasOwnProperty.call(config.states, country) ? config.states[country] : null;
	const hasList = !!list && !Array.isArray(list) && Object.keys(list).length > 0;
	const hidden = config.hidden.includes(country) || (Array.isArray(list) && list.length === 0) || (!!list && !Array.isArray(list) && !hasList);
	const raw = String(value || '').trim();

	wrapper.hidden = hidden;

	if (hidden) {
		input.hidden = false;
		input.disabled = true;
		input.value = raw;
		select.hidden = true;
		select.disabled = true;
		return;
	}

	if (!hasList) {
		select.hidden = true;
		select.disabled = true;
		input.hidden = false;
		input.disabled = false;
		input.value = raw;
		return;
	}

	const placeholder = select.dataset.placeholder || '';
	select.innerHTML = `<option value="">${escapeHtml(placeholder)}</option>` + Object.keys(list).map(function (code) {
		return `<option value="${escapeAttribute(code)}">${escapeHtml(list[code])}</option>`;
	}).join('');

	const options = Array.from(select.options);
	const match = raw ? (options.find(function (option) {
		return option.value && option.value.toUpperCase() === raw.toUpperCase();
	}) || options.find(function (option) {
		return option.value && option.textContent.trim().toLowerCase() === raw.toLowerCase();
	})) : null;

	if (match) {
		select.value = match.value;
	} else if (raw) {
		// Keep a value that is not in WooCommerce's list instead of clearing it.
		const legacy = document.createElement('option');
		legacy.value = raw;
		legacy.textContent = raw;
		select.appendChild(legacy);
		select.value = raw;
	} else {
		select.value = '';
	}

	input.hidden = true;
	input.disabled = true;
	select.hidden = false;
	select.disabled = false;
}

function serializeCustomerForm(form) {
	const data = {
		email: form.querySelector('[name="email"]') ? form.querySelector('[name="email"]').value : '',
		billing: {},
		shipping: {},
		custom_meta: {},
	};

	new FormData(form).forEach(function (value, key) {
		if (key.indexOf('billing[') === 0) {
			data.billing[key.slice(8, -1)] = value;
		} else if (key.indexOf('shipping[') === 0) {
			data.shipping[key.slice(9, -1)] = value;
		} else if (key.indexOf('custom_meta[') === 0) {
			data.custom_meta[key.slice(12, -1)] = value;
		}
	});

	return data;
}

/**
 * Render the EET (fiscalization) status card shared by the order-complete
 * dialog and the order-detail dialog. Renders nothing when the EET add-on
 * is not active (`order.eet_enabled` absent/false), so this is a no-op on
 * any site not running it.
 */
function isEetAwaitingResult(order) {
	return !!order && !!order.eet_enabled && (order.eet_status === 'pending' || order.eet_status === 'queued_retry');
}

function renderEetCard(order, cardId, options) {
	if (!order || !order.eet_enabled) {
		return '';
	}

	// "pending" = queued at checkout and about to be sent in the background.
	// Show a spinner while the POS is still polling for the result; once the
	// polling window ends (options.pollExpired) fall back to the plain label.
	const isWaiting = order.eet_status === 'pending' && !(options && options.pollExpired);

	const statusClass = {
		sent: 'minimal-pos-eet-status-success',
		verification_only: 'minimal-pos-eet-status-success',
		pending: 'minimal-pos-eet-status-pending',
		queued_retry: 'minimal-pos-eet-status-pending',
		error_permanent: 'minimal-pos-eet-status-error',
		not_applicable: 'minimal-pos-eet-status-neutral',
	}[order.eet_status] || 'minimal-pos-eet-status-neutral';

	const testBadge = order.eet_test_flag
		? `<span class="minimal-pos-eet-test-badge">${escapeHtml(t('eetTestBadge', 'TEST'))}</span>`
		: '';

	const errorLine = order.eet_error_text
		? `<div class="minimal-pos-eet-error-text">${escapeHtml(order.eet_error_text)}</div>`
		: '';

	// A quota/licence block is actionable, not merely an error. Keep the URL
	// supplied by the EET add-on separate from its escaped error message and
	// render both the requested plain link and a prominent purchase button.
	const purchaseAction = order.eet_license_gate_reason === 'quota_exhausted' && order.eet_subscription_url
		? `<div class="minimal-pos-eet-license-action"><a href="${escapeAttribute(order.eet_subscription_url)}" target="_blank" rel="noopener">${escapeHtml(order.eet_subscription_url)}</a><a href="${escapeAttribute(order.eet_subscription_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-primary">${escapeHtml(t('eetPurchaseLicense', 'Zakoupit licenci'))}</a></div>`
		: '';

	const warningsLine = Array.isArray(order.eet_warnings) && order.eet_warnings.length
		? `<div class="minimal-pos-eet-warnings">${order.eet_warnings.map((w) => escapeHtml(w)).join('<br>')}</div>`
		: '';

	const downloadAction = order.can_download_eet_confirmation && order.eet_confirmation_url
		? `<a href="${escapeAttribute(order.eet_confirmation_url)}" target="_blank" rel="noopener" class="minimal-pos-eet-download-icon" title="${escapeAttribute(t('eetDownloadConfirmation', 'Stáhnout potvrzení'))}" aria-label="${escapeAttribute(t('eetDownloadConfirmation', 'Stáhnout potvrzení'))}"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M12 3v12m0 0-5-5m5 5 5-5M4 17v3h16v-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>`
		: '';

	const downloadXmlAction = order.eet_raw_xml_url
		? `<a href="${escapeAttribute(order.eet_raw_xml_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary minimal-pos-eet-download">${escapeHtml(t('eetDownloadXml', 'Stáhnout XML potvrzení'))}</a>`
		: '';

	const notApplicableNote = 'not_applicable' === order.eet_status
		? `<div class="minimal-pos-result-meta">${escapeHtml(t('eetNotApplicableNote', 'Tato tržba zatím nebyla odeslána do systému EET (automatické odesílání je vypnuto, nebo se zatím nepodařilo spustit). Použijte tlačítko níže pro ruční odeslání.'))}</div>`
		: '';

	const sendLabel = order.eet_status === 'sent'
		? t('eetResend', 'Odeslat znovu do EET')
		: t('eetSend', 'Odeslat do EET');

	// Hide the send/resend button once the order already has a genuine
	// confirmation (sent) or a verification-only result - nothing useful
	// to do there. Show it for every other state (not yet sent, pending,
	// retrying, or failed), so a manual send is always reachable except
	// when it would be redundant.
	// Also hidden while a queued send is in flight, so a manual click cannot race
	// the background job and submit the same sale twice.
	const showSendButton = !isWaiting && !['sent', 'verification_only'].includes(order.eet_status);
	const sendAction = showSendButton
		? `<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="send-eet" data-order-id="${order.order_id}">${escapeHtml(sendLabel)}</button>`
		: '';

	return `
		<div class="minimal-pos-summary-card minimal-pos-eet-card ${statusClass}" id="${cardId}" data-order-id="${escapeAttribute(String(order.order_id || ''))}">
			<strong>${escapeHtml(t('eetTitle', 'Fiskální potvrzení (EET)'))}</strong>
			${downloadAction}
			${isWaiting
				? `<div class="minimal-pos-eet-waiting" role="status" aria-live="polite"><span class="minimal-pos-spinner" aria-hidden="true"></span><span>${escapeHtml(t('eetWaiting', 'Čeká se na odeslání do EET…'))}</span></div>`
				: `<div class="minimal-pos-result-meta">${escapeHtml(order.eet_status_label || '')}</div>`}
			${notApplicableNote}
			${order.eet_pok && testBadge ? `<div>${testBadge}</div>` : ''}
			${errorLine}
			${purchaseAction}
			${warningsLine}
			<div class="minimal-pos-eet-actions">${downloadXmlAction}${sendAction}</div>
		</div>
	`;
}

/**
 * Poll `GET orders/{id}` until the EET status resolves (sent/error_permanent)
 * or the poll window elapses, re-rendering only the EET card in place. Used
 * on the checkout-complete screen, where the result may not be known yet
 * when the dialog first opens (see checkout submit handler below).
 */
/**
 * Poll an order until its queued EET submission has a result, then replace the
 * card in place. Starts fast and backs off (~2 minutes in total). Stops when the
 * card leaves the page or its dialog is closed - the submission itself keeps
 * running on the server either way.
 */
function pollEetStatus(initialOrder, cardId) {
	const orderId = initialOrder.order_id;
	const delays = [1500, 1500, 1500, 1500, 1500, 1500, 2000, 2000, 2000, 2000, 3000, 3000, 3000, 3000, 3000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000];
	let lastOrder = initialOrder;
	let step = 0;

	if (eetPollers[cardId]) {
		window.clearTimeout(eetPollers[cardId]);
	}

	const isCardVisible = function (card) {
		if (!card || !document.body.contains(card)) {
			return false;
		}

		const dialog = card.closest('dialog');
		return !dialog || dialog.open;
	};

	const tick = async function () {
		delete eetPollers[cardId];
		let card = document.getElementById(cardId);
		if (!isCardVisible(card)) {
			return;
		}

		try {
			const order = await get(`orders/${orderId}`);
			if (!order || !order.eet_enabled) {
				return;
			}
			lastOrder = order;
		} catch (error) {
			// Keep the last known state and try again on the next tick.
		}

		// The card may have been re-rendered or closed while the request ran.
		card = document.getElementById(cardId);
		if (!isCardVisible(card) || Number(card.dataset.orderId || orderId) !== Number(orderId)) {
			return;
		}

		if (!isEetAwaitingResult(lastOrder)) {
			card.outerHTML = renderEetCard(lastOrder, cardId);
			announce(lastOrder.eet_status_label || t('eetTitle', 'Fiskální potvrzení (EET)'));
			return;
		}

		step += 1;
		if (step >= delays.length) {
			// The server keeps working on it (and retries transient failures);
			// don't leave the cashier looking at an endless spinner.
			card.outerHTML = renderEetCard(Object.assign({}, lastOrder, {
				eet_status_label: t('eetBackgroundSubmission', 'Odeslání do EET pokračuje automaticky na pozadí.'),
			}), cardId, { pollExpired: true });
			return;
		}

		eetPollers[cardId] = window.setTimeout(tick, delays[step]);
	};

	eetPollers[cardId] = window.setTimeout(tick, delays[0]);
}

function renderOrderComplete(container, order) {
	const receiptAction = order && order.can_print_receipt && order.receipt_url
		? `<a href="${escapeAttribute(order.receipt_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary">${escapeHtml(t('printReceipt', 'Print receipt'))}</a>`
		: '';
	const invoiceAction = order && order.can_print_invoice && order.invoice_url
		? `<a href="${escapeAttribute(order.invoice_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary">${escapeHtml(t('printInvoice', 'Print invoice'))}</a>`
		: '';

	container.innerHTML = `
		<div class="minimal-pos-summary-card">
			<strong>${escapeHtml(t('orderLabel', 'Order #'))}${escapeHtml(order.order_number)}</strong>
			<div class="minimal-pos-result-meta">${escapeHtml(order.payment_method)}</div>
			${order.bank_reference ? `<div class="minimal-pos-result-meta">${escapeHtml(t('bankReference', 'Variabilní symbol'))}: ${escapeHtml(order.bank_reference)}</div>` : ''}
			<div>${order.total_html}</div>
		</div>
		${receiptAction || invoiceAction ? `<div class="minimal-pos-inline-form minimal-pos-inline-form-row-actions">${receiptAction}${invoiceAction}</div>` : ''}
		${renderEetCard(order, 'minimal-pos-eet-card-complete')}
		${renderInvoiceSendSection(order, t('sendInvoice', 'Send invoice'))}
	`;

	if (isEetAwaitingResult(order)) {
		pollEetStatus(order, 'minimal-pos-eet-card-complete');
	}
}

function getInvoiceEmail(order) {
	if (!order) {
		return '';
	}

	const customer = order.customer || null;

	return order.invoice_email
		|| order.billing_email
		|| (customer && customer.billing && customer.billing.email)
		|| (customer && customer.email)
		|| '';
}

function renderInvoiceSendSection(order, buttonLabel) {
	if (order && order.can_send_invoice) {
		return `
			<div class="minimal-pos-invoice-send">
				<p class="minimal-pos-muted minimal-pos-invoice-help">${escapeHtml(t('invoiceResendHelp', 'Send invoice'))}</p>
				<form class="minimal-pos-inline-form minimal-pos-inline-form-row-actions" data-action-form="send-invoice" data-order-id="${order.order_id}">
					<input type="email" name="email" value="${escapeAttribute(getInvoiceEmail(order))}" placeholder="${escapeHtml(t('invoiceEmail', 'Invoice email'))}" aria-label="${escapeHtml(t('invoiceEmail', 'Invoice email'))}" autocomplete="email">
					<button type="submit" class="minimal-pos-button">${escapeHtml(buttonLabel)}</button>
					<span class="minimal-pos-invoice-feedback" role="status" aria-live="polite" hidden></span>
				</form>
			</div>
		`;
	}

	if (!order || order.invoice_status === 'plugin_inactive' || order.invoice_status === 'sending_disabled') {
		return '';
	}

	const message = t('invoiceNotGenerated', 'The invoice has not been generated yet.');

	return `<p class="minimal-pos-invoice-unavailable" role="status">${escapeHtml(message)}</p>`;
}

function renderOrdersList(container, response) {
	const items = response && Array.isArray(response.items) ? response.items : [];

	if (!items.length) {
		container.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('noOrdersFound', 'No POS orders found.'))}</p>`;
		return;
	}

	container.innerHTML = `
		${items.map(function (order) {
			const isActive = state.activeOrder && Number(state.activeOrder.order_id) === Number(order.order_id);

			return `
				<div class="minimal-pos-order-row ${isActive ? 'is-active' : ''}">
					<div class="minimal-pos-order-row-head">
						<div>
							<strong>${escapeHtml(t('orderLabel', 'Order #'))}${escapeHtml(order.order_number)}</strong>
							<div class="minimal-pos-result-meta">${escapeHtml(order.customer_name || t('guestCustomer', 'Guest customer'))}</div>
							<div class="minimal-pos-result-meta">${escapeHtml(order.billing_email || '')}</div>
						</div>
						<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-order" data-order-id="${order.order_id}" aria-label="${escapeAttribute(sprintf(t('openOrderNumber', 'Open order %s'), order.order_number))}">${escapeHtml(t('openOrder', 'Open'))}</button>
					</div>
					<div class="minimal-pos-order-row-meta">
						<span>${escapeHtml(order.status_label)}</span>
						<span>${escapeHtml(order.date_created || '')}</span>
					</div>
					<div>${order.total_html || ''}</div>
				</div>
			`;
		}).join('')}
		${Number(response.total || 0) > items.length ? `
			<div class="minimal-pos-orders-more" data-orders-more>
				${ordersLoadingMore
					? `<span class="minimal-pos-orders-loading" role="status"><span class="minimal-pos-spinner" aria-hidden="true"></span>${escapeHtml(t('loading', 'Načítání…'))}</span>`
					: `<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="load-more-orders">${escapeHtml(t('loadMoreOrders', 'Load more orders'))}</button>`}
			</div>
		` : ''}
	`;

	observeOrdersMore(container);
}

function renderOrderDetail(container, order) {
	if (!container || !order) {
		return;
	}

	const receiptCard = order.can_print_receipt && order.receipt_url ? `
		<div class="minimal-pos-summary-card">
			<strong>${escapeHtml(t('receipt', 'Receipt'))}</strong>
			<div class="minimal-pos-inline-form minimal-pos-inline-form-row-actions">
				<a href="${escapeAttribute(order.receipt_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary">${escapeHtml(t('printReceipt', 'Print receipt'))}</a>
			</div>
		</div>
	` : '';
	const invoicePrintAction = order.can_print_invoice && order.invoice_url ? `
		<div class="minimal-pos-invoice-print">
			<strong>${escapeHtml(t('printInvoice', 'Print invoice'))}</strong>
			<a href="${escapeAttribute(order.invoice_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary">${escapeHtml(t('printInvoice', 'Print invoice'))}</a>
		</div>
	` : '';
	const invoiceCard = order && (order.can_send_invoice || order.can_print_invoice || order.invoice_status === 'not_generated') ? `
		<div class="minimal-pos-summary-card">
			<strong>${escapeHtml(t('invoice', 'Invoice'))}</strong>
			${renderInvoiceSendSection(order, t('sendInvoice', 'Send invoice'))}
			${invoicePrintAction}
		</div>
	` : '';

	container.innerHTML = `
		<div class="minimal-pos-summary-card">
			<div class="minimal-pos-order-detail-head">
				<div>
					<strong>${escapeHtml(t('orderLabel', 'Order #'))}${escapeHtml(order.order_number)}</strong>
					<div class="minimal-pos-result-meta">${escapeHtml(order.status_label || '')}</div>
				</div>
				<div>${order.total_html || ''}</div>
			</div>
			<div class="minimal-pos-order-summary-grid">
				<div>
					<span class="minimal-pos-result-meta">${escapeHtml(t('date', 'Date'))}</span>
					<div>${escapeHtml(order.date_created || '')}</div>
				</div>
				<div>
					<span class="minimal-pos-result-meta">${escapeHtml(t('paymentMethod', 'Payment method'))}</span>
					<div>${escapeHtml(order.payment_method || '')}</div>
				</div>
				${order.bank_reference ? `<div><span class="minimal-pos-result-meta">${escapeHtml(t('bankReference', 'Variabilní symbol'))}</span><div>${escapeHtml(order.bank_reference)}</div></div>` : ''}
				<div>
					<span class="minimal-pos-result-meta">${escapeHtml(t('refunded', 'Refunded'))}</span>
					<div>${order.refunded_total_html || ''}</div>
				</div>
				<div>
					<span class="minimal-pos-result-meta">${escapeHtml(t('remainingRefund', 'Remaining refundable amount'))}</span>
					<div>${order.remaining_refund_html || ''}</div>
				</div>
			</div>
		</div>
		<div class="minimal-pos-summary-card">
			<div class="minimal-pos-order-detail-head">
				<div>
					<strong>${escapeHtml(t('customerDetails', 'Customer details'))}</strong>
					<div class="minimal-pos-result-meta">${escapeHtml((order.customer && order.customer.display_name) || t('guestCustomer', 'Guest customer'))}</div>
				</div>
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="edit-order-customer" data-order-id="${order.order_id}">${escapeHtml(t('editCustomerDetails', 'Edit customer details'))}</button>
			</div>
			<div class="minimal-pos-order-customer-grid">
				<div>${escapeHtml((order.customer && order.customer.email) || '')}</div>
				<div>${escapeHtml((order.customer && order.customer.billing && order.customer.billing.phone) || '')}</div>
				<div>${escapeHtml(formatAddress(order.customer && order.customer.billing))}</div>
				<div>${escapeHtml(formatAddress(order.customer && order.customer.shipping))}</div>
			</div>
		</div>
		<div class="minimal-pos-summary-card">
			<div class="minimal-pos-order-items">
				<div class="minimal-pos-order-items-head"><span>${escapeHtml(t('items', 'Items'))}</span><span>${escapeHtml(t('vat', 'VAT'))}</span><span>${escapeHtml(t('total', 'Total'))}</span></div>
				${Array.isArray(order.line_items) && order.line_items.length ? order.line_items.map(function (item) {
					return `
						<div class="minimal-pos-order-item">
							<div>
								<strong>${escapeHtml(item.name)}</strong>
								${item.meta_summary ? `<div class="minimal-pos-result-meta">${item.meta_summary}</div>` : ''}
								<span class="minimal-pos-order-item-quantity">${escapeHtml(item.quantity || '—')}×</span>
							</div>
							<div class="minimal-pos-order-item-tax">${item.display_tax_html || item.tax_html || ''}</div>
							<div class="minimal-pos-order-item-total">${item.display_total_html || item.total_including_tax_html || item.total_html || ''}</div>
						</div>
					`;
				}).join('') : `<p class="minimal-pos-muted">${escapeHtml(t('noOrdersFound', 'No POS orders found.'))}</p>`}
				${(order.coupon_lines || []).map(function (coupon) {
					return `
						<div class="minimal-pos-order-item">
							<div><strong>${escapeHtml(coupon.name)}</strong></div>
							<div class="minimal-pos-order-item-tax">${coupon.tax_html || ''}</div>
							<div class="minimal-pos-order-item-total">${coupon.total_including_tax_html || ''}</div>
						</div>
					`;
				}).join('')}
			</div>
		</div>
		${receiptCard}
		${invoiceCard}
		${renderEetCard(order, 'minimal-pos-eet-card-detail')}
		${order.can_cancel ? `
			<div class="minimal-pos-summary-card minimal-pos-order-cancel-card">
				<strong>${escapeHtml(t('orderActions', 'Order actions'))}</strong>
				<div class="minimal-pos-order-detail-actions"><button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="cancel-order" data-order-id="${order.order_id}">${escapeHtml(t('cancelOrder', 'Cancel order'))}</button></div>
			</div>
		` : ''}
		${order.can_refund ? `
			<div class="minimal-pos-summary-card minimal-pos-refund-card">
				<div class="minimal-pos-refund-intro">
					<div><strong>${escapeHtml(t('refundOrder', 'Refund part of order'))}</strong><p class="minimal-pos-muted">${escapeHtml(t('refundEditorHelp', 'Choose products and quantities to refund.'))}</p></div>
					<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="toggle-refund-editor" aria-expanded="false" aria-controls="minimal-pos-refund-editor-${order.order_id}">${escapeHtml(t('openRefundEditor', 'Create refund'))}</button>
				</div>
				<form class="minimal-pos-stacked-form minimal-pos-refund-editor" id="minimal-pos-refund-editor-${order.order_id}" data-refund-editor data-action-form="refund-order" data-order-id="${order.order_id}" hidden>
					<p class="minimal-pos-refund-help">${escapeHtml(t('refundQuantitiesHelp', 'Enter the quantities and refund amounts including VAT. Amounts are calculated from the selected quantity and can be adjusted.'))}</p>
					<div class="minimal-pos-refund-table-wrap"><table class="minimal-pos-refund-table"><thead><tr><th scope="col">${escapeHtml(t('items', 'Items'))}</th><th scope="col">${escapeHtml(t('refundQuantity', 'Refund quantity'))}</th><th scope="col">${escapeHtml(t('refundAmountIncludingTax', 'Refund amount (incl. VAT)'))}</th><th scope="col">${escapeHtml(t('vat', 'VAT'))}</th></tr></thead><tbody>${(order.line_items || []).filter(item => item.type === 'product' ? item.refundable_quantity > 0 : Number(item.refundable_amount || 0) + Number(item.refundable_tax || 0) > 0).map(item => `
						<tr data-refund-line-id="${escapeHtml(String(item.item_id))}" data-refund-net="${escapeHtml(String(item.refundable_amount || 0))}" data-refund-tax="${escapeHtml(String(item.refundable_tax || 0))}"><th scope="row"><strong>${escapeHtml(item.name)}</strong><span>${escapeHtml(item.type === 'product' ? sprintf(t('availableToRefund', '%s pcs.'), item.refundable_quantity) : refundItemTypeLabel(item.type))}</span><span class="minimal-pos-refund-line-total">${escapeHtml(t('total', 'Total'))}: ${item.total_including_tax_html || item.total_html || ''}</span></th>
						<td>${item.type === 'product' ? `<input aria-label="${escapeAttribute(`${item.name} — ${t('refundQuantity', 'Refund quantity')}`)}" type="number" min="0" max="${escapeHtml(String(item.refundable_quantity))}" step="1" value="0" data-refund-quantity="${escapeHtml(String(item.item_id))}" data-refundable-amount="${escapeHtml(String(item.refundable_amount || 0))}" data-refundable-tax="${escapeHtml(String(item.refundable_tax || 0))}" required>` : '<span class="minimal-pos-refund-no-quantity">—</span>'}</td>
						<td><input aria-label="${escapeAttribute(`${item.name} — ${t('refundAmountIncludingTax', 'Refund amount (incl. VAT)')}`)}" type="number" min="0" max="${escapeHtml(String(roundCurrencyAmount(Number(item.refundable_amount || 0) + Number(item.refundable_tax || 0))))}" step="0.01" value="0" data-refund-amount-id="${escapeHtml(String(item.item_id))}" required></td>
						<td><output class="minimal-pos-refund-tax" data-refund-tax-id="${escapeHtml(String(item.item_id))}">0</output></td></tr>
					`).join('')}</tbody></table></div>
					<label class="minimal-pos-refund-reason"><span>${escapeHtml(t('refundReason', 'Refund reason'))}</span><input type="text" name="reason" value=""></label>
					<label class="minimal-pos-refund-restock"><input type="checkbox" name="restock_items" checked> <span>${escapeHtml(t('restockRefundedItems', 'Restock returned items'))}</span></label>
					<div class="minimal-pos-refund-submit"><button type="submit" class="minimal-pos-button">${escapeHtml(t('refundOrder', 'Refund part of order'))}</button></div>
				</form>
			</div>
		` : ''}
	`;

	if (isEetAwaitingResult(order)) {
		pollEetStatus(order, 'minimal-pos-eet-card-detail');
	}
}

function roundCurrencyAmount(value) {
	return Math.round((Number(value) || 0) * 100) / 100;
}

function refundItemTypeLabel(type) {
	if (type === 'fee') {
		return t('fee', 'Fee');
	}
	if (type === 'shipping') {
		return t('shipping', 'Shipping');
	}
	return '';
}

function formatAddress(address) {
	if (!address) {
		return '';
	}

	return [
		address.company || '',
		[address.first_name || '', address.last_name || ''].join(' ').trim(),
		address.address_1 || '',
		address.address_2 || '',
		[address.postcode || '', address.city || ''].join(' ').trim(),
		address.state || '',
		address.country || '',
	].filter(Boolean).join(', ');
}

function sprintf(template) {
	const args = Array.prototype.slice.call(arguments, 1);
	let index = 0;

	return String(template).replace(/%s/g, function () {
		const value = typeof args[index] !== 'undefined' ? args[index] : '';
		index += 1;
		return value;
	});
}
