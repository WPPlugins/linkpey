(function ($) {
	'use strict';

	if (typeof linkpeySettings === 'undefined') {
		return;
	}

	function renderTestResult($result, payload, isSuccess) {
		var html = '';
		if (isSuccess) {
			html += '<span class="linkpey-test-ok">' + _.escape(payload.message || linkpeySettings.i18n.success) + '</span>';
			if (payload.count !== undefined) {
				html += ' <span class="linkpey-muted">(' + _.escape(String(payload.count)) + ' ' + _.escape(linkpeySettings.i18n.channels) + ')</span>';
			}
		} else {
			html += '<span class="linkpey-test-error">' + _.escape(payload.message || linkpeySettings.i18n.failed) + '</span>';
			if (payload.hint) {
				html += '<br><span class="linkpey-test-hint">' + _.escape(payload.hint) + '</span>';
			}
			if (payload.technical) {
				html += '<br><code class="linkpey-test-technical">' + _.escape(payload.technical) + '</code>';
			}
			if (payload.api_url) {
				html += '<br><span class="linkpey-muted ltr">' + _.escape(payload.api_url) + '</span>';
			}
		}
		$result.html(html);
	}

	var _ = {
		escape: function (value) {
			return $('<div/>').text(value || '').html();
		},
	};

	$('.linkpey-toggle-token').on('click', function () {
		var $input = $('#linkpey_api_token_input');
		var isPassword = $input.attr('type') === 'password';
		$input.attr('type', isPassword ? 'text' : 'password');
		$(this).text(isPassword ? linkpeySettings.i18n.hideToken : linkpeySettings.i18n.showToken);
	});

	$('#linkpey-test-connection').on('click', function () {
		var $btn = $(this);
		var $result = $('#linkpey-test-result');
		var token = ($('#linkpey_api_token_input').val() || '').trim();

		if (!token) {
			renderTestResult($result, {
				message: linkpeySettings.i18n.noToken,
				hint: linkpeySettings.i18n.noTokenHint,
			}, false);
			return;
		}

		$btn.prop('disabled', true);
		$result.text(linkpeySettings.i18n.testing);

		$.post(linkpeySettings.ajaxUrl, {
			action: 'linkpey_test_connection',
			nonce: linkpeySettings.nonce,
			api_token: token,
		})
			.always(function () {
				$btn.prop('disabled', false);
			})
			.done(function (response) {
				if (response.success) {
					renderTestResult($result, response.data || {}, true);
					return;
				}
				renderTestResult($result, response.data || {}, false);
			})
			.fail(function (xhr) {
				var payload = { message: linkpeySettings.i18n.ajaxFailed };
				if (xhr.responseJSON && xhr.responseJSON.data) {
					payload = xhr.responseJSON.data;
				}
				renderTestResult($result, payload, false);
			});
	});
})(jQuery);
