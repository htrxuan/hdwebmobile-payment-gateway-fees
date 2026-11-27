/**
 * Block checkout: tell the server which payment method is selected, so the cart totals
 * (including any payment fee or discount) are recalculated. The server only accepts the id
 * of a payment method that is actually available, and computes every amount itself.
 */
(function () {
	if (!window.wc || !window.wc.blocksCheckout || !window.wp || !window.wp.data) {
		return;
	}
	var extensionCartUpdate = window.wc.blocksCheckout.extensionCartUpdate;
	var data = window.wp.data;
	var last = null;
	data.subscribe(function () {
		var store = data.select('wc/store/payment');
		if (!store || typeof store.getActivePaymentMethod !== 'function') {
			return;
		}
		var method = store.getActivePaymentMethod();
		if (method && method !== last) {
			last = method;
			extensionCartUpdate({ namespace: 'hdpgf', data: { method: method } });
		}
	});
})();
