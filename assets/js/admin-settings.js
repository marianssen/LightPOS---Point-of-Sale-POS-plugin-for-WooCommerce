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

		if (!$toggle.length) {
			return;
		}

		function syncReceiptSettingsVisibility() {
			$rows.toggle($toggle.is(':checked'));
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

		$toggle.on('change', syncReceiptSettingsVisibility);
		syncReceiptSettingsVisibility();
		syncPreview($input.val());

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
				}
			});
		}
	});
}(jQuery));
