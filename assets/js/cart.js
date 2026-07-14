function moneyHtml(value) {
	return value || '';
}

export function renderCart(container, cart) {
	const itemsEl = container.querySelector('#minimal-pos-cart-items');
	const totalsEl = container.querySelector('#minimal-pos-cart-totals');
	const countEl = container.querySelector('#minimal-pos-cart-count');

	countEl.textContent = String(cart.items.length);

	if (!cart.items.length) {
		itemsEl.innerHTML = '<p class="minimal-pos-muted">Cart is empty.</p>';
	} else {
		itemsEl.innerHTML = cart.items.map((item) => `
			<div class="minimal-pos-cart-item" data-cart-item-key="${item.key}">
				<div class="minimal-pos-cart-item-header">
					<div>
						<strong>${escapeHtml(item.title)}</strong>
						${item.variation_id ? `<div class="minimal-pos-result-meta">${escapeHtml(renderVariation(item.variation))}</div>` : ''}
					</div>
					<button type="button" class="minimal-pos-icon-button" data-action="remove-cart-item" aria-label="Remove item">×</button>
				</div>
				<div class="minimal-pos-cart-line">
					<div class="minimal-pos-row quantity-controls">
						<button type="button" class="minimal-pos-icon-button" data-action="decrease-qty">-</button>
						<span>${item.quantity}</span>
						<button type="button" class="minimal-pos-icon-button" data-action="increase-qty">+</button>
					</div>
					<div>${moneyHtml(item.line_total_html)}</div>
				</div>
			</div>
		`).join('');
	}

	const feeRows = cart.fees.map((fee) => `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(fee.name)}</span>
			<button type="button" class="minimal-pos-icon-button" data-action="remove-fee" data-fee-id="${fee.id}" aria-label="${escapeHtml(fee.type === 'discount' ? 'Remove discount' : 'Remove fee')}">×</button>
		</div>
	`).join('');
	const shippingRows = cart.shipping_lines.map((line) => `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(line.method_title)}</span>
			<button type="button" class="minimal-pos-icon-button" data-action="remove-shipping" data-shipping-id="${line.id}" aria-label="Remove shipping">×</button>
		</div>
	`).join('');
	const couponRows = cart.coupons.map((coupon) => `
		<div class="minimal-pos-totals-row">
			<span>${escapeHtml(coupon)}</span>
			<button type="button" class="minimal-pos-icon-button" data-action="remove-coupon" data-coupon="${coupon}" aria-label="Remove coupon">×</button>
		</div>
	`).join('');
	const taxRows = (cart.totals.tax_lines || []).map((taxLine) => `
		<div class="minimal-pos-totals-row">
			<span>VAT: ${escapeHtml(taxLine.label || '')}</span>
			<strong>${moneyHtml(taxLine.amount_html)}</strong>
		</div>
	`).join('');
	const fallbackTaxRow = !taxRows && cart.totals.tax_total_html ? `
		<div class="minimal-pos-totals-row">
			<span>VAT</span>
			<strong>${moneyHtml(cart.totals.tax_total_html)}</strong>
		</div>
	` : '';

	totalsEl.innerHTML = `
		${couponRows}
		${feeRows}
		${shippingRows}
		<div class="minimal-pos-totals-row"><span>Subtotal incl. VAT</span><strong>${moneyHtml(cart.totals.subtotal_html)}</strong></div>
		<div class="minimal-pos-totals-row"><span>Subtotal excl. VAT</span><strong>${moneyHtml(cart.totals.subtotal_ex_tax_html)}</strong></div>
		${taxRows || fallbackTaxRow}
		<div class="minimal-pos-totals-row"><span>Total</span><strong>${moneyHtml(cart.totals.total_html)}</strong></div>
	`;
}

function renderVariation(variation) {
	return Object.entries(variation || {})
		.map(([key, value]) => `${key}: ${value}`)
		.join(', ');
}

function escapeHtml(value) {
	return String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&#039;');
}
