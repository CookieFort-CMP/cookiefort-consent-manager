(function ($) {
	'use strict';

	function escapeHtml(text) {
		return $('<div>').text(text || '').html();
	}

	function renderBadge(type, text) {
		return (
			'<span class="cookiefort-badge cookiefort-badge--' +
			type +
			'">' +
			escapeHtml(text) +
			'</span>'
		);
	}

	function formatTrackingMode(mode) {
		if (mode === 'ga4') {
			return renderBadge('mode', 'GA4');
		}

		if (mode === 'gtm') {
			return renderBadge('mode', 'GTM');
		}

		return '—';
	}

	$(function () {
		var $button = $('#cookiefort-verify-button');
		var $feedback = $('#cookiefort-verify-feedback');

		if (!$button.length || typeof cookiefortAdmin === 'undefined') {
			return;
		}

		$button.on('click', function () {
			var originalText = $button.text();

			$button.prop('disabled', true).text(cookiefortAdmin.i18n.verifying);
			$feedback.removeClass('is-success is-error').text('');

			$.post(cookiefortAdmin.ajaxUrl, {
				action: 'cookiefort_verify_config',
				nonce: cookiefortAdmin.nonce
			})
				.done(function (response) {
					if (!response || !response.success) {
						var message =
							response && response.data && response.data.message
								? response.data.message
								: cookiefortAdmin.i18n.error;

						$feedback.addClass('is-error').text(message);
						$('#cookiefort-status-message').html(renderBadge('error', message));
						return;
					}

					var data = response.data || {};

					$feedback.addClass('is-success').text(data.message || '');
					$('#cookiefort-status-property-name').text(data.property_name || '—');
					$('#cookiefort-status-tracking-mode').html(formatTrackingMode(data.tracking_mode));
					$('#cookiefort-status-tracking-id').text(data.tracking_id || '—');

					if (data.last_fetch) {
						$('#cookiefort-status-last-fetch').text(
							new Date(data.last_fetch * 1000).toLocaleString()
						);
					}

					$('#cookiefort-status-message').html(
						renderBadge('ok', data.message || cookiefortAdmin.i18n.verified)
					);
				})
				.fail(function () {
					$feedback.addClass('is-error').text(cookiefortAdmin.i18n.error);
				})
				.always(function () {
					$button.prop('disabled', false).text(originalText);
				});
		});
	});
})(jQuery);
