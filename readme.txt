=== D360 POS Documents ===
Contributors: digitalizat360, freemius
Tags: invoices, simplified invoice, corrective invoice, woocommerce, pdf
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 1.0.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Full and simplified invoices, corrective invoices, series and tax IDs for WooCommerce stores in Spain. Free.

== Description ==

D360 POS Documents creates your WooCommerce store invoices as Spanish regulations require: full and simplified invoices, corrective invoices with their own series, consecutive numbering and your customer's tax details.

= Included for free =

* Full and simplified PDF invoices for WooCommerce orders.
* Full or partial corrective invoices, with their own series and a reference to the original invoice.
* Series and consecutive numbering, without gaps.
* NIF/CIF (tax ID) field on the order and on the customer profile.
* Document center: search by order, customer, status and dates; download, print and reprint.
* Send the invoice by email using your WordPress mail.
* Customers download their invoices from "My account".
* Compatible with HPOS (High-Performance Order Storage).

= D360 POS Documents Pro =

For stores that issue many invoices or work with an accountant:

* Customizable invoice templates.
* Bulk sending and downloading.
* Export for your accountant: issued invoices ledger and quarterly VAT summary.
* Equivalence surcharge (recargo de equivalencia).
* Pro forma invoices and quotes.
* Automatic invoice backup to the cloud or via FTP.

= D360 POS family =

Documents works on its own and, if you install other plugins of the family, connects with them without repeating tasks:

* **D360 POS TPV**: sell at the counter with your WooCommerce products; Documents issues the simplified invoice for each receipt.
* **D360 POS Pricing**: prices per customer and per quantity.
* **D360 POS Customers**: complete customer profile with tax details and history.

More information at https://digitalizat360.com

= VERI*FACTU =

This version does not include VERI*FACTU and never connects to the Spanish Tax Agency (AEAT). The VERI*FACTU menu only shows an informative page.

The plugin interface is available in English and Spanish.

== Installation ==

1. Install and activate WooCommerce.
2. Go to Plugins → Add New, search for "D360 POS Documents" and install it.
3. Activate it and open D360 → Documents to set up your tax details, series and template.
4. Place a test order and check the invoice before you start invoicing.

== Frequently Asked Questions ==

= Is it free? =
Yes. The features listed as included on this page are free and do not expire. Documents Pro adds features for stores that issue many invoices.

= Does it issue simplified invoices? =
Yes. You can issue a simplified invoice and, if the customer gives you their tax ID, a full invoice.

= Can I correct an invoice that has already been issued? =
Yes, fully or partially, with its own series and linked to the original invoice. The original invoice is never deleted or modified.

= Is it VERI*FACTU compliant? =
Not yet. See the "VERI*FACTU" section on this page.

= Do I need the POS? =
No. Documents works on its own with your online store. The POS is a separate plugin for selling in a physical shop.

== External services ==

This plugin uses the following external services. No data is sent to them without an action or consent from the site administrator.

= Freemius =

The plugin includes the Freemius SDK, used for the optional opt-in to usage statistics, for support contact and for license management if you upgrade to Documents Pro.

* What is sent: only if the administrator accepts the opt-in (or activates a license), the site URL, WordPress, PHP and plugin versions, the administrator name and email, and the active plugins and theme. If the opt-in is skipped, nothing is sent.
* When: after the opt-in, on activation, deactivation and update of the plugin.
* Terms of service: https://freemius.com/terms/
* Privacy policy: https://freemius.com/privacy/

= WordPress.org plugin directory =

The PDF engine setup button (shown when the free PDF engine is missing) installs the free plugin PDF Invoices & Packing Slips for WooCommerce from WordPress.org, using the standard WordPress plugin installer. It only runs when the administrator clicks the button, and it sends the usual plugin installer request (plugin slug, WordPress version and site locale).

* Terms of service: https://wordpress.org/about/
* Privacy policy: https://wordpress.org/about/privacy/

= WhatsApp (click to chat) =

The "Send by WhatsApp" link opens https://wa.me/ in the user's browser with the customer's phone number and a message with the invoice link. It only opens when the user clicks the link; the plugin itself does not send any data to WhatsApp.

* Terms of service: https://www.whatsapp.com/legal/terms-of-service
* Privacy policy: https://www.whatsapp.com/legal/privacy-policy

== Changelog ==

= 1.0.9 =
* VERI*FACTU connection code removed from this version: the plugin never connects to the AEAT.
* Admin page strings are translated on init (no early translation notice).
* External services documented in the readme.

= 1.0.8 =
* Freemius SDK updated to version 2.13.5.
* Readme in English.
* Code standards fixes (output escaping, translator comments, WordPress functions instead of PHP ones).

= 1.0.7 =
* PDF Invoices & Packing Slips: Documents no longer changes its settings on its own; invoices are enabled only when the owner clicks the button.
* Corrective invoice PDFs are stored in a protected folder with an unguessable name and can only be downloaded from the dashboard.

= 1.0.6 =
* Corrective invoice tables are created on activation using the dbDelta() format, and the database version is saved only if the tables exist.
* Customer search queries pass all values as prepared parameters.
* Fixed a string that could not be translated.

= 1.0.5 =
* Maintenance release.

= 1.0.4 =
* The plugin no longer deactivates any other plugin. If the old Toolkit is still active, a notice asks you to deactivate it from Plugins.
* Fixed an error that prevented opening the Document center.

= 1.0.3 =
* Bilingual interface: English and Spanish (translation included).

= 1.0.2 =
* Security and coding standards improvements (WordPress.org review).

= 1.0.1 =
* Updated D360 family prices.

= 1.0.0 =
* First version published in the WordPress directory.
