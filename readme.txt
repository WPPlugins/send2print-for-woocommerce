=== Send2Print for WooCommerce ===
Contributors: jtis
Tags: woocommerce, print on demand, book printing, fulfilment, shipping
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send approved books to Send2Print for printing, packing and shipping in India.

== Description ==

Sell printed books from your WooCommerce store without holding inventory. Link a paperback, hardcover or other approved print variant to a product SKU. When you submit a paid order, Send2Print prints the selected books, packs them and ships them to the reader in India.

The plugin is free. You need a [Send2Print Author account](https://business.send2print.in/), an approved book and funds in your Send2Print wallet for printing, packaging and shipping. WooCommerce handles the customer's payment separately.

* Link simple products and individual variations to approved books.
* Start with manual submission or automatically send new paid orders.
* Send only mapped books from mixed carts. Fulfil your other products separately.
* Review funding issues in private order notes. Customers see shipment updates in My Account.
* Check shipment progress hourly or refresh a linked order manually.

== Installation ==

1. Install and activate WooCommerce. Upload the plugin ZIP in Plugins → Add New Plugin → Upload Plugin and activate it.
2. In the Send2Print Author workspace, open Integration → Custom API. Use your existing key and secret if available. Generating another pair immediately revokes the old pair for every integration.
3. In WooCommerce → Send2Print, enter the credentials and connect. This reads your approved books without placing an order.
4. Add the unique SKU of each physical product or variation and select its print variant. Mappings follow the WooCommerce product ID, even if its SKU changes. Unmapped lines stay with your store.
5. Review your approved prices, shipping and packaging rates and wallet balance. To submit a real paid order, open its Order actions and choose Send to Send2Print. You can also enable automatic submission for new paid orders. Every submission can debit your wallet.

== Screenshots ==

1. Connect your Send2Print Author account to load approved book variants.
2. Match WooCommerce SKUs to print variants and choose whether to submit new paid orders automatically.
3. Check funding, shipment status and courier tracking in a WooCommerce order.
4. Customers can track their book shipment from the order details in My Account.

== Frequently Asked Questions ==

= Which orders can I submit? =

The plugin uses approved master files for print on demand. Cash on delivery, refunded orders, local pickup and international shipments are excluded. Use a six-digit Indian PIN and ten-digit phone. The delivery phone falls back to the billing phone. If the shipping address is empty, the billing address is used.

= What happens when prices change? =

Refreshing the catalogue pauses automatic submission. Review current prices and enable it again when ready. If the approved price version changes before submission, refresh the catalogue and review the order before manually retrying. Only orders created after you enable automation qualify for automatic submission.

= What if a submission times out or my wallet balance is low? =

Check private order notes and WooCommerce → Status → Scheduled Actions (group send2print) for sync issues. Background processing needs a working Action Scheduler runner. Transient submission failures retry with the same order key after 1, 5 and 25 minutes. Check Send2Print before changing or duplicating an unconfirmed order. If funds are low, top up your wallet and refresh the linked order.

= Does the plugin complete or cancel the entire WooCommerce order? =

Shipment updates appear on the order in My Account. The plugin keeps the store’s order status unchanged so merchants can manage other lines in a mixed cart. Use Refresh Send2Print tracking for an immediate check. Changes, cancellations and refunds after submission must be handled separately with Send2Print.

== External services ==

The plugin uses https://business.send2print.in/api/v1/author over HTTPS. Connecting sends the API credentials to retrieve your approved catalogue. Submitting sends the order reference and date, selected book IDs, quantities, pricing versions and recipient name, address and phone. Tracking checks send the Send2Print order ID. No card details or customer email are submitted.

WordPress stores the credentials and mappings in its options table. Restrict database and backup access. Disconnect removes these settings. Linked order records and private order notes remain. Deactivate automatic submission before cloning a live site and disconnect test copies.

The tracking link opens Send2Print with the shipment's order reference. Review the [Terms of service](https://send2print.in/terms-of-service) and [Privacy policy](https://send2print.in/privacy-policy) before connecting. For help, contact supportdesk@send2print.in with the order reference. Keep credentials private.

== Changelog ==

= 1.0.0 =

* Initial release with book mapping, manual and automatic print submission, wallet status and shipment tracking.
