const baseUrl = window.MinimalPOSConfig?.restUrl || '';
const nonce = window.MinimalPOSConfig?.nonce || '';

async function request(path, options = {}) {
	const response = await fetch(`${baseUrl}${path}`, {
		method: options.method || 'GET',
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': nonce,
		},
		body: options.body ? JSON.stringify(options.body) : undefined,
	});

	const data = await response.json().catch(() => ({}));

	if (!response.ok) {
		throw new Error(data.message || 'Request failed.');
	}

	return data;
}

export function get(path) {
	return request(path);
}

export function post(path, body = {}) {
	return request(path, { method: 'POST', body });
}

export function patch(path, body = {}) {
	return request(path, { method: 'PATCH', body });
}

export function del(path) {
	return request(path, { method: 'DELETE' });
}

