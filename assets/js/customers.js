export function renderSelectedCustomer(container, customer) {
	if (!container) {
		return;
	}

	if (!customer) {
		container.innerHTML = '<p class="minimal-pos-muted">No customer selected.</p>';
		return;
	}

	container.innerHTML = `
		<div class="minimal-pos-selected-card">
			<strong>${escapeHtml(customer.display_name || customer.email || 'Customer')}</strong>
			<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
			<div class="minimal-pos-result-meta">${escapeHtml(customer.billing?.phone || '')}</div>
		</div>
	`;
}

export function renderCustomerResults(container, customers) {
	container.innerHTML = customers.map((customer) => `
		<div class="minimal-pos-customer-result" data-customer-id="${customer.id}">
			<div class="minimal-pos-customer-result-head">
				<div>
					<strong>${escapeHtml(customer.display_name || customer.email)}</strong>
					<div class="minimal-pos-result-meta">${escapeHtml(customer.email || '')}</div>
					<div class="minimal-pos-result-meta">${escapeHtml(customer.billing?.phone || '')}</div>
				</div>
				<button type="button" class="minimal-pos-button" data-action="select-customer">Select</button>
			</div>
		</div>
	`).join('');
}

export function fillCustomerForm(form, customer = null) {
	form.reset();
	form.querySelector('[name="customer_id"]').value = customer?.id || '';

	const fields = {
		email: customer?.email || '',
		'billing[first_name]': customer?.billing?.first_name || '',
		'billing[last_name]': customer?.billing?.last_name || '',
		'billing[company]': customer?.billing?.company || '',
		'billing[phone]': customer?.billing?.phone || '',
		'billing[email]': customer?.billing?.email || customer?.email || '',
		'billing[address_1]': customer?.billing?.address_1 || '',
		'billing[address_2]': customer?.billing?.address_2 || '',
		'billing[city]': customer?.billing?.city || '',
		'billing[postcode]': customer?.billing?.postcode || '',
		'billing[country]': customer?.billing?.country || '',
		'billing[state]': customer?.billing?.state || '',
		'billing[ic]': customer?.billing?.ic || '',
		'billing[dic]': customer?.billing?.dic || '',
		'billing[icdph]': customer?.billing?.icdph || '',
		'shipping[first_name]': customer?.shipping?.first_name || '',
		'shipping[last_name]': customer?.shipping?.last_name || '',
		'shipping[company]': customer?.shipping?.company || '',
		'shipping[address_1]': customer?.shipping?.address_1 || '',
		'shipping[address_2]': customer?.shipping?.address_2 || '',
		'shipping[city]': customer?.shipping?.city || '',
		'shipping[postcode]': customer?.shipping?.postcode || '',
		'shipping[country]': customer?.shipping?.country || '',
		'shipping[state]': customer?.shipping?.state || '',
	};

	Object.entries(fields).forEach(([name, value]) => {
		const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
		if (input) {
			input.value = value;
		}
	});
}

export function serializeCustomerForm(form) {
	const data = {
		email: form.querySelector('[name="email"]')?.value || '',
		billing: {},
		shipping: {},
	};

	new FormData(form).forEach((value, key) => {
		if (key.startsWith('billing[')) {
			data.billing[key.slice(8, -1)] = value;
		} else if (key.startsWith('shipping[')) {
			data.shipping[key.slice(9, -1)] = value;
		}
	});

	return data;
}

function escapeHtml(value) {
	return String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&#039;');
}

