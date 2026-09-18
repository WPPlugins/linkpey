(function ($) {
	'use strict';

	if (typeof linkpeySettings === 'undefined') {
		return;
	}

	$('.linkpey-toggle-token').on('click', function () {
		var $input = $('#linkpey_api_token_input');
		var isPassword = $input.attr('type') === 'password';
		$input.attr('type', isPassword ? 'text' : 'password');
		$(this).text(isPassword ? 'مخفی' : 'نمایش');
	});

	$('#linkpey-test-connection').on('click', function () {
		var $btn = $(this);
		var $result = $('#linkpey-test-result');

		$btn.prop('disabled', true);
		$result.text(linkpeySettings.i18n.testing);

		$.post(linkpeySettings.ajaxUrl, {
			action: 'linkpey_test_connection',
			nonce: linkpeySettings.nonce,
		})
			.always(function () {
				$btn.prop('disabled', false);
			})
			.done(function (response) {
				if (response.success) {
					$result.text(linkpeySettings.i18n.success + ' (' + (response.data.count || 0) + ' کانال)');
					return;
				}
				$result.text(response.data && response.data.message ? response.data.message : linkpeySettings.i18n.failed);
			})
			.fail(function () {
				$result.text(linkpeySettings.i18n.failed);
			});
	});
})(jQuery);
