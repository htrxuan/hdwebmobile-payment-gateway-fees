/**
 * Classic checkout: refresh the order review when the payment method changes, so the
 * payment fee or discount for the new method is shown. WooCommerce sends the selected
 * method with that refresh; all amounts are computed on the server.
 */
jQuery(function ($) {
	$(document.body).on('change', 'input[name="payment_method"]', function () {
		$(document.body).trigger('update_checkout');
	});
});
