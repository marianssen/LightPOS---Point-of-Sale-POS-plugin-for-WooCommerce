(function ($) {
	'use strict';

	$(function () {
		const config = window.MinimalPOSAdminConfig || {};
		const i18n = config.i18n || {};
		const $toggle = $('#minimal-pos-receipt-printing');
		const $rows = $('.minimal-pos-receipt-setting-row');
		const $input = $('#minimal-pos-receipt-logo-url');
		const $preview = $('#minimal-pos-receipt-logo-preview');
		const $previewImage = $preview.find('img');
		const $selectButton = $('#minimal-pos-select-receipt-logo');
		const $clearButton = $('#minimal-pos-clear-receipt-logo');
		const customerMetaTable = document.getElementById('minimal-pos-customer-meta-fields');
		const addCustomerMetaButton = document.getElementById('minimal-pos-add-customer-meta-field');
		const customerMetaTemplate = document.getElementById('minimal-pos-customer-meta-row-template');
		let mediaFrame = null;
		const tabButtons = Array.from(document.querySelectorAll('[data-minimal-pos-tab-button]'));
		const tabRows = Array.from(document.querySelectorAll('[data-minimal-pos-tab]'));
		let activeSettingsTab = tabButtons.length ? tabButtons[0].dataset.minimalPosTabButton : '';

		function selectSettingsTab(tab) {
			activeSettingsTab = tab;
			try { window.localStorage.setItem('minimalPosAdminSettingsTab', tab); } catch (error) {}
			tabButtons.forEach(function (button) {
				const active = button.dataset.minimalPosTabButton === tab;
				button.classList.toggle('is-active', active);
				button.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			tabRows.forEach(function (row) {
				row.hidden = row.dataset.minimalPosTab !== tab;
			});
			syncReceiptSettingsVisibility();
		}

		tabButtons.forEach(function (button) {
			button.addEventListener('click', function () {
				selectSettingsTab(button.dataset.minimalPosTabButton);
			});
		});
		if (tabButtons.length) {
			let savedTab = '';
			try { savedTab = window.localStorage.getItem('minimalPosAdminSettingsTab') || ''; } catch (error) {}
			selectSettingsTab(tabButtons.some(function (button) { return button.dataset.minimalPosTabButton === savedTab; }) ? savedTab : tabButtons[0].dataset.minimalPosTabButton);
		}

		const qrToggle = document.getElementById('minimal-pos-qr-payments-enabled');
		const qrFields = document.querySelectorAll('.minimal-pos-qr-settings-fields');
		if (qrToggle && qrFields.length) {
			const syncQrFields = function () { qrFields.forEach(function (field) { field.hidden = !qrToggle.checked; }); };
			qrToggle.addEventListener('change', syncQrFields);
			syncQrFields();
		}

		function syncReceiptSettingsVisibility() {
			$rows.each(function () {
				this.hidden = !$toggle.is(':checked') || activeSettingsTab !== 'receipts';
				this.style.display = '';
			});
		}

		function syncPreview(url) {
			if (url) {
				$previewImage.attr('src', url);
				$preview.removeAttr('hidden');
				return;
			}

			$previewImage.attr('src', '');
			$preview.attr('hidden', 'hidden');
		}

		if ($toggle.length) {
			$toggle.on('change', syncReceiptSettingsVisibility);
			syncReceiptSettingsVisibility();
			syncPreview($input.val());
		}

		$selectButton.on('click', function (event) {
			event.preventDefault();

			if (mediaFrame) {
				mediaFrame.open();
				return;
			}

			mediaFrame = wp.media({
				title: i18n.chooseReceiptLogo || 'Choose receipt logo',
				button: {
					text: i18n.useThisLogo || 'Use this logo'
				},
				multiple: false,
				library: {
					type: 'image'
				}
			});

			mediaFrame.on('select', function () {
				const attachment = mediaFrame.state().get('selection').first().toJSON();
				const url = attachment.url || '';

				$input.val(url).trigger('change');
				syncPreview(url);
			});

			mediaFrame.open();
		});

		$clearButton.on('click', function (event) {
			event.preventDefault();
			$input.val('');
			syncPreview('');
		});

		$input.on('change input', function () {
			syncPreview($(this).val());
		});

		if (customerMetaTable && addCustomerMetaButton && customerMetaTemplate) {
			addCustomerMetaButton.addEventListener('click', function () {
				const tbody = customerMetaTable.querySelector('tbody');
				const index = Number(customerMetaTable.getAttribute('data-next-index') || '0');
				const markup = customerMetaTemplate.innerHTML.split('999999').join(String(index));

				if (tbody) {
					tbody.insertAdjacentHTML('beforeend', markup);
					customerMetaTable.setAttribute('data-next-index', String(index + 1));
					const newRow = tbody.lastElementChild;
					const firstInput = newRow ? newRow.querySelector('input') : null;
					if (firstInput) {
						firstInput.focus();
					}
				}
			});

			customerMetaTable.addEventListener('click', function (event) {
				const button = event.target.closest('[data-action="remove-customer-meta-field"]');
				if (!button) {
					return;
				}

				const row = button.closest('tr');
				if (row) {
					row.remove();
					addCustomerMetaButton.focus();
				}
			});
		}
	});
}(jQuery));
