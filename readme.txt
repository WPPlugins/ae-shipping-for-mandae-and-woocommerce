=== AE Shipping for Mandaê and WooCommerce ===
Contributors: aepress
Tags: mandae, shipping, tracking, label, brazil
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shipping with Mandaê for WooCommerce stores in Brazil: live rates, own tracking codes, labels, tracking and automatic order statuses.

== Description ==

Mandaê is a Brazilian shipping platform that collects parcels at the store and delivers through several carriers. This plugin connects a WooCommerce store to the Mandaê API. It is built for Brazilian stores; a Brazilian Portuguese translation is available.

This plugin is developed by AEPress. It is not developed, endorsed or supported by Mandaê or by WooCommerce; Mandaê and WooCommerce are trademarks of their respective owners. A Mandaê account is required.

= Guided setup =

* Step-by-step checklist: token, connection test, shipping zone, customer ID and tracking prefix, webhook and product dimensions. Each step turns green when done.
* Sandbox and production environments, each with its own token, customer ID and tracking prefix.
* Every field explains what it does and where to find it in the Mandaê app.

= Shipping rates at checkout =

* One shipping method per service (Economy, Express, Super express, Same day), added to the shipping zones like any WooCommerce method.
* One call to Mandaê per cart returns every service, cached per postcode and cart.
* Per service: name, delivery time shown or hidden, extra business days, fixed and percentage adjustments (positive or negative), rounding, free shipping above a value or with a free shipping coupon, minimum and maximum order, maximum weight and shipping classes.
* Declared value (insurance), packaging weight and pickup postcode.
* Products without weight or dimensions are not quoted with made-up data: the dashboard lists them. Optionally, use default dimensions.
* If Mandaê does not answer: hide the service or show a fixed price and time.

= Sending orders =

* Orders go to Mandaê with the tracking code ready (account prefix + order number), automatically when they reach a chosen status, when the NF-e is authorised in Omie (AE Omie plugin) or only by a button.
* Recipient, products, declared value, NF-e key, pickup note, store name and sales channel.
* Network or Mandaê failures retry on their own (5 min, 30 min, 2 h, 6 h). Missing data (CPF, number, neighbourhood) stops, is noted in the order and the team gets an email.
* Labels from the order or in bulk from the orders list: the store label (store logo, Code 128 barcode, 10 × 15 cm or A4) or the Mandaê PDF.
* Cancelling after sending warns the team to cancel the parcel in the Mandaê app.

= Tracking =

* Webhook for tracking and "item processed" events (updates instantly and notes the shipping charged by Mandaê), plus a periodic check as a backup.
* Each Mandaê event becomes a situation: waiting for pickup, shipped, in transit, out for delivery, delivered, delivery issue, being returned or returned.
* Order statuses move forward on their own: registered in Mandaê, shipped and delivered, each mapped to any order status (including custom ones).
* "Order shipped" email to the customer, editable in WooCommerce → Settings → Emails.
* Full tracking history inside the order, as a timeline: every Mandaê event with a friendly title, a friendly description, date and time. Each of the Mandaê event codes has a customer-friendly text; the team also sees the original Mandaê text in the order screen.
* Tracking history in My account and the tracking code and link in the customer order emails.
* The team gets an email for delivery issues and returns.

= For developers =

Actions: `aesfm_nf_pronta` (call it), `aesfm_pedido_cadastrado`, `aesfm_rastreio_atualizado`, `aesfm_pedido_enviado`, `aesfm_pedido_entregue`, `aesfm_ocorrencia`, `aesfm_aviso`.
Filters: `aesfm_corpo_envio`, `aesfm_corpo_cotacao`, `aesfm_destinatario`, `aesfm_nota`, `aesfm_fontes_nf`, `aesfm_fonte_nf`, `aesfm_nf_cnpj` (only accept NF-e keys from this issuer CNPJ), `aesfm_elegivel`, `aesfm_taxa`, `aesfm_medidas_produto`, `aesfm_mapa_ocorrencias`, `aesfm_link_rastreio`, `aesfm_mudar_status`, `aesfm_exibir_conta`, `aesfm_exibir_emails`, `aesfm_servicos`.

= Sending the NF-e from any invoicing system =

The order needs the NF-e access key (44 characters, model 55) to go to Mandaê, and with "Send automatically → When the NF-e is issued" it goes as soon as the key appears. The plugin reads the key, in this order:

1. Known plugins, without setting up: AE Omie (`_omie_nf_chave`) and Nota Fiscal Eletrônica Webmania (`nfe`, approved NF-e only).
2. The order field typed in "Invoice source" (the "Detect in recent orders" button finds it). The value can be the key alone, with spaces or dots, or inside an array/JSON.
3. The `aesfm_nota` filter.

Only keys with a correct check digit are accepted (alphanumeric CNPJ included); fill in "Issuer CNPJ" to accept only the store notes. The NF-e number is taken from the key when not given.

Return the NF-e from your own code:

`add_filter( 'aesfm_nota', function ( $nf, $order ) {
    $chave = $order->get_meta( '_minha_nfe_chave' );
    return $chave ? array( 'numero' => $order->get_meta( '_minha_nfe_numero' ), 'chave' => $chave ) : $nf;
}, 10, 2 );`

Tell the plugin when the NF-e is authorised, so the order goes at once (otherwise the hourly check or the next order save picks it up):

`do_action( 'aesfm_nf_pronta', $order ); // order object or ID`

From outside WordPress (ERP, Bling, Tiny...), write the key in the order through the WooCommerce REST API and type the same field in "Invoice source":

`PUT /wp-json/wc/v3/orders/123  { "meta_data": [ { "key": "_nfe_chave", "value": "3526..." } ] }`

Recognise another invoicing plugin for everyone (`campos` = order fields with the key, `gancho` = its "NF-e authorised" action):

`add_filter( 'aesfm_fontes_nf', function ( $fontes ) {
    $fontes['meu_plugin'] = array( 'nome' => 'Meu plugin', 'ativa' => class_exists( 'Meu_Plugin' ), 'campos' => array( '_meu_nfe_chave' ), 'numero' => '_meu_nfe_numero', 'gancho' => 'meu_plugin_nfe_autorizada' );
    return $fontes;
} );`

== External services ==

This plugin connects to the Mandaê API (https://api.mandae.com.br and, in the sandbox environment, https://sandbox.api.mandae.com.br) to:

* quote shipping: the destination postcode, the pickup postcode, weight, dimensions, quantity and value of the products in the cart are sent when the customer calculates shipping;
* send orders: the recipient name, CPF/CNPJ, email, phone and delivery address, the products (SKU, name, price, quantity), the NF-e number and key and the shipping paid are sent when an order is sent to Mandaê;
* print labels and check tracking: the tracking codes are sent. The Mandaê label PDF is served by Mandaê from Amazon S3 (*.amazonaws.com) and opened directly in the browser; the store label is generated by the plugin and sends nothing.

The token is sent in the Authorization header and is never written to the logs. Mandaê privacy policy: https://www.mandae.com.br/politica-de-privacidade/ · API documentation: https://docs.mandae.com.br/ · The terms of service are the ones in the contract the store signs with Mandaê.

The plugin also receives notices from Mandaê at a REST URL with its own secret key (webhook).

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Go to WooCommerce → Settings → Integration → Mandaê and follow the steps at the top.
3. Add one "Mandaê" shipping method per service to your shipping zones.

== Frequently Asked Questions ==

= Where do I find the token, customer ID and tracking prefix? =

In the Mandaê app, Account settings → API. Sandbox and production have different values.

= Which checkout fields do I need? =

Mandaê needs the recipient CPF/CNPJ and neighbourhood, which WooCommerce does not ask for. Use a Brazilian checkout fields plugin: Brazilian Market on WooCommerce for the classic checkout, or one built for the checkout blocks (fields registered with the WooCommerce additional checkout fields API, such as CheckoutBR). The plugin finds the CPF/CNPJ, number and neighbourhood by itself in both cases, and the "Setup" box tells you if recent orders are missing them. When the checkout has no number field, the number typed after the street ("Rua X, 132") is used. Other formats: `aesfm_destinatario` filter.

= Can the plugin cancel a parcel? =

No. The Mandaê API does not cancel parcels: when an order is cancelled after being sent, the plugin notes it in the order and emails the team to cancel it in the Mandaê app.

= Does it work with custom order statuses? =

Yes. The "registered", "shipped" and "delivered" statuses can be any status registered in the store.

== Screenshots ==

1. Guided setup in steps: account and environment, rates at checkout, sending, tracking and notices.
2. Mandaê services at checkout, with delivery time and free shipping rules.
3. Mandaê tracking status of each order right in the orders list.
4. Tracking history in the order, with the carrier and the original Mandaê events.
5. Store label with Code 128 barcode, for thermal printers (10 × 15 cm) or A4.

== Changelog ==

= 1.2.0 =
* Works with the checkout blocks: CPF/CNPJ, number and neighbourhood are read from Brazilian fields plugins built on the WooCommerce additional checkout fields API, besides Brazilian Market. New "Setup" step warns when orders are missing them. Number typed after the street is used when there is no number field.
* Mandaê service list comes from your account (connection test and real quotes), with the documented services as fallback.
* "Send when the NF-e is issued" works with any invoicing system, not only Omie: Webmania read without setting up, any order field (with a "Detect in recent orders" button), the `aesfm_nota` filter and the new `aesfm_nf_pronta` action. Keys are checked (model 55, check digit, alphanumeric CNPJ, optional issuer CNPJ).
* Situations table: for each Mandaê situation (registered, left the store, out for delivery, delivery issue, being returned, returned, delivered) choose the order status, the email to the customer, the team alert and whether the customer sees it. Defaults keep the previous behaviour.
* New customer email "Delivery update" (WooCommerce → Emails) for out for delivery, delivery issues and returns, once per occurrence.
* Issue and return statuses apply from any point before delivery; the order goes back to "shipped" when the delivery moves on. Each new occurrence alerts again (not only the first one).
* Store label: printed from the order or the bulk action, with the store logo and the Mandaê rules for labels printed by the store (sender, recipient, Code 128 barcode, tracking code in full). 10 × 15 cm or A4 with 4 per sheet. The Mandaê PDF stays available (setting "Label").
* Settings forced by code (pre_option filter) are no longer saved back when an old plain-text token is encrypted.
* Security: the webhook no longer applies the data it receives. Each notice only makes the plugin query Mandaê again (one query per order in the queue), so a leaked webhook key cannot mark orders as shipped or delivered.
* The shipping cost informed by Mandaê is only recorded after the query confirms the parcel.
* The tracking webhook can send the store key in a header (Mandaê app → API → Webhooks), so the URL no longer carries it.
* The label link only opens when it comes from Mandaê (filter aesfm_hosts_etiqueta) and uses a safe redirect.

= 1.1.1 =
* Security: production sending is tied to the site where it was set up. A copied database (staging, local) does not create real parcels until the settings are saved on that site.
* Atomic lock against sending the same order twice and against a duplicate "Order shipped" email when two notices arrive together.
* The saved API token is no longer printed in the settings page source.
* Detailed log no longer stores customer name, document, email, phone or address.
* Bulk "Send to Mandaê" now works for orders with another shipping method, as the button in the order does, and notes the reason when an order cannot go.
* Tracking routine checks every open parcel (oldest first), with a limit per run and a stop when Mandaê is unavailable.
* Fixed price fallback is decided by the HTTP status, not by the error text.

= 1.1.0 =
* Tracking history timeline in the order screen and in My account, with friendly texts for every Mandaê event code.
* Keeps the full Mandaê event (name, description, date and time to the second, carrier name and code).

= 1.0.0 =
* First version.
