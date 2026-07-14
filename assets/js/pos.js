const state = {
	cart: null,
	config: null,
	products: [],
	productPage: 0,
	productHasMore: false,
	productLoading: false,
	productQueryKey: '',
	productRequestId: 0,
	productObserver: null,
	orders: null,
	activeOrder: null,
	selectedCustomer: null,
	activeProduct: null,
	lastOrder: null,
	pendingStockConfirmation: null,
};

const els = {
	filters: document.getElementById('minimal-pos-filters'),
	products: document.getElementById('minimal-pos-products'),
	productCount: document.getElementById('minimal-pos-product-count'),
	productStatus: document.getElementById('minimal-pos-products-status'),
	openSettings: document.getElementById('minimal-pos-open-settings'),
	settingsDialog: document.getElementById('minimal-pos-settings-dialog'),
	settingsCurrency: document.getElementById('minimal-pos-settings-currency'),
	settingsLanguage: document.getElementById('minimal-pos-settings-language'),
	cartPanel: document.querySelector('.minimal-pos-cart'),
	productDialog: document.getElementById('minimal-pos-product-dialog'),
	productDetail: document.getElementById('minimal-pos-product-detail'),
	openOrders: document.getElementById('minimal-pos-open-orders'),
	ordersDialog: document.getElementById('minimal-pos-orders-dialog'),
	ordersFilterForm: document.getElementById('minimal-pos-orders-filter-form'),
	ordersList: document.getElementById('minimal-pos-orders-list'),
	orderDetail: document.getElementById('minimal-pos-order-detail'),
	checkoutDialog: document.getElementById('minimal-pos-checkout-dialog'),
	checkoutForm: document.getElementById('minimal-pos-checkout-form'),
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
	search: document.getElementById('minimal-pos-search'),
};

let searchTimer = 0;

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

boot().catch(showError);

async function boot() {
	await loadConfig();
	await Promise.all([loadCart(), loadProducts()]);
	bindEvents();
}

function bindEvents() {
	if (els.filters) {
		els.filters.addEventListener('change', debounceLoadProducts);
	}
	if (els.search) {
		els.search.addEventListener('input', debounceLoadProducts);
	}
	setupProductPaginationObserver();
	window.addEventListener('scroll', handleProductScroll, { passive: true });
	window.requestAnimationFrame(handleProductScroll);

	if (els.openSettings && els.settingsDialog) {
		els.openSettings.addEventListener('click', () => {
			syncSettingsControls();
			els.settingsDialog.showModal();
		});
	}

	if (els.settingsCurrency) {
		els.settingsCurrency.addEventListener('change', async (event) => {
			await post('currency', { currency: event.target.value });
			await Promise.all([loadProducts(), loadCart()]);
		});
	}

	if (els.settingsLanguage) {
		els.settingsLanguage.addEventListener('change', async (event) => {
			document.cookie = `minimal_pos_locale=${encodeURIComponent(event.target.value)}; path=/; max-age=31536000; SameSite=Lax`;
			window.location.reload();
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
				dialog.close();
			}
			return;
		}

		if (button.dataset.action === 'close-stock-confirm') {
			closeStockConfirmDialog();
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
			els.customerFormDialog.showModal();
			return;
		}

		if (button.dataset.action === 'open-customer-search') {
			els.customerSearchDialog.showModal();
			return;
		}

		if (button.dataset.action === 'open-customer-form') {
			resetCustomerFormContext();
			fillCustomerForm(els.customerForm, null);
			els.customerFormDialog.showModal();
			return;
		}

		if (button.dataset.action === 'select-customer') {
			const card = button.closest('[data-customer-id]');
			await selectCustomer(Number(card.dataset.customerId));
			els.customerSearchDialog.close();
			return;
		}

		if (button.dataset.action === 'open-order') {
			await openOrderDetail(Number(button.dataset.orderId));
			return;
		}

		if (button.dataset.action === 'edit-order-customer') {
			await openOrderCustomerEditor(Number(button.dataset.orderId));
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
		} catch (error) {
			showError(error);
		}
	});

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-open-checkout')) {
		els.cartPanel.querySelector('#minimal-pos-open-checkout').addEventListener('click', () => {
			if (!state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length) {
				return;
			}

			els.checkoutDialog.showModal();
		});
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-coupon-form')) {
		els.cartPanel.querySelector('#minimal-pos-coupon-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/coupons', { code: form.code.value });
			form.reset();
			await loadCart();
		});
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
			await loadCart();
		});
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-discount-form')) {
		els.cartPanel.querySelector('#minimal-pos-discount-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/fees', {
				name: form.name.value,
				amount: form.amount.value,
				type: 'discount',
				amount_type: form.amount_type.value
			});
			form.reset();
			await loadCart();
		});
	}

	if (els.cartPanel && els.cartPanel.querySelector('#minimal-pos-shipping-form')) {
		els.cartPanel.querySelector('#minimal-pos-shipping-form').addEventListener('submit', async (event) => {
			event.preventDefault();
			const form = event.currentTarget;
			await post('cart/shipping', { method_title: form.method_title.value, amount: form.amount.value });
			form.reset();
			await loadCart();
		});
	}

	if (els.checkoutForm) {
		els.checkoutForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			if (!state.cart || !Array.isArray(state.cart.items) || !state.cart.items.length) {
				return;
			}

			const formData = new FormData(els.checkoutForm);
			const payload = {
				customer_id: state.selectedCustomer && state.selectedCustomer.id ? state.selectedCustomer.id : 0,
				payment_method: formData.get('payment_method'),
				order_note: formData.get('order_note'),
				manual_receipt_email: formData.get('manual_receipt_email'),
				send_receipt: formData.get('send_receipt') ? 1 : 0,
			};
			const order = await post('checkout', payload);
			state.lastOrder = order;
			els.checkoutDialog.close();
			renderOrderComplete(els.orderContent, order);
			els.orderDialog.showModal();
			await Promise.all([loadCart(), loadProducts()]);
		});
	}

	if (els.openOrders) {
		els.openOrders.addEventListener('click', async () => {
			els.ordersDialog.showModal();
			await loadOrders();
		});
	}

	if (els.ordersFilterForm) {
		els.ordersFilterForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			await loadOrders();
		});

		els.ordersFilterForm.addEventListener('input', debounceLoadOrders);
		els.ordersFilterForm.addEventListener('change', debounceLoadOrders);
	}

	if (els.customerSearchForm) {
		els.customerSearchForm.addEventListener('submit', async (event) => {
			event.preventDefault();
			const term = new FormData(els.customerSearchForm).get('search') || '';
			const results = await get(`customers?search=${encodeURIComponent(term)}`);
			renderCustomerResults(els.customerResults, results.items);
		});
	}

	if (document.getElementById('minimal-pos-choose-customer')) {
		document.getElementById('minimal-pos-choose-customer').addEventListener('click', () => {
			els.customerSearchDialog.showModal();
		});
	}

	if (document.getElementById('minimal-pos-new-customer')) {
		document.getElementById('minimal-pos-new-customer').addEventListener('click', () => {
			resetCustomerFormContext();
			fillCustomerForm(els.customerForm, null);
			els.customerFormDialog.showModal();
		});
	}

	if (els.customerForm) {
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
				els.customerFormDialog.close();
				announce(t('orderUpdated', 'Order updated.'));
				return;
			}

			const customerId = els.customerForm.querySelector('[name="customer_id"]').value;
			const customer = customerId ? await patch(`customers/${customerId}`, payload) : await post('customers', payload);
			await selectCustomer(customer.id);
			resetCustomerFormContext();
			els.customerFormDialog.close();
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
			announce(t('invoiceSent', 'Invoice sent.'));
		});
	}

	if (els.orderDetail) {
		els.orderDetail.addEventListener('submit', async (event) => {
			if (event.target.dataset.actionForm === 'send-invoice') {
				event.preventDefault();
				const form = event.target;
				const result = await post(`orders/${form.dataset.orderId}/send-receipt`, { email: form.email.value });
				await openOrderDetail(Number(form.dataset.orderId));
				announce(result && result.sent ? t('invoiceSent', 'Invoice sent.') : t('requestFailed', 'Request failed.'));
				return;
			}

			if (event.target.dataset.actionForm === 'refund-order') {
				event.preventDefault();
				const form = event.target;
				const order = await post(`orders/${form.dataset.orderId}/refund`, {
					amount: form.amount.value,
					reason: form.reason.value,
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
				if (pending.mode === 'add') {
					const payload = Object.assign({}, pending.payload || {}, {
						quantity,
						allow_overstock: 1,
					});
					await post('cart/items', payload);
					if (pending.closeProductDialogOnSuccess && els.productDialog && els.productDialog.open) {
						els.productDialog.close();
					}
				} else {
					await patch(`cart/items/${pending.cartItemKey}`, {
						quantity,
						allow_overstock: 1,
					});
				}
				closeStockConfirmDialog();
				await loadCart();
			} catch (error) {
				showError(error);
			}
		});
	}
}

async function loadConfig() {
	state.config = await get('config');
	populateOrderStatusFilter(state.config.order_statuses || []);
}

async function loadProducts() {
	return loadProductsPage({ append: false });
}

async function loadCart() {
	state.cart = await get('cart');
	state.selectedCustomer = state.cart.selected_customer || null;
	renderCart(els.cartPanel, state.cart);
	renderSelectedCustomer(els.selectedCustomer, state.selectedCustomer);
	renderSelectedCustomer(els.checkoutCustomer, state.selectedCustomer);
}

async function loadOrders() {
	if (!els.ordersList || !els.ordersFilterForm) {
		return;
	}

	const formData = new FormData(els.ordersFilterForm);
	const params = new URLSearchParams({
		search: String(formData.get('search') || ''),
		status: String(formData.get('status') || ''),
	});

	state.orders = await get(`orders?${params.toString()}`);
	populateOrderStatusFilter(state.orders.status_list || []);
	renderOrdersList(els.ordersList, state.orders);

	if (state.activeOrder && state.activeOrder.order_id) {
		const match = state.orders.items.find((item) => Number(item.order_id) === Number(state.activeOrder.order_id));
		if (match) {
			await openOrderDetail(Number(state.activeOrder.order_id));
			return;
		}
	}

	state.activeOrder = null;
	if (els.orderDetail) {
		els.orderDetail.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('selectOrderPrompt', 'Select a POS order to view and manage it.'))}</p>`;
	}
}

async function addProduct(productId) {
	const product = Array.isArray(state.config && state.config.lastProducts)
		? state.config.lastProducts.find(function (item) { return Number(item.id) === Number(productId); })
		: null;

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
			await loadCart();
			announce(t('cartUpdated', 'Cart updated.'));
			return;
		}

		await openProductDetail(productId);
		return;
	}

	const added = await confirmableAddToCart({ product_id: productId, quantity: 1 });
	if (!added) {
		return;
	}
	await loadCart();
	announce(t('cartUpdated', 'Cart updated.'));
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
		await loadCart();
		announce(t('cartUpdated', 'Cart updated.'));
		return;
	}

	state.activeProduct = product;
	els.productDetail.innerHTML = renderProductDetail(product);
	els.productDialog.showModal();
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
				await loadCart();
			} catch (error) {
				showError(error);
			}
		});
	}
}

async function selectCustomer(customerId) {
	await post('cart/customer', { customer_id: customerId });
	await loadCart();
	announce(t('customerSelected', 'Customer selected.'));
}

async function openOrderDetail(orderId) {
	const order = await get(`orders/${orderId}`);
	state.activeOrder = order;
	if (state.orders) {
		renderOrdersList(els.ordersList, state.orders);
	}
	renderOrderDetail(els.orderDetail, order);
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
	els.customerFormDialog.showModal();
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

function resetCustomerFormContext() {
	setCustomerFormContext('customer', '');

	if (els.customerFormTitle) {
		els.customerFormTitle.textContent = t('customerFormTitle', 'Customer');
	}
}

function renderProductDetail(product) {
	const variationOptions = (product.variations || []).map((variation) => `
		<label>
			<input type="radio" name="variation_id" value="${variation.id}" ${variation.has_price ? '' : 'disabled'}>
			<span>${escapeHtml(renderVariationLabel(variation))}</span>
			${renderStockMeta(variation)}
			<strong>${variation.price_html}</strong>
		</label>
	`).join('');

	return `
		<div class="minimal-pos-detail-layout">
			<img src="${product.image.url}" alt="${product.image.alt || ''}">
			<div>
				<h3>${escapeHtml(product.title)}</h3>
				<p class="minimal-pos-price">${product.price_html}</p>
				${renderStockMeta(product)}
				<p>${escapeHtml(product.description || '')}</p>
				<form class="minimal-pos-stacked-form">
					${product.variations && product.variations.length ? `<div class="minimal-pos-detail-variations">${variationOptions}</div>` : ''}
					<div data-role="location-field"></div>
					<label>
						<span>${escapeHtml(t('quantity', 'Quantity'))}</span>
						<input type="number" name="quantity" min="1" value="1">
					</label>
					<button type="submit" class="minimal-pos-button" ${product.has_price || (product.variations && product.variations.length) ? '' : 'disabled'}>${escapeHtml(t('addToCart', 'Add to cart'))}</button>
				</form>
			</div>
		</div>
	`;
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

	if (state.productLoading) {
		return;
	}

	if (append && (!state.productHasMore || state.productQueryKey !== queryKey)) {
		return;
	}

	state.productLoading = true;
	updateProductStatus();

	const requestId = ++state.productRequestId;
	try {
		const params = new URLSearchParams({
			...filters,
			page: String(nextPage),
		});
		const response = await get(`products?${params.toString()}`);

		if (requestId !== state.productRequestId) {
			return;
		}

		const newItems = Array.isArray(response.items) ? response.items : [];
		state.products = append ? state.products.concat(newItems) : newItems;
		state.productPage = Number(response.page || nextPage);
		state.productHasMore = !!response.has_more;
		state.productQueryKey = queryKey;
		state.config = state.config || {};
		state.config.lastProducts = state.products;
		renderProducts(els.products, state.products);
		els.productCount.textContent = String(state.products.length);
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

	if (state.productLoading && state.productPage > 0) {
		els.productStatus.textContent = t('loading', 'Loading…');
		return;
	}

	els.productStatus.textContent = '';
}

function debounceLoadOrders() {
	window.clearTimeout(searchTimer);
	searchTimer = window.setTimeout(() => {
		loadOrders().catch(showError);
	}, 180);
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

function showError(error) {
	announce(error.message || t('somethingWentWrong', 'Something went wrong.'));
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

	const data = await response.json().catch(function () {
		return {};
	});

	if (!response.ok) {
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

	try {
		await post('cart/items', payload);
		if (dialogOptions.closeProductDialogOnSuccess && els.productDialog && els.productDialog.open) {
			els.productDialog.close();
		}
		return true;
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
		els.stockConfirmDialog.showModal();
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

	if (els.stockConfirmDialog && els.stockConfirmDialog.open) {
		els.stockConfirmDialog.close();
	}
}

function formatQuantityValue(quantity) {
	const value = Number(quantity || 0);

	if (!Number.isFinite(value)) {
		return String(quantity || '');
	}

	return Number.isInteger(value) ? String(value) : String(value);
}

function announce(message) {
	const region = document.getElementById('minimal-pos-live-region');
	if (!region) {
		return;
	}

	region.textContent = '';
	window.setTimeout(function () {
		region.textContent = message;
	}, 20);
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

function syncSettingsControls() {
	if (els.settingsCurrency && state.cart && state.cart.currency) {
		els.settingsCurrency.value = state.cart.currency;
	}
}

function renderProducts(container, items) {
	container.innerHTML = items.map(function (product) {
		const needsChoice = product.is_variable || productNeedsLocationChoice(product);
		const actionDisabled = !product.has_price;

		return `
		<article class="minimal-pos-product-card" data-product-id="${product.id}" data-product-type="${product.type}">
			<div class="minimal-pos-product-image-wrap">
				<img src="${product.image.url}" alt="${product.image.alt || ''}" class="minimal-pos-product-image">
			</div>
			<div class="minimal-pos-product-meta">
				<h3>${escapeHtml(product.title)}</h3>
				<p class="minimal-pos-price">${product.price_html}</p>
				${renderStockMeta(product)}
				<div class="minimal-pos-product-actions">
					${needsChoice ? `<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-product" ${actionDisabled ? 'disabled' : ''}>${escapeHtml(t('chooseOptions', 'Choose options'))}</button>` : `<button type="button" class="minimal-pos-button" data-action="add-product" ${actionDisabled ? 'disabled' : ''}>${escapeHtml(t('add', 'Add'))}</button>`}
				</div>
			</div>
		</article>
	`;
	}).join('');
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

function renderStockMeta(item) {
	if (!item || (!item.is_in_stock && !item.stock_locations?.length)) {
		return `<p class="minimal-pos-result-meta">${escapeHtml(t('outOfStock', 'Out of stock'))}</p>`;
	}

	const parts = [];

	if (item.stock_quantity !== null && item.stock_quantity !== undefined && item.stock_quantity !== '') {
		parts.push(`${t('availableStock', 'Available stock')}: ${formatStockQuantity(item.stock_quantity)}`);
	}

	if (Array.isArray(item.stock_locations) && item.stock_locations.length) {
		parts.push(`${t('stockAtLocations', 'Stock by location')}: ${item.stock_locations.map(function (location) {
			return `${location.name} (${formatStockQuantity(location.quantity)})`;
		}).join(', ')}`);
	}

	if (!parts.length) {
		return '';
	}

	return `<p class="minimal-pos-result-meta">${escapeHtml(parts.join(' • '))}</p>`;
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
	const createOrderButton = document.getElementById('minimal-pos-create-order');
	const canReachCheckout = Array.isArray(cart.items) && cart.items.length > 0;

	countEl.textContent = String(cart.items.length);
	if (checkoutButton) {
		checkoutButton.disabled = !canReachCheckout;
	}
	if (createOrderButton) {
		createOrderButton.disabled = !canReachCheckout;
	}

	if (!cart.items.length) {
		itemsEl.innerHTML = `<p class="minimal-pos-muted">${escapeHtml(t('cartEmpty', 'Cart is empty.'))}</p>`;
	} else {
		itemsEl.innerHTML = cart.items.map(function (item) {
			return `
			<div class="minimal-pos-cart-item" data-cart-item-key="${item.key}">
					<div class="minimal-pos-cart-item-header">
						<div>
							<strong>${escapeHtml(item.title)}</strong>
							${item.variation_id ? `<div class="minimal-pos-result-meta">${escapeHtml(item.variation_summary || renderVariation(item.variation))}</div>` : ''}
							${item.location_name ? `<div class="minimal-pos-result-meta">${escapeHtml(t('stockLocation', 'Stock location'))}: ${escapeHtml(item.location_name)}</div>` : ''}
						</div>
						<button type="button" class="minimal-pos-icon-button" data-action="remove-cart-item" aria-label="${escapeHtml(t('removeItem', 'Remove item'))}">×</button>
					</div>
				<div class="minimal-pos-cart-line">
					<div class="minimal-pos-row quantity-controls">
						<button type="button" class="minimal-pos-icon-button" data-action="decrease-qty">-</button>
						<span>${item.quantity}</span>
						<button type="button" class="minimal-pos-icon-button" data-action="increase-qty">+</button>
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
			<button type="button" class="minimal-pos-icon-button" data-action="remove-coupon" data-coupon="${coupon}" aria-label="${escapeHtml(t('removeCoupon', 'Remove coupon'))}">×</button>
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
				<p class="minimal-pos-muted">${escapeHtml(t('noCustomerSelected', 'No customer selected.'))}</p>
				${emptyActions}
			</div>
		`;
		return;
	}

	const showInlineEdit = container.id === 'minimal-pos-checkout-customer';
	const showCartActions = container.id === 'minimal-pos-selected-customer';
	const inlineEditButton = showInlineEdit ? `
		<button type="button" class="minimal-pos-button minimal-pos-button-secondary minimal-pos-inline-edit" id="minimal-pos-edit-customer-inline">
			<span class="minimal-pos-inline-edit-icon">&#9998;</span>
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
			<strong>${escapeHtml(customer.display_name || customer.email || t('customer', 'Customer'))}</strong>
			<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
			<div class="minimal-pos-result-meta">${escapeHtml((customer.billing && customer.billing.phone) || '')}</div>
			${cartActions}
		</div>
	`;
}

function renderCustomerResults(container, customers) {
	container.innerHTML = customers.map(function (customer) {
		return `
		<div class="minimal-pos-customer-result" data-customer-id="${customer.id}">
			<div class="minimal-pos-customer-result-head">
				<div>
					<strong>${escapeHtml(customer.display_name || customer.email || t('customer', 'Customer'))}</strong>
					<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
					<div class="minimal-pos-result-meta">${escapeHtml((customer.billing && customer.billing.phone) || '')}</div>
				</div>
				<button type="button" class="minimal-pos-button" data-action="select-customer">${escapeHtml(t('select', 'Select'))}</button>
			</div>
		</div>
	`;
	}).join('');
}

function fillCustomerForm(form, customer) {
	form.reset();
	form.querySelector('[name="customer_id"]').value = customer && customer.id ? customer.id : '';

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
		if (input) {
			input.value = entry[1];
		}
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

function renderOrderComplete(container, order) {
	const receiptAction = order && order.can_print_receipt && order.receipt_url
		? `<a href="${escapeAttribute(order.receipt_url)}" target="_blank" rel="noopener" class="minimal-pos-button minimal-pos-button-secondary">${escapeHtml(t('printReceipt', 'Print receipt'))}</a>`
		: '';

	container.innerHTML = `
		<div class="minimal-pos-summary-card">
			<strong>${escapeHtml(t('orderLabel', 'Order #'))}${escapeHtml(order.order_number)}</strong>
			<div class="minimal-pos-result-meta">${escapeHtml(order.payment_method)}</div>
			<div>${order.total_html}</div>
		</div>
		${receiptAction ? `<div class="minimal-pos-inline-form minimal-pos-inline-form-row-actions">${receiptAction}</div>` : ''}
		<p class="minimal-pos-muted">${escapeHtml(getInvoiceNotice(order))}</p>
		<form class="minimal-pos-inline-form minimal-pos-inline-form-row-actions" data-action-form="send-invoice" data-order-id="${order.order_id}">
			<input type="email" name="email" value="" placeholder="${escapeHtml(t('invoiceEmail', 'Invoice email'))}">
			<button type="submit" class="minimal-pos-button">${escapeHtml(t('sendInvoice', 'Send invoice'))}</button>
		</form>
	`;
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
						<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-order" data-order-id="${order.order_id}">${escapeHtml(t('openOrder', 'Open'))}</button>
					</div>
					<div class="minimal-pos-order-row-meta">
						<span>${escapeHtml(order.status_label)}</span>
						<span>${escapeHtml(order.date_created || '')}</span>
					</div>
					<div>${order.total_html || ''}</div>
				</div>
			`;
		}).join('')}
	`;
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
			<strong>${escapeHtml(t('items', 'Items'))}</strong>
			<div class="minimal-pos-order-items">
				${Array.isArray(order.line_items) && order.line_items.length ? order.line_items.map(function (item) {
					return `
						<div class="minimal-pos-order-item">
							<div>
								<strong>${escapeHtml(item.name)}</strong>
								${item.meta_summary ? `<div class="minimal-pos-result-meta">${item.meta_summary}</div>` : ''}
							</div>
							<div class="minimal-pos-order-item-total">
								<span>${escapeHtml(item.quantity)}</span>
								<span>${item.total_html || ''}</span>
							</div>
						</div>
					`;
				}).join('') : `<p class="minimal-pos-muted">${escapeHtml(t('noOrdersFound', 'No POS orders found.'))}</p>`}
			</div>
		</div>
		${receiptCard}
		<div class="minimal-pos-summary-card">
			<strong>${escapeHtml(t('sendInvoice', 'Send invoice'))}</strong>
			<p class="minimal-pos-muted">${escapeHtml(t('invoiceResendHelp', 'Use the field below to send or resend the invoice for this POS order.'))}</p>
			<form class="minimal-pos-inline-form minimal-pos-inline-form-row-actions" data-action-form="send-invoice" data-order-id="${order.order_id}">
				<input type="email" name="email" value="" placeholder="${escapeHtml(t('invoiceEmail', 'Invoice email'))}">
				<button type="submit" class="minimal-pos-button">${escapeHtml(t('resendInvoice', 'Resend invoice'))}</button>
			</form>
		</div>
		<div class="minimal-pos-summary-card">
			<div class="minimal-pos-order-detail-actions">
				${order.can_cancel ? `<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="cancel-order" data-order-id="${order.order_id}">${escapeHtml(t('cancelOrder', 'Cancel order'))}</button>` : ''}
			</div>
			${order.can_refund ? `
				<form class="minimal-pos-stacked-form" data-action-form="refund-order" data-order-id="${order.order_id}">
					<div class="minimal-pos-inline-form-row">
						<input type="number" step="0.01" min="0" max="${escapeHtml(String(order.remaining_refund_amount || ''))}" name="amount" placeholder="${escapeHtml(t('refundAmount', 'Refund amount'))}">
						<button type="submit" class="minimal-pos-button">${escapeHtml(t('refundOrder', 'Refund order'))}</button>
					</div>
					<label>
						<span>${escapeHtml(t('refundReason', 'Refund reason'))}</span>
						<input type="text" name="reason" value="">
					</label>
				</form>
			` : ''}
		</div>
	`;
}

function getInvoiceNotice(order) {
	if (order && order.invoice_sent && order.invoice_email) {
		return sprintf(
			t('invoiceAlreadySent', 'Invoice was sent automatically to %s. Use the field below to send it again.'),
			order.invoice_email
		);
	}

	return t('invoiceNotSent', 'Invoice was not sent automatically. Use the field below to send it now or resend it later.');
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
