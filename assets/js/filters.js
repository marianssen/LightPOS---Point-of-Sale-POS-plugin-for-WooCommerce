export function collectFilters(form) {
	return {
		search: document.getElementById('minimal-pos-search')?.value || '',
		stock_status: form.querySelector('[name="stock_status"]')?.value || 'instock',
		category: form.querySelector('[name="category"]')?.value || '',
		brand: form.querySelector('[name="brand"]')?.value || '',
		tag: form.querySelector('[name="tag"]')?.value || '',
		language: form.querySelector('[name="language"]')?.value || '',
	};
}

export function renderProducts(container, items) {
	container.innerHTML = items.map((product) => `
		<article class="minimal-pos-product-card" data-product-id="${product.id}" data-product-type="${product.type}">
			<div class="minimal-pos-product-image-wrap">
				<img src="${product.image.url}" alt="${product.image.alt || ''}" class="minimal-pos-product-image">
			</div>
			<div class="minimal-pos-product-meta">
				<h3>${escapeHtml(product.title)}</h3>
				<p class="minimal-pos-price">${product.price_html}</p>
				<div class="minimal-pos-product-actions">
					${product.is_variable ? `<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-product" ${!product.has_price ? 'disabled' : ''}>Choose options</button>` : `<button type="button" class="minimal-pos-button" data-action="add-product" ${!product.has_price ? 'disabled' : ''}>Add</button>`}
				</div>
			</div>
		</article>
	`).join('');
}

function escapeHtml(value) {
	return String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&#039;');
}
