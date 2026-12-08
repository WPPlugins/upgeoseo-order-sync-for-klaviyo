=== UPGeoSEO Order Sync for Klaviyo ===
Contributors: upgeoseo
Tags: klaviyo, woocommerce, email marketing, ecommerce, orders
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sends WooCommerce orders and customers to your Klaviyo account from the server, through a queue with retries.

== Description ==

UPGeoSEO Order Sync for Klaviyo connects a WooCommerce store to the store owner's own Klaviyo account. It sends order
events and customer profiles from the server, through a queue that retries failed calls. Nothing is added to the
storefront: no script, no style, no tracking.

**What it sends.** Once you connect a Klaviyo private API key (WooCommerce → Order Sync for Klaviyo), every order
that reaches Processing or Completed is sent to Klaviyo, with the customer's profile:

* **Placed Order** when an order is paid (Processing or Completed), and one **Ordered Product** per order line;
* **Fulfilled Order** when an order is Completed;
* **Canceled Order** when a paid order is cancelled;
* **Refunded Order** when an order is fully refunded.

The events use the names and properties of Klaviyo's guide for custom integrations, so Klaviyo's flows, segments and
customer lifetime value work with them. Each event carries the customer's email address, phone number (when it can be
written in international form), name and billing address, which Klaviyo uses to create or update the profile. Order
events never change a customer's marketing consent.

**Email marketing at checkout.** Choose a Klaviyo list on the settings screen, and the checkout shows a checkbox, both
in the classic checkout and in the checkout block. It is never ticked in advance. A customer who ticks it is
subscribed to email marketing and joins that list; the order keeps a record of when, where and with which wording the
customer agreed. A customer who does not tick it is not subscribed.

Events go through a queue (Action Scheduler, which WooCommerce includes). A call that fails because Klaviyo is busy or
unreachable is retried after 1, 5, 30 and 30 minutes; an event Klaviyo rejects is marked for attention on the order.
`wp upgeoseo-kl status --order=<id>` shows an order's sync, and `wp upgeoseo-kl resend --order=<id>` sends it again.

**Past orders.** One click imports the orders placed before you connected Klaviyo, in the background, through
Klaviyo's bulk API. Klaviyo records them without starting any flow, and an order Klaviyo already has is skipped, so the
import can be paused, resumed and run again without duplicates.

**See that it works.** The settings screen shows when Klaviyo last accepted a call, the error rate of the last 24
hours, the queue, and the orders that need attention. The orders list has a Klaviyo column, each order has a Klaviyo
box with "Send again", and the orders list offers "Send to Klaviyo again" as a bulk action. Every call is logged under
WooCommerce → Status → Logs.

The plugin declares compatibility with WooCommerce's
High-Performance Order Storage and with the cart and checkout blocks, and it cleans up after itself when deleted.

This is an independent plugin. It is not affiliated with or endorsed by Klaviyo, Inc.

= Requirements =

* WordPress 7.0 or newer
* WooCommerce 11.1 or newer
* PHP 7.4 or newer

== Frequently Asked Questions ==

= Does it slow down my store? =

No. The plugin adds nothing to the pages your customers see.

= Which Klaviyo key do I need? =

A private API key. In Klaviyo, open Settings → API keys and create one with Read access to Accounts, and Full access
to Events, Profiles, Lists and Subscriptions. The public key (the 6-character site ID) does not work. The settings
screen tells you which scopes a key is missing.

= Can I use it together with Klaviyo's own WooCommerce integration? =

Sync orders through one of them only. Both would send each order to Klaviyo, as separate events under different
metrics, so flows and reports would count every order twice. If you switch to this plugin, turn off order syncing in
the other integration first. Flows built on the other integration's metrics, such as "Cancelled Order", then need
this plugin's metrics instead, such as "Canceled Order".

"Import past orders" adds this plugin's events for your past orders even when the other integration already sent
them. They are flagged as historical, so they start no flow, but a report that adds up both integrations' metrics
counts those orders twice. Skip the import if Klaviyo already has your order history.

= How is the key stored? =

Encrypted in your WordPress database, with a key derived from your site's security keys (the salts in
wp-config.php). Only its last 4 characters are ever shown: on the settings screen, in the WooCommerce system status
report and in Site Health. It never appears in a log or an export.

To keep the encryption key out of the database even on a site whose salts live there, define your own in
wp-config.php: `define( 'UPGEOSEO_KL_ENCRYPTION_KEY', '...' );` with at least 32 random characters. If the salts or
this constant change, the stored key can no longer be read; the settings screen then asks you to enter it again.

= Which events does it send, and why "Canceled Order"? =

Placed Order, Ordered Product, Fulfilled Order, Canceled Order and Refunded Order, spelled as in Klaviyo's guide for
custom integrations. Klaviyo's own WooCommerce integration names its cancel metric "Cancelled Order", so a flow built
on that metric does not see this plugin's "Canceled Order": pick "Canceled Order" in the flow's trigger instead.
Partial refunds are not sent, as in Klaviyo's own integration.

= How fast do orders reach Klaviyo? =

Usually within seconds. On servers running PHP-FPM or LiteSpeed, the request that changes an order's status sends
its events right after the page has been delivered to the customer. Elsewhere, for example on Apache with mod_php, the
events wait for WooCommerce's background queue, which runs when WordPress's scheduled tasks run: on a quiet store
with full-page caching that can take minutes. A real cron job that calls wp-cron.php every minute fixes that.

= An order is in WooCommerce but not in Klaviyo. Why? =

Run `wp upgeoseo-kl status --order=<id>`: it shows whether each event was accepted, is waiting for a retry, or needs
attention, and why. Klaviyo also silently drops events for email addresses it considers undeliverable, such as
addresses on example.com; those show as accepted here but never appear in Klaviyo.

= How does the marketing checkbox work? =

On WooCommerce → Order Sync for Klaviyo, click "Choose a list" and pick the Klaviyo list that new subscribers should
join; you can also change the checkbox's wording. The checkbox then appears under the email address in the classic
checkout, and in the "Additional order information" area of the checkout block. Choose "Don't show the checkbox" to
turn it off.

When a customer ticks it, the plugin asks Klaviyo to subscribe the customer's email address to email marketing and
add it to the list. If the list uses double opt-in, Klaviyo first emails the customer a confirmation link, and the
customer is subscribed after clicking it. Klaviyo records "WooCommerce checkout" as the source of the consent.

= Can a resend subscribe someone who unsubscribed? =

No. A subscription in Klaviyo lifts an earlier unsubscribe, so the plugin sends each customer's consent only once,
right after the checkout where the box was ticked. Order status changes and `wp upgeoseo-kl resend` never send it
again. Only `wp upgeoseo-kl resend --order=<id> --event=subscribe` can, and only for a consent Klaviyo has not
accepted yet, for example one that failed because its list was deleted.

= Can I send my past orders? =

Yes. On WooCommerce → Order Sync for Klaviyo, click "Start import". The import sends every order that is processing,
completed, cancelled or refunded, 100 orders at a time, in the background. You can leave the page, pause it and resume
it. The events are flagged as historical, so Klaviyo does not start flows for them, and an order Klaviyo already has is
skipped: running the import again sends nothing twice. The import never subscribes anyone to marketing.

= How do I see whether the sync works? =

The "Sync health" card on the settings screen shows the last call Klaviyo accepted, the last failure, the calls and
errors of the last 24 hours, the queue, and the orders that need attention, with links to them. The orders list's
Klaviyo column shows each order's state, and the order screen's Klaviyo box shows every event and can send the order
again. Each call to Klaviyo is logged under WooCommerce → Status → Logs, source upgeoseo-order-sync-for-klaviyo; turn
on "Log request and response bodies" to keep what was sent as well.

= What happens when I disconnect? =

The plugin forgets the key. The key itself stays valid in Klaviyo until you revoke it there.

= What happens when I delete the plugin? =

Deleting the plugin from the Plugins screen removes what it stored, on every site of a network: its settings and the
connection, the Klaviyo sync state of each order, its queued jobs, the import progress, and its entries in
WooCommerce's log. It keeps the email marketing consent record of each order (and the checkout checkbox value stored
with it), because that is your proof that the customer agreed. If WooCommerce is not active when you delete the
plugin, WooCommerce removes those log entries later, after its log retention period (30 days by default).
WooCommerce's own data is not touched.

== Screenshots ==

1. The connection card: the connected Klaviyo account and the check of each permission the private API key needs.
2. The email marketing at checkout card: the Klaviyo list that customers who tick the checkbox join, and the checkbox text.
3. The sync health card: the last accepted call, the calls of the last 24 hours, the queue, and the status of recent orders.
4. The import card: send the orders placed before you connected, once, without sending any twice.

== External services ==

**Klaviyo** (`a.klaviyo.com`), the email and SMS marketing service of the store owner's own Klaviyo account.

* **When:** only after a user who manages the store has connected a private API key on WooCommerce → Order Sync for
  Klaviyo. Then: when that user connects or rechecks the key, or loads or saves a list for the marketing checkbox;
  when an order reaches Processing or Completed, is cancelled after payment, or is fully refunded; after a checkout
  where the customer ticked the marketing checkbox; when that user starts the import of past orders, which then
  sends them in the background; when someone sends an order again from the orders list or the order screen; and when
  someone runs `wp upgeoseo-kl resend`. Nothing is sent before
  a key is connected, and nothing is sent while pages load.
* **What is sent:** the private API key, in each request's Authorization header. Checking the key reads the account's
  name and ID and sends one deliberately empty request per permission it needs, which Klaviyo rejects without creating
  anything. Each order event sends the order's data (order number, date, totals, currency, coupon codes, and each line's
  product name, SKU, quantity, price, category, brand, product URL and image URL) together with the customer's email
  address, phone number, first and last name, and billing and shipping address. Loading the lists on the settings
  screen, or saving one, reads the account's list names. When a customer ticks the marketing checkbox at checkout, the
  plugin sends the customer's email address with their marketing consent and the chosen list.
* **Klaviyo's terms of service:** https://www.klaviyo.com/legal/terms-of-service
* **Klaviyo's privacy notice:** https://www.klaviyo.com/legal/privacy-notice

The plugin sends nothing to UPGeoSEO or to any other service.

== Changelog ==

= 1.0.2 =
* New: other plugins can add properties to the order events with the `upgeoseo_kl_order_properties` and
  `upgeoseo_kl_line_properties` filters, and redact what is written to the log with `upgeoseo_kl_logged_request_body`.
  The plugin itself sends and logs exactly what it did before.

= 1.0.1 =
* Fix: an order event whose queued job was removed, for example by deactivating the plugin or by a background job
  that crashed, no longer shows "Queued" forever. It shows as needing attention on the order, in
  `wp upgeoseo-kl status` and in the Sync health card, and "Send again" sends it.
* Fix: the send right after a page load claims its jobs in WooCommerce's queue, so the queue cannot run the same job
  at the same moment. It stops after 20 seconds and leaves the rest to the queue.
* Fix: the import of past orders no longer skips an order when another order changes status during the import. It
  also leaves orders that are still being sent live to the live send, so their flows start.
* Fix: an import whose background job was removed shows as paused and can be resumed or started again.
* Fix: when Klaviyo rejects a key, a key you connected meanwhile is no longer marked as rejected.
* Fix: a customer who ticks the marketing checkbox, then unticks it when retrying a failed payment, is no longer
  subscribed, as long as the subscription had not been sent yet.
* Fix: Italian and San Marino phone numbers keep their leading 0, for example +39 06 1234 5678.
* Fix: deleting the plugin also removes its entries from WooCommerce's log.
* Change: deleting the plugin keeps the email marketing consent records on orders, as your proof of consent.
* Fix: request and response bodies in the log are cut correctly on servers without PHP's mbstring extension.

= 1.0.0 =
* First release.
* The plugin's foundation: WooCommerce compatibility declarations (HPOS, cart and checkout blocks) and a complete
  clean-up on delete.
* Connect a Klaviyo private API key: the key is checked against your account and its scopes, stored encrypted, and
  shown only as its last 4 characters.
* Order events: Placed Order, Ordered Product, Fulfilled Order, Canceled Order and Refunded Order, with the customer's
  profile, through a queue with retries; `wp upgeoseo-kl status` and `resend`.
* Email marketing at checkout: an optional checkbox in the classic and block checkouts that subscribes the customer to
  a Klaviyo list, with a consent record on the order.
* Import of past orders through Klaviyo's bulk API, without starting flows, with pause and resume; a sync-health card,
  a Klaviyo column and box on orders with "Send again", and a log of every call in WooCommerce's log.

== Upgrade Notice ==

= 1.0.2 =
Adds hooks for add-ons that extend the order events. Nothing changes for a store that uses no add-on.

= 1.0.1 =
Fixes order events that could stay "Queued" with nothing left to send them, two import edge cases, Italian phone
numbers, and the clean-up on delete.

= 1.0.0 =
First release.
