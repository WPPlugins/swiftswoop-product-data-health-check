=== SwiftSwoop Product Data Health Check for WooCommerce ===
Contributors: swiftswoop
Tags: woocommerce, product data, gtin, google shopping, catalog audit
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Finds missing pictures, thin descriptions, prices of 0, missing weights, wrong GTINs and broken variations, with one list of what to fix first.

== Description ==

Shops grow product by product: imported from a supplier list, copied from an older product, added in a hurry before a market. Over the years gaps pile up: a product without a picture, a description of one line, a variation without a price, a weight nobody entered, a barcode with a typo. Each gap is small, but together they cost sales, break shipping rates and keep products out of Google Shopping, price comparison sites and AI shopping assistants.

Product Data Health Check reads every product and variation, runs 34 checks and gives each product a score from 0 to 100. The Fix list shows the products with the lowest score first, with exactly what is missing and how to fix it.

It does not change your product data, such as titles, texts, pictures, prices or stock. If you choose to ignore a check for a product, the plugin remembers that in a hidden field of the product. Nothing is sent anywhere.

= What it checks =

* **Pictures:** no product image, image file deleted from the server, image too small to zoom, no alt text, only one image.
* **Title and description:** no description, very short description, no short description, placeholder text such as "Lorem ipsum" or "TODO", titles in capital letters or too long, titles and descriptions copied from another product.
* **Price and stock:** no price, price of 0, sale price not lower than the regular price, sale ended but sale price still set, stock below zero, stock tracking on without a number.
* **Weight and size:** missing weight or dimensions (downloads, services and external products are skipped).
* **SKU and GTIN:** missing SKU, the same SKU on two products, missing GTIN/EAN/UPC/ISBN, GTINs with a wrong length or check digit, the same GTIN on two products. Reads WooCommerce's own GTIN field and the fields of Germanized, EAN for WooCommerce, Product GTIN for WooCommerce, Product Feed PRO and Yoast WooCommerce SEO, or any custom field you name.
* **Variations:** variable products without variations or with all variations switched off, variations with no price, variations set to "Any", variations that use a value the product no longer has, two variations with the same options, variations without their own picture.
* **Categories and brand:** products only in "Uncategorized", products without a brand when your shop uses brands.

= Features =

* **Catalogue score** and cards for products with problems, warnings and in good shape.
* **What to fix first:** every check with the number of products it affects, problems first.
* **Fix list:** filter by check, category, product type, score or name, and print or download it for whoever does the work.
* **Ready for AI shopping:** shows which products AI assistants such as ChatGPT, Gemini, Perplexity or Copilot can understand: a picture, a real description, a price and a category. Useful before you publish an llms.txt file.
* **Product health box** on the product screen and a score column in the product list. Saving a product checks it again right away.
* **Ignore** a check for a single product when it does not apply, and switch off checks your shop does not need.
* **Your limits:** shortest description, smallest image and longest title.
* **Large shops:** the scan runs in small steps, so tens of thousands of products never hit a time limit.
* **Exports:** print view, CSV, PDF and Word.
* **Help built in:** a short "How to use" box and a Help & FAQ tab with examples.
* **For developers:** filters to add checks, and `sws_pdh_product_health()` and `sws_pdh_ai_ready_ids()` for other plugins.
* Works with WooCommerce's order storage (HPOS) and the block checkout.
* Translated into German, French, Spanish, Italian, Portuguese (Brazil), Dutch, Polish, Japanese and Chinese (Simplified).

= Product Data Health Check Pro =

[Product Data Health Check Pro](https://swiftswoop.net/) fixes gaps in bulk with a preview and undo (alt texts, short descriptions, weights and sizes per category, SKUs, ended sale prices, GTINs from a CSV file), adds your own rules per category (required attributes, number of pictures, brand, fields), adds Google Shopping checks, keeps a score history, and scans by itself every night with a weekly report by email.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin under Plugins › Add New › Upload Plugin and activate it.
3. Go to Products › Health check and click "Start the scan".
4. Open the Fix list and start with the products at the top.

== Frequently Asked Questions ==

= Does the scan slow down my shop? =

No. It runs only while the Overview is open, in small steps, and reads products the same way the product list does. Your customers do not notice it.

= I fixed a product, but it still shows the old finding. =

Saving a product checks it again right away. If you changed it in another way, for example with an import, click "Check again" in the Fix list or scan again.

= My products have no GTIN. Do I need one? =

Branded products that you buy in usually have one on the packaging, and Google Shopping wants it. Products you make yourself have none: then switch the GTIN check off in Settings.

= Where do I enter a GTIN? =

In the product, under Inventory, in the field "GTIN, UPC, EAN or ISBN". If you use another plugin for GTINs, the health check reads its field too.

= Which products are checked? =

Published products and their variations. In Settings you can add private products and drafts.

= Does it change my products? =

It does not change your product data, such as titles, texts, pictures, prices or stock. It stores its results in two tables of its own. The only thing it saves with a product is the list of checks you chose to ignore for it, in a hidden field (_sws_pdh_ignored).

== Screenshots ==

1. Overview: catalogue score, what to fix first and how many products are ready for AI shopping.
2. Fix list: the products with the lowest score first, with what to fix.
3. Product health box on the product screen.
4. Settings: switch checks on or off and set your limits.
5. Help & FAQ with all checks.

== Changelog ==

= 1.0.3 =
* Changed: the plugin is now called SwiftSwoop Product Data Health Check for WooCommerce.

= 1.0.2 =
* Improved: the scan looks up duplicate SKUs, GTINs, titles and descriptions in small portions, so it needs little memory in large shops.
* Improved: the CSV export is written in portions too, and switching checks off is faster.
* Improved: CSV cells that start with a line break are protected against formulas.
* Fixed: a full scan no longer resets the date a duplicate description was first found.

= 1.0.1 =
* New: “?” help icons next to column headings, scores and other terms. Hover over, tap or focus one to see what it means. Translated into all nine languages.

= 1.0.0 =
* First release.
