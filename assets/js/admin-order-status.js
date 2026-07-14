(function () {
	'use strict';

	function applyCompletedStatusClass(root) {
		var scope = root && root.querySelectorAll ? root : document;
		var selectors = [
			'.status-pos-completed',
			'.status-wc-pos-completed',
			'[class*="status-pos-completed"]',
			'[class*="status-wc-pos-completed"]'
		];

		scope.querySelectorAll(selectors.join(',')).forEach(function (node) {
			node.classList.add('status-completed');

			var row = node.closest('tr');
			if (row) {
				row.classList.add('status-completed');
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			applyCompletedStatusClass(document);
		});
	} else {
		applyCompletedStatusClass(document);
	}

	var observer = new MutationObserver(function (mutations) {
		mutations.forEach(function (mutation) {
			mutation.addedNodes.forEach(function (node) {
				if (node && node.nodeType === 1) {
					applyCompletedStatusClass(node);
				}
			});
		});
	});

	observer.observe(document.body, {
		childList: true,
		subtree: true
	});
}());
