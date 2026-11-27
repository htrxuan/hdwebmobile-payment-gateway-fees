# HDWebmobile Payment Gateway Fees

Add a fee or discount per payment method, or hide payment methods, based on cart total, country, role and shipping method.

- **WordPress.org:** https://wordpress.org/plugins/hdwebmobile-payment-gateway-fees/
- **Requires:** WordPress 6.9+, WooCommerce, PHP 7.4+
- **License:** GPLv2 or later

## Description

Some payment methods cost your store more than others. HDWebmobile Payment Gateway Fees lets you pass that cost on, reward cheaper methods, or hide a method when it does not make sense.

* Add a **Cash on delivery fee**
* Give a **5% discount for bank transfer**
* Add a small surcharge for a costly payment method
* **Hide cash on delivery** for orders over a certain amount, outside your country, or for wholesale customers

Each rule chooses one or more payment methods and an action. Optional conditions decide when it applies: cart subtotal, cart weight, coupons used, shipping country, customer role, the chosen shipping method and product categories in the cart.

The fee or discount appears as its own line in the cart and checkout totals, updates as soon as the customer picks a different payment method, and is saved on the order.

### Actions
* Add a fixed fee
* Add a percentage fee
* Give a fixed discount
* Give a percentage discount
* Hide the payment method

### Works with
* The block-based Checkout and the classic shortcode checkout
* Any payment method that is set up in WooCommerce
* Taxable or non-taxable fees

### Security by design
* Every amount is calculated on your server from the cart. The browser only reports which payment method is selected, and only a payment method that is actually available is accepted.
* When the order is placed, the payment method submitted with the order is used for the final total, so the fee on the order always matches how the customer pays.
* Discounts can never take the total below zero.
* Only users who can manage WooCommerce can change rules, and every change is protected by a nonce. Every value is validated on save.

## Limitations

* Percentage fees and discounts are based on the cart total after coupons plus shipping.
* Some payment providers' terms limit surcharging, and surcharges on consumer card payments are not allowed in the EU. Check the rules that apply to you before adding a fee.
* Up to 100 rules.

## License

GPLv2 or later.
