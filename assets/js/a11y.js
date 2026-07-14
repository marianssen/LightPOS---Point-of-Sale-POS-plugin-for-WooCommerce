export function announce(message) {
	const region = document.getElementById('minimal-pos-live-region');
	if (!region) {
		return;
	}

	region.textContent = '';
	window.setTimeout(() => {
		region.textContent = message;
	}, 20);
}

