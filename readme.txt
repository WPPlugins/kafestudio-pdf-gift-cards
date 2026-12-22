=== PDF Gift Cards for WooCommerce ===
Contributors: fabiendst, kafestudio
Tags: woocommerce, gift card, gift certificate, voucher, pdf
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically generate personalized PDF gift cards for WooCommerce orders with a Drag & Drop template editor. No design skills needed.

== Description ==

**PDF Gift Card** lets you create beautiful, fully personalized PDF gift cards for your WooCommerce store.

It lets store owners upload their own PDF design and dynamically populate it with real order data — no coding required.

= How it works =

1. **Upload** your PDF design (created in Canva, Illustrator, Affinity Designer, etc.)
2. **Drag & drop** dynamic fields onto your template
3. **Associate** the template with any WooCommerce product
4. When an order is placed, the **PDF is automatically generated** and attached to the confirmation email
5. Optionally, each card gets a **WooCommerce coupon** with the same code, so it can be spent in your online store

= Available dynamic fields =

* Product name
* Customer name
* Recipient name
* Personalized message
* Purchase date
* Expiry date
* Order number
* Unique voucher code
* Price

= What's included in the Free plan =

* 1 template, usable on as many products as you need
* All text fields
* One card, with its own code, for each unit bought
* PDF preview with real product data
* Product associations
* WooCommerce coupon for each card (optional): the code printed on the card works at checkout
* Gift cards screen: every card with its code, order, value, expiry date and whether it has been used
* Your own code prefix
* Multilingual admin: English, French, German, Spanish, Dutch

= Pro version =

A separate Pro package, with a free 14-day trial, adds:

* Balance: a card can be spent in several goes, in your shop and online
* Scan the QR code of a card with a phone to see its balance and deduct an amount, with a role for your staff
* The card emailed to the recipient on the date chosen by the buyer
* An amount chosen by the buyer, between the limits you set
* A reminder before a card expires
* Unlimited templates, and image fields in the editor (logo, product photo, QR code)
* A language for the plugin that differs from the language of the site, and priority email support

= Multilingual support =

The plugin interface is fully translated into:
French, English, German (Deutsch), Spanish (Espanol), Dutch (Nederlands)

= Security & GDPR =

* Generated PDFs stored in a protected, non-public directory
* Configurable auto-deletion of PDFs after N days
* Works with the WordPress tools to export and erase personal data

= Requirements =

* WordPress 6.0+
* WooCommerce 8.0+
* PHP 8.0+

= Bundled libraries and fonts =

* [FPDI](https://www.setasign.com/products/fpdi/about/) by Setasign — MIT
* [tFPDF](http://www.fpdf.org/en/script/script92.php) by Ian Back and Tycho Veltmeijer, based on FPDF by Olivier Plathey — LGPL
* [php-qrcode](https://github.com/chillerlan/php-qrcode) and [php-settings-container](https://github.com/chillerlan/php-settings-container) by Smiley — MIT
* [Liberation fonts](https://github.com/liberationfonts/liberation-fonts) 2.1.5 (Sans, Serif, Mono) by Red Hat — SIL Open Font License 1.1, see `fonts/liberation/LICENSE`

== Installation ==

1. Upload the `pdf-gift-card` folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** screen
3. Go to **PDF Gift Cards** in your WordPress admin menu
4. Create your first template, upload your PDF design, and drag & drop your fields
5. Associate the template with a WooCommerce product
6. Done!

== Frequently Asked Questions ==

= Does this work with any PDF file? =

Yes. Any PDF created in Canva, Adobe Illustrator, Affinity Designer or any other tool works as a base template.

= Can the customer fill in the recipient's name themselves? =

Yes. On every product associated with a template, the plugin adds a "Recipient's first name" field (required) and a "Personalized message" field (optional) above the Add to cart button. You can rename both fields and set the message length in **PDF Gift Cards → Settings**, where you can also offer an optional gift delivery date.

The values are shown in the cart and on the order screen in your admin. To print them on the card, open your template in the editor and place the "Recipient name" and "Personalized message" fields where you want them. They are not added to the WooCommerce emails: the card itself, attached to the email, carries them.

= Can the voucher code be entered as a coupon at checkout? =

Yes, since version 1.3.0, once you tick **Create a WooCommerce coupon for each gift card** in **PDF Gift Cards → Settings**. Each new card then gets a coupon with the same code: a fixed cart discount equal to the value of the card, single use, valid until the expiry date of the card. Any amount not spent in that purchase is lost (the Pro version keeps it on the card). The coupon is moved to the trash if the order is cancelled or refunded.

Cards issued before you ticked the option have no coupon: open **PDF Gift Cards → Gift cards** and click **Create coupon** on the card.

Without the option, the code only identifies the card, to be redeemed at your shop or venue, and the coupon field at checkout says it does not exist.

= How do I find a gift card and check whether it has been used? =

Open **PDF Gift Cards → Gift cards**. It lists every card issued, newest first, with its code, order, recipient, value, purchase date and expiry date. Search by code or by order number. When the card has a WooCommerce coupon, the Use column shows whether it has been used and in which order.

The PDF file is deleted after the retention period set in the settings (GDPR), but the card stays in the list.

= Can I change the code prefix? =

Yes, in **PDF Gift Cards → Settings → Gift card codes**: letters and digits, 10 at most, or nothing for codes without a prefix. New sites start with GIFT. Sites installed before version 1.3.0 keep BSPA until you change it. Cards already issued keep their code. Developers can also use the `ksgc_voucher_prefix` filter.

= Is the generated PDF attached to the WooCommerce order email? =

Yes. The PDF is automatically attached to the customer's order confirmation email.

= What if the customer buys several gift cards at once? =

Each unit gets its own card and its own code, all attached to the same email. The recipient and the message are the same for every unit of an order line: to make them different, add the product to the cart once per recipient.

= When is the card sent for cash on delivery orders? =

When the order is "Completed", because WooCommerce sets these orders to "Processing" before any payment. Developers can change the list of payment methods concerned with the `ksgc_pay_later_methods` filter. For bank transfers and cheques, move the order to "Processing" or "Completed" once you have received the payment.

= What happens if I refund an order? =

If the order is refunded, cancelled or fails, its cards are cancelled and their WooCommerce coupons go to the trash. If you refund only some items, choose their quantity in the WooCommerce refund screen: as many cards are cancelled, unused ones first. If the order is resumed, its cards become valid again with the same codes.

= How long are the PDFs kept? =

They are stored in a protected directory and deleted after the number of days you choose (default: 365). The PDF of a card that is still valid is kept until the card expires, so that the buyer can download it again. **Tools → Export Personal Data** and **Erase Personal Data** include the gift cards; cards that can still be used are kept.

= Can the buyer choose when the gift will be handed over? =

Yes. In Settings, enable "Delivery date": the product page then shows an optional date field. The PDF is still sent to the buyer right after the purchase. The chosen date can be printed on the card with the "Delivery date" field, and the expiry date can be counted from it instead of from the purchase date.

= Can I set the expiry date with my own code? =

Yes, without editing the plugin. Three filters are available, each receiving the order, the order item and the template:

* `ksgc_expiry_start_date` — the date the validity is counted from (delivery date or purchase date);
* `ksgc_expiry_date` — the final expiry date of each order item (return `null` to print none);
* `ksgc_field_values` — every value written on the card (changing `voucher_code` there only changes the printed code and QR code, not the code stored with the order).

The delivery date is stored on the order item as `_pcd_delivery_date` (YYYY-MM-DD). Example — 24 months after the chosen delivery date, or after the purchase:

`add_filter( 'ksgc_expiry_date', function ( $expiry, $order, $item ) {
    $start = KSGC_Generator::delivery_date( $item ) ?: $order->get_date_created();
    return $start ? ( clone $start )->modify( '+24 months' ) : $expiry;
}, 10, 3 );`

= Does it work with variable products? =

Yes, both simple and variable WooCommerce products are supported.

= Can I associate a product that is not published yet? =

Yes. The Associations screen lists draft, private, pending and scheduled products too, with their status. The template stays associated when you publish the product.

= Which product types can I associate? =

All of them, including bookable products from WooCommerce Bookings. Variations are not listed one by one: associate the variable product and every variation uses its template. To list fewer types, use the `ksgc_association_product_types` filter, for example `add_filter( 'ksgc_association_product_types', fn() => [ 'simple', 'variable' ] );`.

= Which languages can be printed on the card? =

Any language written with the Latin, Greek or Cyrillic alphabets: Hungarian (ő, ű), Polish (ł, ą, ś), Czech (č, ř, ů), Romanian (ș, ț), Turkish, the Nordic and Baltic languages, Greek, Russian, Ukrainian and more.

Text that the standard PDF fonts can write (English, French, German, Spanish…) is printed with Helvetica, Times or Courier, as chosen in the editor. When a text contains other letters, that text is printed with the matching Liberation font (Sans, Serif or Mono), bundled with the plugin. Liberation fonts have the same character widths as Helvetica, Times and Courier, so the layout of your template does not move.

Chinese, Japanese, Korean, Arabic and Hebrew are not covered by the bundled fonts.

= Can I use my own font? =

Yes, with a TrueType font file (.ttf) and two filters. `ksgc_unicode_fonts` sets the font file used for each editor font and style, and `ksgc_always_unicode_font` uses it for every text instead of only the texts the standard fonts cannot write. Put the file in your uploads folder or in your theme, not in the plugin folder, which is replaced on each update. Example:

`add_filter( 'ksgc_unicode_fonts', function ( $fonts ) {
    $dir = wp_upload_dir()['basedir'] . '/fonts/';
    $fonts['helvetica'] = [ '' => $dir . 'MyFont-Regular.ttf', 'B' => $dir . 'MyFont-Bold.ttf' ];
    return $fonts;
} );
add_filter( 'ksgc_always_unicode_font', '__return_true' );`

Styles are '' (regular), 'B', 'I' and 'BI'; a missing style falls back to the regular file. Fonts with PostScript outlines (most .otf files) are not supported.

= Is it compatible with WooCommerce HPOS? =

Yes, the plugin fully supports WooCommerce High Performance Order Storage (HPOS / custom order tables).

= What does the Pro version add? =

The Free plan allows 1 template with text fields, and includes the WooCommerce coupons and the Gift cards screen. The Pro version adds unlimited templates, image fields in the editor (logo, product photo, QR code), a language for the plugin that differs from the language of the site, and priority support. If you already have several templates, they all keep working.

== External services ==

This plugin does not send any data to an external service. PDF files, codes and QR codes are produced on your own server, and all scripts and fonts are bundled.

The "Upgrade to Pro" screen has a link to a payment page hosted by Freemius, our reseller. Nothing is loaded from Freemius unless you click that link. See the [Freemius terms](https://freemius.com/terms/) and [privacy policy](https://freemius.com/privacy/).

== Screenshots ==

1. Template list — overview of your gift card templates
2. Drag & Drop editor — place fields anywhere on your PDF
3. Field properties panel — font, size, color, alignment
4. Product associations — link templates to WooCommerce products
5. PDF preview — test with real product data before going live
6. Customer-facing gift card — what your buyer receives

== Changelog ==

= 1.4.0 — 2026-12-22 =
* New: the Upgrade page shows what the Pro version adds, with screenshots, prices and a free trial.
* New: actions and filters for developers: `ksgc_card_generated`, `ksgc_card_state`, `ksgc_qr_content`, `ksgc_coupon_help`, `ksgc_gift_fields_start`, `ksgc_gift_fields_end`, `ksgc_card_row` and `ksgc_cards_screen_top`.
* Changed: on the Gift cards screen, a single line presents the Pro version, and a request for a review appears once, after ten cards. Both answers close it for good.

= 1.3.1 — 2026-12-21 =
* Fix: Buying several units of a gift card now gives one card, with its own code, for each unit. Orders already processed are not changed
* Fix: For cash on delivery, the card is now sent when the order is completed, no longer before the payment
* Fix: Apostrophes and quotes in the recipient name and the message no longer get a backslash
* Fix: The recipient is now always asked for, including on pages served by a cache. "Add to cart" buttons in product lists now lead to the product page
* Fix: "Order again" keeps the recipient and the message
* Fix: Refunding only some items cancels the matching cards. A cancelled order that is resumed gets its cards back, with the same codes
* Fix: "Regenerate & Resend" keeps the previous card if the new one cannot be created, and refuses unpaid, cancelled or refunded orders
* Fix: In stores where prices are entered without tax, the coupon now takes off exactly the value of the card, tax included
* Fix: Two simultaneous payment confirmations can no longer issue two cards for the same purchase
* Fix: Downloads returned an empty file on some hosts
* Fix: The PDF of a card that is still valid is no longer deleted by the automatic clean-up
* New: Gift cards are included in the WordPress tools to export and erase personal data
* Improved: The Associations screen handles large catalogues and only saves what you changed
* New: Developer filters `ksgc_pay_later_methods` and `ksgc_available_fields`, action `ksgc_loaded`

= 1.3.0 — 2026-12-11 =
* New: Optional WooCommerce coupon for each gift card, with the code printed on the card: fixed cart discount equal to the value of the card, single use, valid until the card's expiry date. Moved to the trash if the order is cancelled or refunded. "Regenerate & Resend" gives the new code to the same coupon, which keeps its usage
* New: "Gift cards" screen listing every card: code, order, product, recipient, value, purchase date, expiry date, coupon use, PDF. Search by code or order number. Cards issued earlier can get their coupon from there
* New: Code prefix setting. New sites start with GIFT; existing sites keep BSPA until they change it. Filter `ksgc_voucher_prefix`
* New: Action `ksgc_before_coupon_save` to add restrictions to the coupon
* Changed: The value of the card is the price of the product before discount codes: a card bought with a discount code, or paid with another gift card, keeps its full value
* Changed: The GDPR clean-up deletes the PDF file but keeps the card in the list, so its code and value can still be checked

= 1.2.1 — 2026-12-11 =
* Fix: The gift card fields on the product page were labelled in French ("Prénom du bénéficiaire", "Message personnalisé") on sites in other languages. Default labels now follow the site language; labels you changed in the settings are kept
* Docs: FAQ on where the recipient name and message appear, and on the voucher code, which is not a WooCommerce coupon

= 1.2.0 — 2026-12-08 =
* Fix: Letters outside Western European languages printed as "?" on the generated card — Hungarian ő and ű, Polish ł, ą and ś, Czech č, ř and ů, Romanian ș and ț, Greek, Cyrillic… The standard PDF fonts only cover the Windows-1252 character set. Such texts are now printed with the bundled Liberation fonts, which have the same character widths as Helvetica, Times and Courier: the layout does not move, and texts that already printed correctly keep the standard fonts
* Fix (Pro): The QR code field printed nothing: a library the QR code generator needs was missing
* Improved: The QR code is generated in memory; no temporary file is written to the server
* New: Developer filters `ksgc_unicode_fonts` and `ksgc_always_unicode_font` to print the card with your own TrueType font
* Tested with WordPress 7.2 and WooCommerce 11.3

= 1.1.9 — 2026-12-04 =
* Fix: The Associations screen only listed published simple and variable products. Draft, private, pending and scheduled products are now listed too, with their status, so a gift card product can be prepared before it goes live
* Fix: Products of other types — such as WooCommerce Bookings bookable products — were missing from the Associations screen and from the preview product picker
* New: Developer filters `ksgc_association_product_statuses` and `ksgc_association_product_types` to choose which products are listed

= 1.1.8 — 2026-11-29 =
* New: Optional "delivery date" field on the product page (Settings › Front-office fields). The buyer still receives the PDF right after the purchase; the chosen date can be printed on the card and, if you wish, the expiry date is counted from it instead of from the purchase date
* New: "Delivery date" field in the template editor
* Improved: The recipient, message and delivery date now show with their labels on the order screen instead of internal keys
* New: Developer filters `ksgc_expiry_start_date`, `ksgc_expiry_date` and `ksgc_field_values` to set the expiry date or any value of the card per order item, without editing the plugin

= 1.1.7 — 2026-10-28 =
* New: Gift card validity can now end on 31 December of the year of purchase plus a chosen number of years. Several countries count the statutory validity from the end of the year of purchase rather than from the purchase date — in Germany the three-year limitation period starts on 31 December of the year of sale (§ 199 BGB), so "36 months" would expire a card bought in October two months too early
* New: Validity in months now goes up to 60 (previously capped at 24)

= 1.1.6 — 2026-10-27 =
* Fix: Customers who checked out as guests always got "Access denied" when clicking the download button on the order confirmation page. Downloads are now authorised by the WooCommerce order key, the same way guest order pages and WooCommerce downloads are
* Fix: The download handler called an admin-only function, so on the shop side the PDF response ended in a fatal error after the PDF headers had already been sent — the browser received an unreadable file ("Safari cannot open the document")
* Fix: System Information reported FPDI / FPDF and QR Code as missing even when the libraries were present, because the diagnostic ran before the autoloader was loaded
* Fix: The language selector was offered on the free plan although the setting only applies to Pro, silently doing nothing. It is now disabled and labelled as a Pro feature
* Fix: The "separate email" option was saved but never used anywhere. It is disabled until the feature ships
* Fix: A field drawn across the right edge of the template wrote outside the card; very narrow fields rendered one character per line
* Hardening: The PDF storage directory now also denies access under Apache 2.4 and blocks directory listing on Nginx
* Housekeeping: The daily cleanup task is now unscheduled when the plugin is deactivated

= 1.1.5 — 2026-10-27 =
* Fix: The "Get Pro" button led to the agency home page instead of the subscription page, leaving no way to start a trial or subscribe from the dashboard. It now opens the Freemius checkout, where the 14-day trial starts without a credit card
* Fix: Free plan limits were not enforced at all — image fields (site logo, product photo, QR code), the language override and the one-template cap were open to everyone. Templates and fields already in place keep working and keep generating cards; only new ones are now gated
* Fix: The free admin interface was pinned to English instead of following the WordPress locale, so the bundled French, German, Spanish and Dutch translations never showed
* Compatibility: Tested up to WordPress 7.1 and WooCommerce 11.2

= 1.1.4 — 2026-08-09 =
* Fix: Long text no longer overflows its field — a personalized message ran off the edge of the card instead of wrapping. Text fields now respect the width set in the editor and honour manual line breaks

= 1.1.3 — 2026-08-05 =
* Fix: The "Regenerate & Resend" button on the order screen did nothing — admin scripts were never loaded on the order edit screen (neither HPOS nor legacy storage), so the button had no JS handler at all
* Fix: No PDF was generated when an order went straight from "On hold" to "Completed" — the usual path for offline payments (bank transfer, cheque), which skips the "Processing" status a template is set to trigger on
* Fix: The PDF was missing from the order email — generation ran at priority 20, after WooCommerce sends its transactional emails at priority 10, so the file did not exist yet when the email went out
* Fix: Manual regeneration always resent the "Processing" email, even on a completed order
* Fix: The euro sign printed as "?" on the generated card, along with œ, typographic apostrophes and dashes — text was encoded to ISO-8859-1, while FPDF standard fonts expect WinAnsi (CP1252)
* Fix: The price field printed the line total, excluding tax and multiplied by quantity — a 50 € card ordered twice showed "100,00 €". It now prints the unit price including tax
* Fix: An empty recipient name no longer passes: the error notice did not actually block the add-to-cart, so cards could be generated without a recipient
* Improvement: Clear, actionable message when the uploaded PDF cannot be read (1.5+ object compression, password protection) instead of a raw library error

= 1.1.2 — 2026-08-05 =
* Fix: Templates could not be saved on MySQL servers ("Error while saving") — the templates table was never created because a LONGTEXT column had a DEFAULT value, which MySQL rejects (error 1101). Only MariaDB 10.2.1+ accepted it.
* Fix: dbDelta() could never apply schema updates — "CREATE TABLE IF NOT EXISTS" prevented it from detecting the table name
* Improvement: The schema version is now only recorded once the tables really exist, so a failed installation is retried instead of being silently marked as up to date
* Improvement: Admin notice and detailed SQL error message when the plugin tables are missing

= 1.1.1 — 2026-06-04 =
* Fix: Templates and data are never deleted on plugin uninstall
* Fix: DB migration (maybe_upgrade) now correctly runs on plugin update
* Fix: Editor upload button was non-functional due to a script timing issue
* Fix: PDF preview not rendering (PDF.js IIFE wrapper — import.meta syntax)
* Fix: Special characters and emoji icons corrupted in editor field list

= 1.1.0 — 2026-06-03 =
* Security: PDF filenames now use a random 24-character token (no longer guessable)
* Security: Temporary QR code files are now properly deleted after PDF generation
* Improvement: Error notification email subject now uses the site name dynamically
* Improvement: Upgraded PDF.js from 3.11.174 to 5.7.284 (bundled locally)
* Improvement: Replaced deprecated PHP filesystem functions with WP_Filesystem equivalents
* Fix: PHP syntax errors caused by escaped variables in admin class
* Fix: Removed load_plugin_textdomain() — auto-loaded since WordPress 4.6
* Compatibility: Tested up to WordPress 7.0 and WooCommerce 9.6

= 1.0.0 — 2026-05-14 =
* Initial release

== Upgrade Notice ==

= 1.4.0 =
New hooks for developers and a clearer presentation of the Pro version. Nothing changes in the way your cards work.

= 1.3.1 =
One card per unit bought, cash on delivery cards sent after payment, and other fixes on refunds, taxes and cached pages. Recommended for all users.

= 1.3.0 =
Gift card codes can now be used at checkout: tick "Create a WooCommerce coupon for each gift card" in the settings. New "Gift cards" screen listing every card and whether it has been used.

= 1.2.1 =
The gift card fields on the product page are now labelled in your site's language instead of French. Recommended for all users.

= 1.2.0 =
Hungarian, Polish, Czech, Romanian, Greek, Cyrillic and other letters no longer print as "?" on the gift card. Also fixes the QR code field (Pro). Recommended for all users.

= 1.1.9 =
Draft, private and bookable products can now be associated with a template. Recommended if your Associations screen looks empty.

= 1.1.8 =
Adds an optional delivery date chosen by the buyer, an expiry date counted from it, and filters to set the expiry date per order item.

= 1.1.7 =
Adds validity until 31 December of the year of purchase, as required in Germany, and longer validity periods.

= 1.1.6 =
Fixes gift card downloads failing for guest customers and a fatal error on the download link. Recommended for all users.

= 1.1.5 =
Fixes the non-working "Get Pro" button and restores the admin translations on the free plan. Recommended for all users.

= 1.1.4 =
Fixes long messages overflowing the gift card. Recommended for all users.

= 1.1.1 =
Important bugfix release. Prevents accidental data loss on update/uninstall. Recommended for all users.

= 1.1.0 =
Security and compatibility update. Recommended for all users.

= 1.0.0 =
Initial release. Install and start creating your first gift card template!
