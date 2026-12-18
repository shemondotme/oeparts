# Changelog — OeParts

All notable changes to this project are documented here.

## 2.4.0 — 2026-12-18

#### Added — keep parts of the live site during an import
- **Bring local work back without losing new orders.** The import wizard has a new choice, "Keep these parts of THIS site as they are". A kept part is not emptied, nothing of the package goes into it, and its default data is not put back. Pick Customers, Sales, Sales files, Invoicing, Marketing and Carts to keep every order, customer, part inquiry, contact message, invoice and newsletter sign-up that came in on the live shop after the copy was made, while the catalog, content and settings come from your local work. A kept part wins over a chosen one. What a kept part cannot work without is kept too, and the wizard says so.
- **Keep the live catalog activity.** A separate switch keeps the product reviews, the stock history and whether each product is in stock, while the products themselves come from the package. A product that sold out on the live shop stays sold out.
- **Command line.** `oeparts:migrate:import --keep=customers,sales,sales_files,invoicing,marketing,carts --keep-catalog-activity`. A part that cannot be kept (site basics, catalog, content) is refused before anything changes.
- **Shown before and after.** The confirm step marks the kept parts with their row counts, and the import report lists what was kept. The data check also reports kept rows that point at something the package no longer holds, such as an order line for a product you deleted locally.

#### Added — quotations, proformas and invoices (admin)
- **Live preview.** The new-document form shows the PDF beside it and redraws it as you type; nothing is saved by looking at it.
- **Start from a message.** Paste a chat message such as "95B121065 120€ / Shipping 125€ / Total 245" and the lines (and, when it names a saved client or a country of one, the client) are filled in for you to check. A "Total" line in the message is compared with the lines and a warning is shown when they differ.
- **VAT suggested from the client's country, never forced.** A client in your own country gets standard VAT, an EU client with a VAT number gets intra-EU supply, a client outside the EU gets export (0%). A treatment you choose yourself is not overwritten, and "Standard VAT" takes any rate, 0% included.
- **Quick lines and reuse.** "+ Shipping" and "+ Additional shipping" buttons, and "Reuse a line from a past invoice" (searches the last 300 documents), so a part that is not in the catalogue is typed once.
- **Per-line details.** Condition (new / used / refurbished), HS code, country of origin and weight, printed under the description in the document's language. Part no., unit, discount, availability and a line VAT rate moved into a collapsed "More options" so a normal line is description, quantity and price.
- **The number is shown before saving** ("INV-… assigned when you press Create") without using it up.
- **Unsaved drafts survive a refresh.** The form is kept in the admin's own browser (one slot per admin, 14 days, never sent anywhere); after a refresh or crash a banner offers "Restore it" or "Discard", and the copy is removed when the document is created.

#### Fixed — quotations, proformas and invoices (PDF and form)
- **Clients outside the EU/EEA and a few others could not be entered.** The country list held only the EU, EEA, UK, Switzerland and 20 others, and Country is required. It now lists every country.
- **The PDF printed the country code ("IL") instead of its name.** Custom invoices, order invoices and packing slips print "Israel".
- **Lithuanian and other accented letters printed broken** ("Laisvės alėja", "Žemaitis") because the PDF used the core Helvetica/Courier fonts. All PDFs now use DejaVu Sans.
- **Every free line printed "1 pcs".** The unit is no longer pre-filled.

#### Added — admin (orders)
- **Full freedom on the order edit page.** Any order status can be chosen, also going back (re-open a cancelled order, undo a shipment); the Change Status action asks for a reason, can email the customer or not, and can run the usual follow-ups (stock, card hold, refund queue, invoice number) or only change the label. Every field of an order can be corrected: order number, language of the emails, fees (urgent, handling), delivery method name and time, payment status, totals.
- **Items from the catalogue.** In the Items tab a part is picked by OEM number (details and price fill in), or a custom line is typed. Parts can be added or removed in every order status, with a choice to take them out of / put them back in stock.
- **Payments and refunds can be recorded by hand** on the order (part payments, part refunds), and deleted orders can be opened and restored from the "Deleted orders" filter.
- **Change log.** Every edit of an order field is written down with who, when, old and new value (new Change log tab); status changes are in the status history with their reason.
- **Recalculate totals** (edit page) and **Recalculate shipping, discount & VAT** (Items tab) refill the money from the items, destination, method and coupon.
- **Parcels (split / partial shipments).** New "Parcels" tab: each parcel has its own carrier, tracking number, date and the parts (with quantities) inside it. A part can leave in several parcels but never more than was ordered; the Items tab shows "Shipped x / y". A parcel can be emailed on its own (the shipping email then shows that parcel's carrier, tracking link and contents), and the order can be set to Shipped with the last parcel. The first parcel fills the order's own tracking number.
- **Placed date can be corrected** on the edit page (and is written to the change log).
- **Coupon usage follows the coupon.** Changing or removing the coupon of an order moves/removes its usage record, so usage counts and per-customer limits stay right.
- **Email the customer when the delivery or billing details changed.** A switch in the address section (off by default) sends the new details in the order's language (en, de, es, fr, lt) — only when the name, address or phone really changed.
- **Split permissions.** New "change order status", "edit order amounts" (money, payment status, invoice number, placed date, coupon, items) and "delete orders" permissions, granted to every role that could already edit orders; "edit payments", "delete payments" and "process refunds" now also decide who may record, change or delete payments and refunds on an order.
- **Bulk actions on the order list:** change status (any status, with reason), cancel orders, email tracking numbers, download invoices as one ZIP (up to 50, invoice numbers are assigned where missing).
- **VIES check** button on the VAT number of an order (fills the company name when empty).

#### Fixed — admin (orders)
- **Changing the country, coupon, shipping method or VAT-exempt on an existing order set every total to 0.** The totals now stay as they are until you press Recalculate totals.
- **Adding or changing a part left the old VAT on the order.** The VAT now follows the items at the rate the order already carried.
- **A duplicate invoice number gave a raw database error.** It now says the number is already used.

#### Added — payment links
- **One payment link for an order, a custom invoice or a free amount.** A link is a stable address, `/{lang}/pay/{token}`, that anyone can open from an email without logging in. The page shows what is due and a "Pay now" button; only that button (a POST) opens the payment page, so mail scanners and link previews that fetch the address never start a payment. The token is a public reference plus a signature made with the site's secret key, so the database alone cannot be turned into working links, and the same address can be rebuilt for a reminder. A link for an order stops at the moment the unpaid-order sweep would cancel the order; a link for an invoice or a free amount stays valid for 30 days (Settings > Store Operations > Orders Policy). The pages are `noindex`, not cached, listed under `Disallow` in robots.txt, and never name the payment provider; they are written in English, German, Spanish, French and Lithuanian.
- **Paid by link means settled by itself.** An order paid through its link goes through exactly the same path as a checkout payment (status, invoice number, confirmation email). A custom invoice gets the payment recorded on it (a part payment leaves it "partly paid"). A free-amount link is marked paid and the admins get a bell notification. Every press of "Pay" after the hosted page may have expired opens a new payment order, and a payment on any earlier one still settles the link; if the same link is somehow paid twice, only the first is booked and the admins are told to refund the second. A payment that does not cover the amount, or is in another currency, is never booked.
- **Orders: "Send Payment Link" and "Copy Payment Link"** on an unpaid order's page in the admin (emails the customer a secure link with an optional personal note, and leaves a note on the order). The customer's account page of an unpaid card / Paysera order has a "Pay now" button, so a customer who left the payment page can finish from there.
- **One payment reminder for an unpaid order.** A few hours before the unpaid-order sweep would cancel it (6 hours by default), the customer gets one email: a "Pay now" button for a card / Paysera order, the bank details and the payment reference for a bank-transfer order. Each order is claimed before it is emailed, so an hourly run can never remind twice; a customer who already uploaded proof of a transfer is left alone; a payment kind whose limit is 0 (never cancelled automatically) is never reminded. Switch it on or off, and set the lead time, under Settings > Store Operations > Orders Policy (on by default).
- **Custom invoices: the online payment link can be created for you.** With the payment method "Online payment link" and the address field left empty, a link for the balance still due is made when the document is emailed, and the same link goes into the PDF and every payment reminder; the payment is booked on the invoice by itself. A pasted address still works exactly as before and is used as it is. "Copy payment link" on the invoice gives you the link to send some other way. A draft that is only previewed never creates a link, and a part payment recorded later makes the link ask for the new balance.
- **Payment Links page** (Commerce > Payment Links): every link with what it is for, the amount, its status, how often it was sent and when it stops working; create a stand-alone link (a deposit, a one-off charge) and copy it, email it or cancel it. It follows the existing "payments" permissions (view to see, edit to create, send and cancel); a link is never deleted.

#### Added — admin (Media Library)
- **One Media Library for every module, with nested folders.** Content > Media Library replaces the flat "Media Files" list. Files are organised in folders that can be nested up to 6 levels deep (create, rename, move, delete an empty folder; drag a folder or a file onto another folder). A fresh install and every update start with the module folders Products, Blog, Pages, Brands, Branding (logo & favicon), SEO & Social, Documents, Videos and Unsorted; the built-in folders cannot be moved or deleted, but can be renamed. Existing files are sorted into them by where they are used (a brand's logo into Brands, a blog post's featured image into Blog, a page's into Pages, a share image into SEO & Social, everything else into Unsorted). Folders are virtual: the file stays where it is on disk, so moving a file between folders never changes its address and cannot break a page, an image link or a search listing.
- **Not only images any more.** The library takes PDF, Word, Excel, CSV, text, ZIP and MP4 files besides JPEG, PNG, GIF and WebP. Limits: 5 MB for an image (it is still re-encoded and optimised as before), 50 MB for a document or archive, 500 MB for a video; they can be changed with `OE_MEDIA_MAX_IMAGE_KB`, `OE_MEDIA_MAX_DOCUMENT_KB` and `OE_MEDIA_MAX_VIDEO_KB`. Every file is checked by its extension, its real content type and its first bytes (a "PDF" that is not a PDF, `shell.php.jpg` and scripts, HTML, SVG and executables are refused).
- **Drag-and-drop upload that handles large files.** Drop files anywhere on the library (or onto a folder) or press Upload. A file is sent in 8 MB pieces, each retried up to three times, so a 500 MB video no longer has to fit in one request, and a dropped connection only costs one piece. Abandoned uploads are cleaned up after 24 hours. The server limits (1 GB in nginx and PHP-FPM) already allowed this.
- **Search, filter, bulk actions and a detail panel.** Search by name, title or alt text (inside a folder it also looks in its subfolders), filter by type, sort, switch between grid and list, select several files to move or delete them. The detail panel edits the name, title, alt text and caption, shows the address, size, dimensions and **where the file is used**, and moves the file to another folder. A file that is still a page's or post's featured image, a brand logo or a share image is kept when you delete it, with a message that says where it is used.
- **Pick from the library in every form.** The featured image of pages and blog posts, a brand's logo, the share (Open Graph) image of pages, posts, brands, models and products, and the site logo, favicon and default share image in Settings now use a picker that opens the library (in the module's own folder), lets you upload on the spot and selects the file you just uploaded. What is stored is unchanged (the media id, or for the three settings the file's path), so nothing on the storefront changes.
- **Insert images from the library into page and blog text.** The text editor of pages and blog posts has an "Insert from media library" button, and images added with the editor's own attach button are stored through the library (same safety checks and optimisation, filed under Blog or Pages). Inserted images use the site-relative address, so they survive a change of domain.
- **Product pictures are in the library too.** Every picture of a product shows up in Media Library > Products (named by the product's OEM number), and the product's "Add Image" field now opens the library: choose a file or upload one on the spot (max 5 MB, was 4 MB). The pictures themselves are not touched: they stay in `product-images/` with their thumbnails and medium versions, the storefront, the sitemap and the catalog export read exactly what they read before, and nothing is renamed or moved. Files uploaded into the Products folder are stored in `product-images/` as well; a picture chosen from another folder (a blog image, say) is copied into `product-images/` when the product is saved and the original stays where it was. A picture used by a product cannot be deleted from the library; deleting an unused one also removes its generated thumbnail and medium files. After the update, run `php artisan media:sync-product-images` once (add `--dry-run` to only count) to list the existing product pictures in the library; it only adds library rows and is safe to repeat.

- **Cleaner Media Library and picker.** The New folder box was broken (squeezed, no padding) and is now a proper dialog with a clear error when the name is empty. Delete questions use the same styled dialog instead of the browser pop-up. Search has an icon, grid/list is a switch, tick boxes appear on hover, other files show their type (PDF, MP4), the detail panel has a fixed Save/Delete bar, a dimmed background and closes with Esc, and Copy confirms with a tick. The picker window has the same look, shows folders with icons and marks the file that is selected now.

#### Fixed — admin
- **Deleting an admin account deleted the media rows they uploaded.** The uploader link was "delete along" and could not be empty; a page or brand that used one of those files lost its image. It is now "set empty" (the file stays, the uploader shows blank), which also lets the library list files that no admin uploaded (product pictures).
- **Saving a media file's caption failed.** The edit form had a Caption field, but the database never had the column. The column is added.
- **Deleting a media file that was in use was only checked in one place.** The check (page, post, brand, share image) now lives in one service used by the library, the picker and the bulk delete.
- **The payment-proof cleanup could delete proofs that belong to a payment.** The lookup of which proofs a payment still points at failed on every run, and after a failed lookup only the first file checked was protected. The lookup now works, and if it ever fails every proof is kept for the whole run.
- **Brand list: the logo was an unnamed link** for screen readers. It is now a plain picture with the brand name as its text; the name next to it opens the brand.

#### Changed — checkout
- The Paysera calls moved out of `PaymentService` into their own `PayseraGateway` so orders, invoices and free-amount links share one implementation. Checkout behaves exactly as before.

#### Changed — admin
- **Site export and import carry the folders.** The media group now includes the folder table, so an exported site keeps its folder structure.
- **Media permissions.** "view media" opens the library, "upload media" allows uploading, editing details and managing folders, "delete media" allows deleting files and empty folders.
- A custom invoice set to "Online payment link" no longer requires an address (see above); an address that is typed must still be a real URL.

#### Technical
- The automatic checks pass in full again (PHP 8.3 / 8.4 / 8.5, MySQL and MariaDB, static analysis, browser tests). The browser tests now create their own records (`E2eFixturesSeeder`) instead of relying on a developer's database, and can run without Docker (`OE_E2E_ARTISAN`, `OE_E2E_BASE_URL`).
- New tables `payment_links` and `payment_link_attempts`, new column `orders.payment_reminder_sent_at`, three new settings (`orders.payment_reminder_enabled`, `orders.payment_reminder_hours_before`, `orders.payment_link_validity_days`). All additive and reversible; the two tables are registered with the site export / import (Sales group, personal data blanked or pseudonymised) and as never-prune tables. New scheduled command `oeparts:orders:remind-unpaid` (hourly).
- New table `media_folders`; `media_files` gets `folder_id`, `kind`, `title`, `caption`, `width` and `height`, and its `uploaded_by` key is now "set empty when the admin is deleted" instead of "delete along" (two additive migrations, both reversible). The folder table is part of the Media group of the site export / import. New command `media:sync-product-images` (run once after the update).

## 2.3.9 — 2026-11-26

#### Fixed — storefront (mobile)
- **Tapping the cart button on a phone no longer breaks the screen.** The small basket preview under the cart button was a 380 px panel hung off the button's right edge, and on a phone that button sits well inside the screen, so the panel ran off the left side (the "DOC · BASKET" header and the item rows were cut off). Below the `sm` breakpoint the panel now spans the full width right under the header; from `sm` up it is unchanged. On touch screens the preview also no longer pops open by itself when you tap the button (a tap emulates "hover"); the tap just opens the cart page. The preview that appears for five seconds after "Add to cart" still shows, now at full width.

#### Changed — storefront
- **Every carrier list on the shop now comes from Carriers in the admin.** The cart's "EU shipping · carriers" strip (was hard-coded DHL / DPD / GLS), the "Trusted carriers" ledger of the shipping section (was a separate list typed into the section), the footer's shipping badge (a typed subtitle) and the product page's delivery FAQ (DHL, DPD or GLS inside the text, in five languages) all show the carriers that are switched on under Carriers, in that list's order. Switch a carrier off, rename it or drag it to another place and the shop follows at once; with no active carrier the strip, ledger and badge subtitle are left out and the FAQ says "partner carriers". The section's own "Carriers" field and the footer's "Shipping Badge — Subtitle" field are gone from the admin, since they no longer do anything. Text typed into pages, FAQs and blog posts that names carriers is content and is not changed by this.
- **No "scroll to top" button on the cart and checkout pages.** It sat on top of the sticky checkout bar and the pay buttons on a phone. It is gone from the cart, the checkout steps, the payment page and the thank-you page, and stays everywhere else.
- **A fresh install starts with six carriers switched on.** DHL, DPD, GLS, FedEx, UPS and Omniva are active, LP Express and Venipak are kept for their tracking links but off. An existing shop keeps whatever is set under Carriers; nothing changes there on update.
- **Page numbers look the same everywhere.** Every list already used the blog's numbered ledger, but each page wrapped it differently: the brand and model pages had no divider line above it, and in My account (orders, refunds) it sat inside the table card on a tinted strip with a second border. All of them now use the blog's wrapper (a rule above, the same spacing), and in My account it sits below the list, outside the card, on desktop and mobile alike.

## 2.3.8 — 2026-11-23

#### Fixed — checkout
- **Customers could not reach the Paysera payment page.** After pressing Pay, the shop sends the browser to a Paysera link, and that link passes the browser on to Paysera's hosted payment page (checkout-payment-collection.paysera.com). The shop's security header (Content-Security-Policy, `form-action`) allowed only the first address, so Chrome blocked the second step and the customer stayed on the checkout page with nothing happening. Orders were created and Paysera accepted them, but nobody could pay. The header now also allows the hosted payment page (and Paysera's own addresses in general), and a test checks that both steps are allowed.

#### Changed — admin
- **The page guard of 2.3.4 is removed.** The automatic reload of a blank or half-drawn admin page, the page-size header and the report of incomplete pages (`/admin/diagnostics/page-integrity`) are gone, together with the separate `slow-admin` log file: the slow-request log writes to the normal log again, as before 2.3.4. The switch "Fast page switching in the admin" (Settings > Performance) stays, so a site that sees such pages can still turn single-page navigation off.

## 2.3.7 — 2026-11-22

#### Fixed — search and SEO
- **A part number that does not exist no longer ties up the database for a minute.** The page of an unknown number falls back to a substring ("partial") lookup, and on a catalogue of 1.7 million parts that lookup ran for 5 to 80 seconds (the local copy's MySQL was even killed by a dozen of them). The 6 second limit added in 2.3.5 covered the lookup itself but not the COUNT(*) that a paginated page runs first, and that count was the slow part. The whole partial lookup now runs under a MySQL session time limit (MAX_EXECUTION_TIME 6 s, restored afterwards), so both statements are bounded; a lookup that hits the limit counts as "no partial hit" and the visitor or crawler gets the normal "no results" page (404). Search Console listed hundreds of such old numbers as "Server error (5xx)". MariaDB and SQLite have no such variable and behave as before.
- **Two kinds of address no longer eat the crawl.** robots.txt now disallows `?auth=` (the Sign in / Register links open a dialog on the page they sit on, so `/en?auth=register` is the home page again) and `?PageSpeed=` (an address a page-speed module on the server hands to browsers without JavaScript). Search Console listed both as separate pages. The Sign in and Register links in the footer and on the sitemap page also carry rel="nofollow".

## 2.3.6 — 2026-11-21

#### Fixed — SEO
- **Every page existed twice: once under an `/index.php/` prefix.** A request for `/index.php/fr/parts/A3094210211` reached the front controller and answered with the page itself (a 200), and Search Console listed such addresses (with clicks). They now redirect permanently (301) to the clean address, query string kept, and `/index.php` on its own goes to the home page. Only GET and HEAD are redirected, so a form that posts to such an address keeps working.
- **The company's address in the structured data is an address.** The home page's Organization carried it as one line of text; it is now a `PostalAddress` (street, post code, city, country, split out of the line you type under Settings > Company) and the Organization also names the shop's e-mail address. A line that does not split cleanly stays plain text, and nothing is invented.

#### Fixed — sitemap
- **"Regenerate sitemap now" no longer leaves a half-written sitemap on a very large catalogue.** The queued job is cut off at the queue's one-hour limit, and a catalogue of 1.7 million parts needs about an hour from the command line (the queued run failed at the hour mark on 2026-11-19 and 2026-11-21). Above 800,000 active parts the job now says so in the admin bell and leaves the files alone; the nightly schedule builds the sitemap with no time limit, or run `php artisan sitemap:generate` on the server. The limit is `queue.sitemap_product_limit` (`OE_SITEMAP_QUEUE_PRODUCT_LIMIT`, 0 turns the check off).

#### Fixed — site import
- **An import no longer stops because visitors searched while the way back was being copied.** Just before it closes the site the import re-counts every table of the way back, and any growth stopped it ("not ready to confirm"): on a shop with traffic `search_logs` always grew, so the site had to be put in maintenance mode first. Logs, snapshots, sessions, caches and queue tables are no longer compared; business tables still are.
- **A command-line import is much faster on a large site.** Each step re-reads the package segment of a big table from its start, so the step length matters: it was 10 seconds and is now 15 minutes on the command line (a browser run keeps its short steps). A 5 million row site imported in 25 minutes instead of an estimated three hours.

## 2.3.5 — 2026-11-21

#### Fixed — SEO
- **The product data on the OEM part pages was invalid for Google.** The structured data of `/{lang}/parts/{oem}` and of the "no results" page was written with the key `@@context` instead of `@context` (a raw PHP block in a template is copied as it is, so the doubled `@` was printed). About 1.7 million pages therefore carried structured data that search engines ignore. It is now correct, and a test reads every template so the mistake cannot come back.
- **The product in that structured data is complete.** Each listed part now also carries its part number (`mpn`), an image and its condition, like the product page does.
- **The price in the page title is the price on the page.** `{min}` and `{max}` in the title and description templates quoted the stored net price ("From EUR 44.26") while the page and its offer showed the VAT-inclusive price (EUR 53.55). They now follow the shop's price display setting.
- **Blog pages 2 and up can be crawled and have their own title.** robots.txt blocked every `?page=` address, which hid the older posts from crawlers; the blog list is now allowed (all other `?page=` addresses stay blocked). Page 2 onwards no longer repeats page 1's title and description word for word ("... — Page 2").
- **Better titles for the blog and the contact page** ("OEM Part Number Guides & Buying Advice", "Contact OeParts: Orders, Sourcing & Support"). The page headings stay as they were. Translated into de, es, fr and lt.
- **Blog pictures declare their size** (width and height) in the list and in the related posts, so the page does not jump while they load.

#### Added — SEO
- **"About part ..." paragraph on an OEM part page.** A short text built only from the part's own data (brand, name, number of offers and price range, condition, delivery time and cross-reference numbers) so these pages stop being nearly identical. A sentence is left out when its data is missing.

#### Fixed — storefront
- **The footer no longer lists pages twice.** Pages switched on for the footer in the admin (Privacy Policy, Terms of Service, Returns Policy, Shipping Information, Cookie Policy, About) were appended after the same links the footer already shows. A page or footer menu entry that points at an address already linked is now skipped.
- **Payment wording.** The footer and the checkout name the ways to pay (Visa, Mastercard, Apple Pay, Google Pay, bank transfer) and no longer name the payment provider, Amex or SEPA badges.
- **Delivery wording** in the footer badge and the part page FAQ names the carriers the shop uses (DHL, DPD, GLS).
- **A search for a very common number no longer ends in a server error.** The substring lookup can fail or run long on a catalogue of this size; it is now cut off after 6 seconds and the visitor gets the normal "no results" page.

#### Added — storefront
- **IBAN in the footer's Contact column**, taken from Settings > Payment (shown in groups of four, hidden while it is empty).

## 2.3.4 — 2026-11-19

#### Fixed — admin
- **The admin now records evidence when a page reaches the browser incomplete.** Each admin page announces its real size (a Server-Timing header); the page guard compares it with the bytes the browser received and, when they differ, writes one line to storage/logs/slow-admin-*.log with both numbers and the protocol (HTTP/1.1, h2, h3) — numbers only. The slow-request log (added in 2.3.0) never wrote anything for admin pages: panel pages bypass the web middleware group it was in, and its warnings were dropped by LOG_LEVEL=error. It now runs on the panel and writes to its own log.
- **A blank or half-drawn admin page after a menu click is now loaded again by itself.** The admin swaps the next page in place; when that page arrived damaged (a white content area, a menu with missing icons, or a loading bar that ended with nothing under it) you had to press reload. A small guard now notices a page without the admin layout and loads it again as an ordinary page (at most 3 times in 30 seconds), and opens the target as an ordinary page when a switch has not finished after 45 seconds.
- **SEO Health and the Manufacturers list no longer wait for the counting after an update or a cache clear.** Their catalogue-wide figures (about two minutes on a million-product catalogue) are now counted in the background every hour (`oeparts:cache:warm-admin`) and within a minute of "Clear Application Cache" (or the Health Check cache clear), and replaced only when the new figures exist.
- **New switch "Fast page switching in the admin"** (Settings > Performance, on by default). Off, every menu click loads a full page: a little slower, and nothing is swapped in place.
- **Migration > Packages: a deleted package leaves the list at once**, without a reload (the table redrew from the rows it had read before the delete).
- **Migration > Share links: closed links can be taken off the list.** Each used, expired or revoked link has a Remove action, and "Remove all closed links" clears them in one go. A link that can still be used has to be revoked first. Removals are written to the history.

## 2.3.3 — 2026-11-18

#### Added — SEO: languages in search, live sitemap updates
- **New setting "Languages in Search"** (SEO Control Center). Tick the languages that may appear in Google; one list drives the page's robots tag, the hreflang tags and the sitemap, so they cannot contradict each other. A language left out stays usable through the language switcher but is served with `noindex, follow`, left out of the sitemap and not listed in hreflang. With every language ticked (the default) nothing changes.
- **The blog and pages sitemap files are rebuilt about 20 seconds after a post or page is saved** (setting "Update the blog and pages sitemap when a post or page is saved", on by default), instead of waiting for the nightly run. The big product files are untouched.
- **New products reach the sitemap the same day.** A small `sitemap-recent.xml` lists the OEM numbers with a product added in the last 7 days (up to 5,000), uses the same URLs as the big product files and is rebuilt about 2 minutes after a product is added or switched on. The big files stay with the nightly run.
- **A post or page scheduled for later is added to the sitemap when its time arrives** (a check every 5 minutes, `sitemap:publish-scheduled`), not only at the next nightly run.
- **New button "Rebuild blog, pages and brands only"** next to "Regenerate sitemap now": a few seconds instead of the hours a full build takes.
- **The sitemap no longer lists an empty car-models file** (a catalogue organised by brand only), and an old one is removed on the next run. Deleted products no longer appear in the cross-reference sitemap.
- **An outdated `http://` site address is upgraded to `https://`** in the sitemap when APP_URL is https on the same host.

#### Fixed — admin
- **A switch turned off in Settings now really turns the feature off.** An off switch is saved as the word "false", and PHP treats that word as true. Two things went wrong: the settings page showed the switch ON again when reopened (and saving again quietly switched it back on), and the shop itself read the setting as ON — so for example the coupon box in the cart, the announcement bar, custom CSS, the stats section, maintenance mode and automatic security updates stayed on after being switched off. Switches are now read as real on/off values, both on the settings pages and everywhere the shop asks for them.
- **The SEO Health page no longer hangs on the first open.** Its catalogue-wide counts (translation coverage, on-page audit, feature adoption) were recalculated in the request every 5 minutes, which took up to ~48 s on a 1.7M-product catalogue and then loaded fast on reload. They now use stale-while-revalidate (`Cache::flexible`), so a request after the 5-minute mark gets the last result immediately and the refresh runs after the response.
- **The Manufacturers list no longer takes ~8 s to open.** The Products column ran a COUNT over the whole products table for every row (twice); it now uses one cached GROUP BY (`Manufacturer::productCounts()`, stale-while-revalidate). The column is no longer sortable. The SEO Audit link scan uses the same stale-while-revalidate cache.

#### Changed — blog
- **Pagination no longer overflows its box and the arrow buttons no longer cover the bottom border.** It shows the first page, the last page and the current page ±2 with "..." for gaps (at most 7 tiles), and the range box and tiles fill the line on narrow screens.
- **Blog thumbnails keep their colours and the image shape.** The list and the related-posts cards no longer force a grey filter (colour only on hover) or crop the 1200x630 image to a 4:3 box.

#### Fixed — homepage copy
- **The "Free Returns" badge in the shipping section contradicted the Returns Policy** (change-of-mind returns are paid by the customer). It now reads "Clear Return Policy" in all five languages.
- **The workshop banner no longer claims "ISO 9001".** The ISO line appears only when an ISO number is entered under Settings > General, and then shows exactly that value. "OEM-authorised distributors only" and "next-day arrival" were replaced with wording that matches the FAQ and shipping pages (verified suppliers with documented sourcing; same-business-day dispatch before the cutoff). The banner template also no longer errors when a section has no `button_url`.
- Section copy elsewhere was aligned with the policy pages: 32 countries served (was "27"), carriers DHL/DPD/GLS only, trust bar no longer promises "1-5 days", and the unverifiable "10,000+ professionals" newsletter line was removed. These are content edits (see `oeparts-lt/seo-fixes/homepage-copy-fix.php`), not code.

#### Fixed — SEO
- **Product pages in a language the product has no name in were near-duplicates of the real page.** A part that only has its original (often German) name was served under /en, /fr, /es and /lt with that same text and its own canonical URL. Those pages now point their canonical to the page in the language the product really has, and x-default is the same URL on every variant (it used to differ from page to page).
- **A brand with no active parts was an indexable, empty page.** It now answers `noindex,follow` and stays out of the sitemap until its first part is added, then returns to normal by itself. A robots choice saved on the brand still wins.
- **The site name was added twice to CMS page titles** ("… | OeParts · OeParts"), and a long blog title could be pushed past what a search result shows. The name is added only when the title does not already contain it and, for blog posts, only while the whole title stays within about 60 characters.
- **The contact page description was too long for search results** in every language; shortened.
- **A product page whose automatic description came out as one short sentence now gets a closing sentence** ("Order this genuine OEM part online from OeParts, with delivery across Europe.", in all five languages), so the search snippet is long enough to be useful. A hand-written description is never changed.

#### Fixed — Speed
- **Brand pages of big brands took many seconds to start.** The page counted every part of the brand (a million rows for the largest) and sorted them on every visit. The total and the page's rows are now cached together and refreshed whenever a product changes.

#### Fixed — Translations
- **Interface phrases such as "Skip to main content", "Trusted Carriers", "Free Returns", "Call now" and the VAT messages appeared in English on German, Spanish, French and Lithuanian pages.** Translation files for those four languages were added.
- **A homepage heading ending in "?" or "." got a second full stop** ("Can't find your part?."). The decorative stop is now added only when the heading does not already end in punctuation.

## 2.3.2 — 2026-11-17

Patch release. **Update straight from 2.3.1** (or any version from 2.0.0). It applies no database changes; nothing in your products, orders, invoices, payments or customers is changed or removed.

#### Fixed — Settings
- **Pictures chosen on a settings page (default share image, logo, favicon) were not saved.** The uploaded file is now stored and its path saved.

#### Fixed — SEO Control Center
- **The page timed out on shops with a very large sitemap.** URL counts of big files are now estimated from a sample (shown with "about" or "~"), so the page opens instantly.

#### Fixed — SEO
- **Blog posts advertised every language in hreflang even when only English existed.** A post now lists only the languages it is really translated into, and a page in an untranslated language points its canonical URL to the English version.

## 2.3.1 — 2026-11-12

Patch release. **Update straight from 2.3.0** (or any version from 2.0.0). Fixes found while checking the SEO toolkit on a copy of the live shop, plus security updates to third-party packages. It applies no database changes; nothing in your products, orders, invoices, payments or customers is changed or removed.

#### Please check after updating
- **Regenerate the sitemap once** (SEO Control Center, or wait for the nightly run) so it drops the extra language copies of products.

#### Fixed — SEO
- **Page titles and descriptions showed characters such as `&amp;` or `&#039;`** in the browser tab and in search results. They are decoded once and escaped once.
- **Product pages all carried the same generic description.** A product now uses its own description, or the automatic text built from its own facts.
- **The automatic product text no longer leaves empty phrases** (for example "fits  vehicles") when a product lacks a brand, number or fitment: a sentence about a fact the product does not have is dropped.
- **The products sitemap listed a copy for every language even when the product had no translation**, which made it several times larger than needed. Only languages the product really has are listed.

#### Fixed — Media
- **Media file addresses could contain a double slash** (`https://oeparts.lt//storage/...`) when the site address was saved with a trailing slash. The slash is now ignored.

#### Changed
- Long scheduled SEO jobs run in the background, and the sitemap job gets an hour instead of ten minutes.
- Slow admin requests are logged (with the number of queries and the slowest one) to help trace a slow panel.
- Security updates to third-party PHP and JavaScript packages that were flagged as vulnerable.

## 2.3.0 — 2026-11-11

Minor release. **Update straight from 2.2.0** (or any version from 2.0.0). A much bigger **SEO toolkit**. It applies 6 small additive database migrations (new columns on redirects, pages, blog posts, brands and car models, and two new tables for Search Console history and AI crawler visits); nothing in your products, orders, invoices, payments or customers is changed or removed.

#### Please check after updating
- **Make sure the scheduler cron is running.** It now runs the daily SEO audit (06:30), the Search Console snapshot (05:45) and a weekly check of links to other websites (Sunday 03:30).
- **Set a default share image** in the SEO Control Center; the SEO Audit flags it when missing. The new **SEO Setup Guide** walks through the key settings.
- **Search Console history** needs the connection to have the `webmasters` scope.
- New options (thin-content noindex, AI-crawler tracking, audit alerts) can be switched off in the SEO Control Center.

#### Added
- **SEO Audit**: a prioritised list of fixable problems with links to fix them, run daily with alerts for critical ones; broken-link, orphan-page, buried-post, redirect-loop and external-link checks; share-card completeness.
- **Page and blog editors**: focus keyword with on-page content analysis, share-card preview in any language, an SEO score column in the lists, and per-page SEO text, robots, canonical and social settings for brands and car models, plus vehicle schema.
- **Redirects**: wildcard/regex rules, 410 Gone, groups and expiry (filters, bulk actions, CSV columns), and 410 and pattern rules in the CSV import and the 404 log.
- **Sitemap**: hreflang language alternates with x-default on every entry, per-group switches, optional thin-content noindex, files closed before 50 MB.
- **AI Crawlers** page (daily visits per crawler next to the robots.txt policy), a live site overview in `llms.txt`, editable extra `robots.txt` rules.
- **Search Console**: daily totals stored and shown as a trend on the SEO Health Dashboard.
- **SEO Setup Guide**, and export/import of SEO Control Center settings as a file (no secrets or site-specific values).
- Product schema: VAT-correct offer prices, warranty and fitment, one home entity graph.

#### Fixed
- Sitemap host pinning (no more `localhost` URLs), canonical/hreflang consistency, 301s on renamed slugs, listing hygiene and robots gaps.
- The 410 page says "removed" instead of "not found" in all five languages.
- A copied site no longer emails real admins SEO alerts; brand and model SEO texts are part of the domain rewrite on migration.
- Removed boilerplate FAQPage JSON-LD and an apostrophe bug in the zoom image text.

## 2.2.0 — 2026-10-24

Minor release. **Update straight from 2.1.0** (or any version from 2.0.0). **Site migration**: move a whole shop to another server with one encrypted `.oeparts` file, from the admin panel, the web installer or the command line, with a way back at every step. It applies 2 small additive database migrations (a table for one-time download links, and two new permissions); nothing in your products, orders, invoices, payments or customers is changed or removed.

#### Please check after updating
- **Open System → Migration.** It needs the new "export migration" / "import migration" permissions, which super admins have. Nothing is exported, imported or replaced until you start it.
- **To run a "freeze" export from the admin page**, add `migration` to your queue worker command (`--queue=migration,critical,default,low`) and restart the worker. Without it the page shows the exact command to run on the server instead.
- **Nothing else changes on a site that does not use the new feature.** The new settings are optional and are listed, commented out, in `.env.example`.

#### Added — System → Migration
- **Export a whole shop** in five steps (what, which parts, how, protect it, review): a live copy while the shop keeps running, or a "freeze" copy for the day you switch servers. The file is locked with a passphrase nobody can recover, and passwords and API keys are left out unless you choose to include them.
- **Import a shop** in six steps, from a file in the server's folder, from a one-time link, or from your computer (small files). It tells you in plain words what it found and what it will replace, asks you to type `REPLACE` and your password, makes a recovery point first, and can put the site back if anything goes wrong. A run that was stopped (a restart, a closed tab) carries on from where it stopped.
- **One-time download links** (Share links tab): the other site pulls the package straight from this one; the link works once, can be switched off, and never carries the passphrase.
- **Packages, History and Limits tabs**, and **Site mode** (System → Site mode): a moved-in copy starts in "quarantine" (sends no email, takes no payments, hidden from search engines) until its launch checks pass, then one button makes it live.
- **Command line**: `oeparts:migrate:export | import | inspect | fetch | share | list | limits | cancel | unfreeze | report`, and `oeparts:instance:status | readiness | go-live | release | rewrite-domain`.

#### Added — The web installer
- A second start card, **"Import an existing site"**, brings a whole shop across on a new server without any other tool. The import belongs to the browser that started it; another browser is refused.

#### Fixed — Security and safety
- **The product-image downloader now checks every address a name resolves to** and connects to the one it checked (a name could resolve to an internal address after the check).
- **A finished import is never rolled back by a failing closing step**, and an unwritable storage folder is caught before anything is replaced.
- **Going live no longer deletes the test activity before its checks pass.**
- **Wrong passwords in the admin panel are now limited per admin as well as per address**, so changing address no longer gives a fresh set of tries.
- **Installer pages belong to the import's owner while an import is prepared**, so no one else can point the site at another database.
- Smaller hardening: passphrases are kept out of error reports, warnings in a report never contain server error text, and a package's file chunks are inflated only with a size limit.

#### Known limits
- The new screens are in English and German; Spanish, French and Lithuanian fall back to English until translated.
- An import of a very large shop takes hours (about 3 hours for 1.7 million products on a slow disk, in our rehearsal). The page shows an estimate and keeps going if you close it.
- The web installer, like any web installer, accepts mail and database settings from whoever reaches it before the site is installed: install behind a password or on a private address.

## 2.1.0 — 2026-10-12

Minor release. **Update straight from 2.0.8** (or any version from 2.0.0). A complete **Cleanup** tool for logs, history, backups and leftover files, plus several backup and log fixes. It applies 3 small database migrations (4 new tables for the cleanup history, and a one-time date stamp on old inventory log rows); nothing in your products, orders, invoices, payments or customers is changed or removed.

#### Please check after updating
- **Open System → Cleanup and press "Refresh numbers"** once to measure what can be cleaned. Nothing is deleted until you start it.
- **Automatic cleaning is switched OFF.** To use it, turn it on in System → Cleanup → Settings. The first automatic run of each item is only a preview, so nothing is removed the first night. It needs the scheduler (the `schedule:run` cron) to be running.
- If you had changed "Log retention (days)" before, that number is copied to each log's own "Keep (days)" setting.

#### Added — System → Cleanup
- **Preview, then clean.** Every kind of log, history record and leftover file has its own row with a Preview button (it deletes nothing and shows exactly what would go), a Clean now button, how long to keep it, and an Automatic switch.
- **A verified result for every run.** You see the percentage while it works. When it ends the page counts again and shows "found = removed + gone elsewhere + left", so you know it really finished. A run that is stopped, fails or is only partly done says so and can be resumed.
- **What it can clean:** search logs, failed searches, login logs, email logs, the admin activity log (kept 1 year, never wiped all at once), scheduled-task logs, 404 and IndexNow logs, bulk-update and inventory logs, import history, health and performance snapshots, read notifications, failed queue jobs, old update history, application log files, downloaded update packages and staging folders, restore work folders, leftover import CSVs, temporary uploads, expired cache and session files, unused payment proofs (never one that belongs to a payment), stale sitemap files, leftover temp files from stopped backups or restores, backups beyond your retention policy and failed or abandoned backups.
- **Safety:** orders, invoices, payments, customers and products are never touched. Each item has a minimum number of days it cannot go below. Only a few plain telemetry logs can be emptied completely, and that needs your password. A cleanup waits while a backup or update is running.
- **Automatic cleaning** inside a time window (default 02:00–06:00), with a safety limit that skips any table where an automatic run would delete more than half of it, and an alert if something does not finish cleanly.
- **Log files tab:** tick log files to delete them, or to empty the ones still being written. **Backups tab:** shows which backups the policy keeps and which are over it. **History tab:** every preview and cleanup, with details.
- **Disk space check** in System → Health: warns when the disk is 80% full (setting) and links to the Cleanup page.
- The page is built from the admin panel's own standard parts, so it follows the panel's look and dark mode.

#### Fixed — Backups, logs and imports
- **File backups also archived the earlier backups stored on the same server**, so every backup grew bigger than the last. They are now left out.
- **Backup retention could remove the newest backup**, or one an update could still roll back to. The newest backup of each kind and any rollback point are now always kept, whatever the retention numbers say.
- **Deleting a backup left its files behind on the temporary backup disk**, and every backup page view could leave an empty temp file.
- **`logs:clean` never removed old email logs**, deleted everything when it was run with 0 days, and deleted in one huge step. Fixed; the minimum is 1 day and it deletes in small steps.
- **Inventory log rows never had a date**, so they could never age out. They are now dated (existing rows are dated as of the update, so nothing is removed early).
- **A failed or unstartable product import left its uploaded CSV on disk** (up to 1 GB each). It is now removed.
- **Dev-only files "Remove now"** is no longer offered on installs that are not git-managed, and it refuses to run while a backup or update is in progress.

## 2.0.8 — 2026-10-11

Patch release. **Update straight from 2.0.7** (or any version from 2.0.0). Orders, invoices, payments and emails were reviewed from end to end and many gaps were fixed. It applies 1 small database migration (adds a language column to orders); nothing in your products, orders or customers is changed or removed.

#### Please check after updating
- **Paysera is hidden at checkout until you tick it.** Go to Settings → Checkout & Payments → Allowed Payment Methods and tick every method you want to offer (any combination of Card, Paysera and Bank transfer). Before, the checkout always showed all three, but the server refused Paysera unless it had been typed into the old tags box.
- **Unpaid orders now cancel themselves** so they stop holding stock: bank transfers after 48 hours (the existing "Bank Transfer Payment Limit" setting, which until now did nothing) and card / Paysera orders after 24 hours (new setting "Card / Online Payment Limit (Hours)" in Settings → Orders Policy; 0 turns it off). This needs the scheduler (the `schedule:run` cron) to be running.

#### Fixed — Invoices and emails
- **Storefront orders never got an invoice number**, so the PDF showed the order number instead. The invoice number is now assigned the moment an order is paid (card, Paysera or bank transfer) and the invoice is sent with the confirmation.
- **A downloaded invoice could be an old copy** (made before the number existed, or before an admin edited the order). It is now rebuilt whenever the order changes.
- **Customers got two "order confirmed" emails.** Now: card and Paysera orders get one confirmation when the payment arrives; bank-transfer orders first get the payment instructions (IBAN, reference, deadline) and the confirmation with the invoice once the money is in.
- **The refund email said "Total refund 0.00 €" every time.** It now shows the real amount and how it is paid back.
- Status emails: each status has its own wording, the shipped email shows the tracking number, and the time uses your server timezone instead of a fixed "CET".
- Opening the bank-transfer payment page used to add another pending payment record every time.

#### Added
- **Emails and invoice PDFs are written in the customer's language** (English, German, French, Spanish, Lithuanian), based on the language they ordered in. Machine-translated wording should be checked before you rely on it.
- **Invoice download link in the confirmation email** (works without logging in, expires after 30 days), and the invoice is emailed on its own when a held card payment is captured.
- **Cancelling an order that was already paid** now releases a card hold at once, adds a refund to Refunds (marking it processed emails the customer), and alerts the admins. A payment that arrives for an order that was already cancelled or expired is refunded instead of invoiced.
- **Choose any combination of payment methods** (a real multi-select, see above) — a switched-off method is hidden at checkout and refused by the server.
- **Paysera Apple Pay and Google Pay** options (Settings → Checkout & Payments → Paysera). Paysera only offers them if it has enabled them for your project, so the choice is shown only when it really is available. The "Test Paysera Connection" button now also lists which payment methods your Paysera project offers. Paysera has no "hold until shipment"; that option exists only for the Airwallex card payment.
- Refund requests: the return window now starts when the order was delivered (it used to restart on every edit of the order), and sending the form twice no longer causes an error.

## 2.0.7 — 2026-10-10

Patch release. **Update straight from 2.0.6** (or any version from 2.0.0). More actions on the admin order page, invoices by email, and one single place for your bank details. It applies 1 small database migration that copies your existing bank account once; nothing in your products, orders or customers is changed or removed.

#### Added — Orders
- **Email Invoice to Customer** on the order page: sends the invoice PDF to the customer's email and writes a note on the order.
- **The order confirmation can carry the invoice PDF.** For an order created in the admin, the confirmation email now attaches the invoice when "Email the order confirmation to the customer" is on. Storefront orders are unchanged.
- **More actions on the order page:** Resend Order Confirmation (with or without the invoice), Send Tracking Info, Print Packing Slip (a PDF without prices for the warehouse), Mark as Paid / Unpaid (with a note), Duplicate Order, Copy Order Link, Open Customer Profile and Cancel Order (with a reason, and an optional email to the customer).

#### Fixed
- Invoice emails could end with "write to ." when Settings → Company has no email. They now fall back to the site email, then to the address the shop sends from.

#### Changed — Bank details
- **Sales → Bank Accounts is now the single place for your bank details.** Checkout, order invoices and emails all read from it. Your existing account from Settings → Checkout & Payments is copied there once during the update, and Settings now shows a link instead of a second form.

## 2.0.6 — 2026-10-09

Minor release. **Update straight from 2.0.5** (or any version from 2.0.0). Big upgrade to invoicing and admin-created orders, a new look for every invoice and email, and bulk actions across the admin. It applies 8 small additive database migrations (new columns and tables only); nothing in your products, orders or customers is changed or removed.

#### Added — Orders
- **Create an order from the admin with catalog parts.** Search parts by OEM number, prices fill in, and the subtotal, shipping, coupon discount and VAT are calculated for you (exports outside the EU are zero-rated; reverse charge is supported). Optional confirmation email to the customer.
- Orders now store the customer's phone, address line 2, state/region and an optional separate billing address (the storefront checkout saves them too).
- **Internal cost price per order line** with the margin shown in the order's items table. It is never shown to customers or printed on documents.

#### Added — Invoicing (Invoices → Custom invoices)
- **Quotations, proforma invoices, invoices and credit notes**, each with its own number series, and one-click conversion (quotation → proforma → invoice) and credit notes.
- **Bank accounts per currency** (with SWIFT and intermediary bank), a payment section on every document, and optional payment-link or cash instructions. (Order invoices still use the single bank account in Settings → Checkout & Payments when no account is set up here.)
- **Lines with part number, unit, discount, VAT rate and availability/lead time**, a catalog picker, percent or amount discount, VAT treatments (standard, reverse charge, intra-EU, export, exempt), supply date, PO number, delivery terms, terms & conditions and internal notes.
- **Saved clients** with an EU VAT-number check (VIES), and a "Create quotation" button on every Part Inquiry.
- **Partial payments, overdue tracking and payment reminders** (manual and scheduled).
- **Document language:** English, German, Spanish, French or Lithuanian for the PDF and the email. The German, Spanish, French and Lithuanian wording is machine-translated: please have it checked before relying on it.
- **Email options:** personal message, CC, BCC and a blind copy to yourself; PDF preview in a new tab; duplicate a document.

#### Added — Admin
- **Bulk actions:** Customers (activate/deactivate), Invoice Clients (language, currency), Custom Invoices (email, payment reminders, mark paid, cancel, download PDFs as one ZIP), Orders (mark shipped / delivered), Pages (publish / unpublish; the homepage is never unpublished) and activate/deactivate for Coupons, Carriers, Shipping Methods and Zones, Menus, Redirects, Tax Rates and Conditions.

#### Changed — Design
- **New invoice design** for order invoices, quotations, proformas, invoices and credit notes: compact brand header, number/date strip, side-by-side seller and buyer, a clear totals box and a payment panel that fits on the first page. Empty company fields are hidden; orders going outside the EU now show "Zero-rated export".
- **New email design** for every email (customer, admin alerts, newsletters): slim brand header, status label, amber buttons. System alerts have their own "automatic message" footer instead of "you placed an order".

#### Fixed
- Customer emails showed the order number wrapped in raw `**` characters.
- The "Refund requested" admin email printed an empty order total.
- Orders created in the admin had an empty shipping method and "— Days" in the customer email.
- The "Update available" banner touched the top bar; it now has a gap.
- Backups: a second background process could advance the same backup at the same time; a per-run lock now prevents that.

## 2.0.5 — 2026-10-09

Patch release. **Update straight from 2.0.4** (or 2.0.0). Mostly makes the pre-update backup dependable on very large catalogs, and adds stand-alone custom invoices.

#### Fixed — Backups
- **A backup could fail at the encryption step with "Could not open source file for reading … (unknown reason)".** Found on a real 1M+ product update: two requests advancing the same backup at once, one finishing a part and deleting its plain file just as the other came to read it. A backup run can now only be advanced by one request at a time, and the encryption step re-checks a part instead of failing when another request has just finished it. A file that is genuinely missing still fails the backup, with a clear message.
- **The error message never said why.** Failures to open a backup file always read "unknown reason". They now say whether the file or its folder is missing, which user cannot read or write it, or whether the disk is full.
- **The hourly cleanup could delete a healthy, long-running backup.** A running backup was treated as abandoned one hour after it *started*, so on a catalog where a backup takes longer than an hour the cleanup removed its files mid-run. It now measures from the backup's last activity, and never releases the shared backup/update lock while a run is still progressing.

#### Added
- **Custom invoices.** Create stand-alone invoices for clients who are not web-shop orders: line items, VAT or reverse charge, PDF, and email with the PDF attached. New Invoices → Custom invoices page with its own permissions (view / create / edit). Super admins have access straight away; other roles must be granted the three new permissions.
- Bank-transfer details now print on order invoices.
- **Bulk delete of backups.** Select several backups on the Backup page and delete them together.

#### Housekeeping
- Removed unused code and references to internal documents from comments and two admin messages; refreshed the committed frontend build. No behaviour change.

## 2.0.4 — 2026-10-08

Patch release. **Update straight from 2.0.3** (or 2.0.0).

#### Fixed
- **Airwallex "hold until shipped" charged the card immediately.** With manual capture switched on, the payment form still captured the money the moment the customer paid, so the order showed as paid and the later capture on shipment had nothing to do. The card form is now told not to auto-capture. Checked against the Airwallex sandbox.
- **Admin bell "View" buttons opened `http://localhost/...`.** Notifications created by the scheduler or queue stored an address built from the server's own URL setting. They now store only the page path, so the link opens on whatever domain you are using, and a one-off migration repairs the notifications already stored.
- **False "Cache health check failing" alerts.** The cache health check wrote a test value that expired after one second, so on file or database cache stores it could vanish before it was read back and report a mismatch. It now uses a 30-second lifetime.

#### Verified
- Paysera's order, payment-link and token calls were exercised against the real API and match what the checkout sends. A real paid callback has not yet been captured, so that half remains unverified.

## 2.0.3 — 2026-10-06

Patch for 2.0.2's device alerts on nginx hosts such as CloudPanel. **Update straight from 2.0.2** (or 2.0.0).

#### Fixed
- **Device alerts could not start on hosts whose nginx answers every `*.js` request from disk.** The alert service worker was served by PHP at `/admin/sw.js`; such hosts returned 404 for it without ever reaching Laravel, so the phone icon in the top bar did nothing. It is now served from `/admin/service-worker` (no file extension). Verified on a real Chrome install.

## 2.0.2 — 2026-10-06

A rollup patch release. **Update straight from 2.0.0**: 2.0.1 was published but never managed to install on the live site (its update got stuck at the backup step — fixed below), so everything in 2.0.1 ships here too.

#### Fixed — Self-update backup step
- **The pre-update backup could never finish on a very large catalog.** The update engine ran the whole backup inside a single web request, which on a catalog of a million products outlasted the host's own request-time limit every time and restarted from zero on every retry, so an update stalled forever at step 1 ("backup"). The backup is now driven a few chunks per poll, exactly like the admin's manual "Run backup now" button, so no single request ever runs long.

#### Added — Footer
- An admin-editable **ISO Number** (General & Brand → Site Identity) shown under Contact in the storefront footer; empty hides it.

#### Added
- **Admin device alerts + installable admin app.** Every admin can turn on browser/OS push notifications (with sound) on each phone or computer from a new top-bar button, and install the admin panel as an app (PWA). Alerts arrive even when the browser is closed. New **System → Alert control** (site-wide: master switch, per-kind on/off, urgency, sound, which roles receive it, delivery stats; new kinds appear automatically the first time they are sent) and **System → My alerts** (each admin's devices, personal per-kind choices, quiet hours, lock-screen privacy). Quiet hours hold back non-urgent alerts and deliver one summary afterwards; bursts of the same kind collapse into one "N new" notification; notifications deep-link to the item and offer "Mark as read"; the app icon shows the unread count. VAPID keys are generated automatically. Needs HTTPS in production; on iPhone the panel must first be added to the Home Screen.
- Contact-form messages and part inquiries now actually appear in the admin bell (their notifications were stored in a format the bell never rendered) and are pushed like every other alert.

Found and fixed on the real live 1.0.16 → 2.0.0 install, which turned out to be git-managed (not zip-installed, as assumed when 2.0.0 was prepared) and hit a class of failure 2.0.0's own rehearsals never exercised: its update was killed from outside PHP (the host's own request time limit, during a slow `git fetch`) while mid-`git_checkout` — the one step that, on a git-managed install, directly mutates the live files, with no separate atomic "swap" afterward the way a zip install has.

#### Fixed
- **A git-managed install killed mid-`git_checkout` was never rolled back.** The update engine treated a failure at this step as "nothing touched yet, same as a zip install's pre-swap steps" — wrong for git-managed installs specifically, where `git checkout --force` IS the destructive step. Both a live exception and the hourly watchdog's stale-row reclaim now correctly restore the previous release instead of leaving the site stranded on half-updated code with an un-migrated database.
- The automatic "finish an interrupted update" recovery (added in 2.0.0) only covered a zip install's post-swap steps. It now also covers a git-managed install's `git_checkout`/`composer_install`, so a transient network blip gets a fast automatic retry instead of waiting for the 2-hour watchdog fallback.
- `git checkout --force` writes every tracked file in one step; its own dev-file cleanup normally runs immediately after, but a request killed in between (or anywhere inside that one combined step) can leave `tests/`, `phpstan.neon`, etc. sitting on a live install. A new `oeparts:update:strip-dev-files` command, and a "Dev-Only Files" section on a new admin **System → Cleanup** page, re-run that cleanup safely and idempotently without SSH.
- The web installer could start `migrate:fresh` a second time on top of itself on a slow server, since its progress page re-polls after any failed response, including a timeout.
- A single update step could be started a second time on top of itself: the per-step lock's 5-minute timeout was shorter than a single `finalize` (migrations) step can take on a very large catalog.
- The admin Cleanup page also adds a read-only database schema audit (compares the live database against what this install's own migration history says should exist) — report only, nothing here ever deletes a table or a row.
- `README.md`, `SECURITY.md` and `CHANGELOG.md` no longer ship on an installed site — nothing in the app has ever read any of them from local disk. `LICENSE` and the generated `THIRD-PARTY-LICENSES.md` still ship, deliberately (open-source license compliance).

#### Improved — OE Recovery console
- The framework-free recovery console (`public/oe-recovery.php` — the last resort when the app itself can't boot) got a full visual redesign: status pills, cards, color-coded preflight checks, a dark terminal-style panel for the real application log tail, and recovery actions grouped into tiers (quick fixes → recovery operations → destructive → finish) instead of one flat list.
- New diagnostics, all read-only: an environment/preflight panel (composer autoload, required PHP extensions, storage/bootstrap writability, free disk space), a git HEAD/tag drift check for git-managed installs, and an application log viewer that tails `storage/logs/laravel-*.log` directly — no more SSH needed just to see the actual error.
- New "Clear caches" action (bootstrap/config/route/view/data cache + OPcache) — pure filesystem, needs no shell.
- New "Manual recovery commands" panel: the exact composer install / migrate / cache-clear commands for this install, each with a copy-to-clipboard button. Deliberately informational only — this console does not execute these itself.

## 2.0.0 — 2026-09-25

The first major release. It replaces the 1.0.17, 1.0.18 and 1.0.19 lines entirely — none of them were ever installed anywhere — so **update straight from 1.0.16**. Everything since 1.0.16 ships here: a "bulletproof, zero critical-bug" testing pass across the whole application (which found and fixed real security, financial, compliance and reliability bugs), a second payment gateway (Paysera), both payment integrations re-aligned with their vendors' documentation, a checkout that can no longer be reverted by a slow background request, a working mobile checkout API, a full SEO program, a redesigned product page, and a reorganised admin. It also fixes several failure modes of the self-update engine itself, which is why the 1.0.16 → 2.0.0 hop is worth reading about first.

### Upgrading from 1.0.16

- Update from **Settings → System Updates**, exactly as before. The update runs **21 new database migrations**; all of them (and the older ones that were hardened) are idempotent, so a database left half-migrated by an earlier interrupted update attempt is handled instead of failing on "already exists". On a catalog of around a million products the step that adds this release's new columns to the `products` table rebuilds that table and its full-text index **once** (several minutes; it used to be five separate rebuilds), and the site stays in maintenance mode meanwhile — schedule the update for a quiet hour.
- Once the progress bar reaches "Running migrations", the System Updates page you started the update from may stop updating (the new release cannot talk to a page rendered by the old one). That is expected: the update keeps running on the server and finishes on its own — on a very large catalog the migration step takes several minutes. Reload System Updates afterwards to see the result.
- The update signals your queue workers to restart (`queue:restart`), because a long-running worker keeps the old code in memory. Afterwards, confirm your process manager (supervisor/systemd) has brought the worker back up.
- Payments — read before enabling either gateway in production: both integrations were **rewritten against Airwallex's and Paysera's own documentation** (see Fixed — Payments below). They are covered by automated tests built from the documented payloads, but **have not been exercised against the vendors' live sandboxes yet** — do a sandbox payment end to end before taking real money, and confirm the Airwallex webhook URL is registered in the Airwallex dashboard and its signing secret is saved in your payment settings.
- Paysera's separate "Webhook Signoff Secret" setting is gone: Paysera signs callbacks with your **Client Secret**, which is now what is used.
- Checkout progress is now kept in the cache instead of the session. Customers who are part-way through checkout at the moment of the update (or whenever `php artisan cache:clear` runs) are asked to restart checkout from their cart, which is preserved.
- Existing installs keep `LOG_STACK=single` in `.env`; set `LOG_STACK=daily` to get rotating, auto-pruned logs (new installs already get it).
- PHP 8.3 is still the minimum. (A dependency lock that had drifted to require PHP 8.4.1 has been corrected, and a test now prevents it recurring.)

### Since 1.0.19 — payments, checkout, updates and platform

#### Fixed — Payments
- **Airwallex charged 100x the order total**: the payment amount was sent in cents, but Airwallex specifies amounts in major currency units (9.99, not 999).
- **No genuine Airwallex webhook could ever have been accepted**: the signature was computed over `timestamp.body` (Airwallex concatenates them with no separator), the timestamp was compared as seconds (Airwallex sends milliseconds), and the event type was read from `type` (Airwallex names it `name`). Events were also matched by names Airwallex never sends (`payment_intent.canceled`, `payment_intent.failed`, `dispute.*` instead of `payment_intent.cancelled`, `payment_intent.payment_failed`, `payment_dispute.*`), so cancellations, failed payments and the dispute/chargeback admin alerts never fired.
- **Airwallex captures now include the required `request_id`.** Manual-capture-on-ship would have been rejected without it.
- Airwallex events can arrive out of order (documented): a late "requires capture", "payment failed" or "cancelled" notice can no longer downgrade a captured payment or cancel a paid or shipped order; the duplicate-event window now really lasts the intended days (it was ~2.8 hours against a ~3-day retry schedule); and an event whose job could not be queued is released so the gateway's retry is processed instead of being acknowledged as a duplicate and lost.
- Reloading the payment page reuses the still-valid pending intent instead of creating a new Airwallex intent and a new payment record every time, `Order::payment()` now returns the latest attempt (it returned the oldest), and the return URL is the waiting page rather than the thank-you page.
- **Paysera**: callbacks are the documented nested JSON (not a flat `order_id`/`status`), verified as HMAC-SHA256 of the raw body with the OAuth client secret; a bad signature answers 403 (Paysera treats 401 as "stop retrying"); a `paid` callback is checked against the amount and currency before fulfilment; a `chargeback` payment status alerts admins; failed payment *attempts* no longer fail the order, since the customer can retry; the order id is accepted as `order_id` or `id`; unsupported site languages fall back to English for the required payment-page language field.
- Dispute alert summaries no longer turn `payment_dispute.created` into "payment_created".

#### Fixed — Checkout, cart and the mobile API
- **Checkout could silently send a customer back a step with an empty form**: checkout progress lived in the session, which is re-saved in full on every request, so a slow background request (the navbar's mini-cart summary) could overwrite the step a customer had just completed. Checkout state now lives in its own cache entry keyed by the checkout id, protected by a per-checkout lock, so nothing that touches the session can clobber it. Background read-only endpoints (cart summary/preview, search autocomplete, the build-freshness poll) also no longer write the session at all.
- **The mobile API checkout never worked in production**: it is designed to be stateless (the app keeps the checkout id), but its state was written to a session the API never persists, so every started checkout was "not found" on the next call. It now works, and because the checkout id is a client-held credential, every call is checked to belong to the caller's own cart or account.
- Bulk product import can now attach product images: an optional `image_urls` column (pipe-separated, the same convention as `cross_oem_numbers`) fetches each image through the same validated, SSRF-protected path as the admin form, marks the first as featured, never duplicates an already-imported URL on a re-import, and never fails a product row because one image link is bad.

#### Fixed — Self-update engine
- **An update could stall right after the files were swapped, leaving the site in maintenance mode.** The update is driven by the admin's browser tab, and that tab was rendered by the *old* release. Once the new code lands, the tab's Livewire session is rejected (the new Livewire version answers every further poll with "419 page expired"), and a freshly loaded admin page used to answer 500 until the new migrations had run — so nothing ever ran the migration step. The release that has just been installed now finishes its own update: the first request that reaches it (the tab's next poll, an admin reload, a visitor being shown the maintenance page, or the hourly watchdog) runs the remaining steps exactly as the tab would have. Found by rehearsing the real 1.0.16 → 2.0.0 self-update.
- On a very large catalog the migration step could be started a **second time on top of itself**. Each update step holds a lock so overlapping polls cannot run it twice, but the lock expired after five minutes while a single migration step (every `ALTER TABLE products` rebuilds the table and its full-text index) takes far longer at a million products — so the next poll started a duplicate `migrate`, queuing identical `ALTER TABLE`s behind each other's locks and writing duplicate rows into `migrations`. The lock now outlasts the slowest step (1 hour, `OE_UPDATE_ADVANCE_LOCK`).
- The admin "Review & apply update" panel never showed a release's **breaking changes or pre-update notes** — the update catalog dropped both fields, so the panel received neither. They are now carried into the catalog and shown before you click Apply.
- Static files added to `public/` after your installed release (for example the product-image placeholder) are now delivered by the update. A self-update only replaces the paths its installed release lists, so such a file was silently missing on updated sites, and every product without a photo pointed at a 404. A test now fails whenever a new `public/` file is neither republished nor consciously exempt.
- Admin sidebar badges no longer take the whole admin panel down when a table does not exist yet (the window between the file swap and the migrations).
- The new https/canonical-host redirect no longer sends every request in an endless loop on sites where a proxy terminates TLS and speaks plain http to the app (Cloudflare "Flexible" SSL, some load balancers).
- A crashed or killed update (out of memory, process kill) left the site stuck in maintenance mode forever: the stale-update reclaimer marked the record failed without ever leaving maintenance mode. It now goes through the same failure handling as any other failed update.
- A git-managed install checked a release tag's files out **before** verifying the tag against the signed release manifest, so a tampered or re-pushed tag stayed checked out and running. The signature is now verified first.

#### Fixed — Platform
- The web installer no longer starts a step a second time while the first is still running. Its progress page re-polls after any failed response, so on a server whose timeout is shorter than the schema-creation step (~150 migrations), the retry started a second `migrate:fresh` on top of the first and dropped tables out from under it. An overlapping poll now just reports progress.
- `composer.lock` had drifted to require PHP 8.4.1 (three Symfony packages) while everything else — README, installer, update pre-flight, CI — promised PHP 8.3. It now resolves for PHP 8.3, Composer is pinned to that minimum, and a test fails if a locked package ever needs more.

#### Developer / test tooling
- The admin end-to-end suite's cleanup step could delete a real record (it deleted the default language and took the whole storefront offline in the test environment) if a run was interrupted mid-edit; it now refuses to touch such rows. The suite also aborts early with a clear message when the storefront itself is down, and accessibility scans no longer pass on error pages.
- Added a docker profile that runs nginx + PHP-FPM on the minimum supported PHP, and documented how to run the tests inside it.

### Testing pass, second payment gateway and production restore (developed as 1.0.19)

A "bulletproof, zero critical-bug" testing pass across the entire application — every module, not just recent changes — plus a second payment gateway (Paysera), an admin-triggered production restore, and a self-update/build-freshness overhaul. This is the largest release since 1.0.0: 22 phases of dedicated audit work found and fixed real, previously-invisible bugs across security, finance, compliance, accessibility, backups, and the update system itself, on top of hardening the automated test suite (PHPStan static analysis, cross-browser/mobile e2e coverage, and a genuine concurrent-load test) so this class of bug is caught earlier next time. Every migration applies automatically; every new toggleable feature ships off/disabled by default.

#### Added
- **Paysera** as a second card payment gateway alongside Airwallex, with its own webhook handling.
- **Admin-triggered full production restore** (Backup Dashboard → "Restore into production"): rolls the live install (files + database) back to any full backup, with a pre-restore safety backup and automatic rollback if the restore itself fails.
- **Payment dispute/chargeback alerts**: an Airwallex dispute webhook now notifies every active admin (bell) and emails every super_admin — alert-only, no order/payment state is changed automatically.
- **Build-freshness check**: the storefront and admin panel now detect when the running deploy is stale (a build shipped while the tab was open) and prompt a refresh instead of silently continuing to run out-of-date code; a stale admin tab gets a clean session reload instead of acting on out-of-date component state.
- **PHPStan/Larastan static analysis** wired into CI alongside the existing test suite and code coverage reporting.
- **Cross-browser and mobile e2e coverage** (Firefox, WebKit, a mobile viewport) for the core storefront purchase journey, previously Chromium-only.
- **WCAG 2.1 AA accessibility pass**: automated axe-core scans, keyboard-navigation checks, and text-zoom/reflow coverage added to the e2e suite.
- **k6 load testing**: a real concurrent-HTTP-load test for the storefront's read-heavy pages, run via Docker.

#### Fixed — Security
- Closed 7 real vulnerabilities found in a full OWASP Top 10 pass (SQL injection, CSV/formula injection, an XSS vector, a JSON-LD script-breakout, a timing attack on a secret comparison, a private-disk misconfiguration) plus every flagged Composer/npm dependency advisory (26+ prior).
- Added an Origin/Referer verification layer to the guest cart/checkout API, closing a CSRF gap that existed alongside (not replacing) the browser's own SameSite cookie protection.
- Coupon per-user usage limits can no longer be bypassed by checking out as a guest and then signing up under the same email, or by a second guest order from the same IP.
- A real, live-confirmed bug: the admin's own error-monitoring dashboard never matched a single real log line and scrambled every field it did show when it did match — fixed, and used throughout this whole effort to find and fix similar issues.

#### Fixed — Financial & compliance
- VAT was calculated on the pre-discount subtotal instead of the post-discount amount, overcharging tax on every coupon-discounted order (a violation of EU VAT Directive Art. 79(b); worst case was a 100%-off coupon still charging VAT as if the customer paid full price).
- Cookie-consent banner choices (Accept/Decline/Customize) previously did nothing — GTM, GA4, the Facebook Pixel, and Crisp all fired unconditionally before consent. They're now genuinely gated behind a real choice.
- Self-service account deletion left real PII behind indefinitely (home addresses, search history, login history) because Laravel's soft-delete on the `users` table silently defeats every `cascadeOnDelete()` foreign key that assumes a real row deletion — now explicitly cleaned up.
- The mobile API's checkout endpoints could place and charge a real order without ever recording terms-of-service acceptance, bypassing a guard the web checkout flow already enforced structurally.

#### Fixed — Reliability & data integrity
- Every support-reply email ever sent has silently shown neither the customer's original message nor the actual reply text — the HTML email template referenced the wrong variable names, and neither ever threw an error.
- A repeated "cache the failure forever" bug across three unrelated files, worst on `LocaleRegistry` (the single source of truth for routing/hreflang/sitemap generation) — a single transient DB blip on first boot would have silently pinned the whole app to a 5-locale fallback forever.
- The mobile API had no maintenance-mode gate at all — a client could place and pay for a real order while the storefront correctly showed a 503 page during a self-update or restore.
- `CacheService` (the central cache helper behind nearly the entire storefront, including checkout coupon lookups) was almost entirely unguarded against a Redis outage — one bad blip would have 500'd most of the site.
- The default log channel never rotated (`single`, unbounded growth) in both the code default and the real deployment template every install copies from — switched to a rotating, auto-pruned channel.
- A long-standing "add to cart, then immediately view the cart, see it empty" race — the cart summary cache was being invalidated before the database write that should have triggered it had actually committed.
- A backup restored from a `files_only` or `database_only` profile through the new full-production-restore action would silently skip the half it doesn't contain while still reporting success; that action is now only ever offered for a genuine full (files + database) backup, and the underlying service refuses the other profiles outright.
- The update-result notification email described every production restore as a routine "Update ... applied via System → System Updates" — corrected to describe a restore as what it actually is, particularly important during an already-stressful disaster-recovery moment.
- A car model with no recorded debut year was silently excluded from every year-filtered vehicle-fitment lookup, forever.
- A UTF-8 byte-order mark (added automatically by Excel's "CSV UTF-8" export) broke both CSV importers' header detection.
- Every one of six background email/notification jobs was missing retry backoff, and two were missing a null-recipient guard that could burn all retries on an order that could never receive the email anyway.
- Two real scheduled-task race conditions: an admin manually regenerating the sitemap could corrupt it mid-write if the nightly scheduled regeneration fired at the same moment; two overlapping "auto-complete shipped orders" runs could both transition (and both email the customer about) the same order.

#### Changed
- Consolidated 33 admin e2e test failures down to zero real ones — most were the dev database drifting out of the specific starting state a test assumed, now self-healing; the rest were fixed, including a Filament confirmation-dialog role mismatch (`alertdialog` vs `dialog`) that made every relation-manager Delete button unreachable to an accessibility-tree-based test.

A large batch: a redesigned product detail page with admin-toggleable content sections and a Buy Now flow, a modernized SEO Health Dashboard with several new reports, an extensive SEO/structured-data/redirects/sitemap pass, an 8-phase reorganization of the entire admin Settings area, a comprehensive Playwright end-to-end test suite covering the full storefront and admin panel, and a sitewide responsive/multi-locale audit that found and fixed several real mobile layout bugs. Several critical admin-panel bugs (broken notifications, address book, customer creation, CSV export, a broken order tracking link) were found and fixed along the way. Every migration applies automatically; every new toggleable feature ships off/disabled by default — review and opt in at your own pace after updating.

#### Added — Product detail page redesign
- Rebuilt around a refined "Blueprint Pro" direction: a vertical thumbnail gallery with a full-screen zoom lightbox, a bordered spec ledger (availability/price/delivery/MOQ) with a real add-to-cart widget, trust badges matching the site footer, a Compatible Vehicle Fitment table, and a Fitment & Shipping FAQ.
- New, individually toggleable sections (Settings → Product Page Sections, all off by default unless noted): specifications table, warranty block, product video, related products, and open customer reviews (admin-moderated — approve/reject from a new Reviews resource; only approved reviews render publicly). The manufacturer trust block (logo/verified-OEM badge/country) is always on.
- **Buy Now** (off by default): skips the cart page entirely for a single-product purchase, reusing the existing checkout flow unmodified.
- "Ask About Fitment" now opens the existing part-inquiry modal pre-filled with the product's OEM number.
- VAT-inclusive/exclusive price display now matches the search page's own toggle — the detail page previously always showed the raw net price.

#### Added — SEO Health Dashboard & SEO program
- Consolidated 7 disjoint stat widgets into one cohesive dashboard (Clarity design), with real Google Search Console Search Analytics (clicks/impressions/CTR/position, top queries/pages), an On-Page SEO Audit (meta-title/description coverage, duplicate titles, alt-text coverage, structured-data completeness, thin catalog entries, off-domain canonicals), a Core Web Vitals trend (new weekly snapshot), a 404-count trend, broken-redirect-target detection, and a Google Indexing Check for each active locale's homepage.
- Product structured data (JSON-LD) now includes star ratings (AggregateRating/Review, once real reviews exist), FAQPage content, admin-entered specifications, and VideoObject metadata — each only emitted when its corresponding page section is actually visible, never claiming content the page has toggled off. Blog posts, the manufacturer page, and the homepage's Organization schema also gained several structured-data completeness fixes.
- New image sitemap extension for product photos; blog posts, CMS pages, manufacturer pages, and car-model pages now push to IndexNow (previously products only) via a shared trait.
- Redirects: CSV import (with an "update existing" toggle and a downloadable template) alongside the existing export, a bulk action to create redirects from multiple 404 rows at once, and a per-redirect destination-health "Test" action — all sharing the same loop-validation logic as the single-row form so none of these paths can create a redirect loop the form itself would have blocked.
- Bulk-generate SEO meta titles/descriptions for products from a template (placeholder-based, skips products with hand-written meta by default) — built for the real 1M+-product catalog scale, not just a small dev seed.
- A live, interpolated preview for every title/description template in the SEO Control Center, so a template mistake is visible before it goes live across every search page (or the whole homepage) at once.
- Numerous smaller correctness fixes: sitemap `lastmod` no longer claims daily changes it didn't make; hreflang alternate links now carry the correct locale's own URL slug instead of one that immediately redirects; a filtered (not just partial-match) search-results page now correctly `noindex`es in favor of its own canonical; a discontinued/deactivated product now automatically gets a fallback redirect to its manufacturer's page instead of silently 404ing; the visible search-results breadcrumb now matches its own structured data; crawler verification (Googlebot/Bingbot bypass) now handles IPv6 and transient DNS failures instead of caching a false negative for 12 hours; an API key could leak into a logged error message on a network hiccup — now redacted.

#### Added — Admin Settings reorganization (8 phases)
- Consolidated roughly 40 scattered settings pages down to about a dozen tabbed pages, organized into a clearer hub structure (Security & Access, Platform, Brand & Storefront, Store & Commerce, Growth), with every tab directly reachable (not hidden an extra click deep) and deep-linkable.
- New **Site Copy Library**: browse, search, and edit ~850 storefront text-override strings (cart/search/navbar/checkout/account/footer copy) without touching a translation file, grouped by category, with a warning shown on the Translations page when a language-file edit would have no visible effect because a Site Copy override already takes precedence.
- Every old settings page URL still works — it 301s straight to the right tab on its new consolidated page, so an existing bookmark or link never breaks.
- Fixed several settings-data bugs uncovered while merging pages onto shared multi-tab forms (where previously-independent pages now validate together, so one page's stale/invalid data could silently block saving an unrelated field): a legacy `currency_position` value, two field-name collisions between merged groups, and customer-facing checkout success/error messages that had regressed from real per-locale translations back to English-only in every locale.

#### Added — End-to-end test coverage (Playwright)
- New comprehensive Playwright suites covering the full guest storefront journey (search, product detail, cart, a real 5-step checkout, account lifecycle, contact form — 50 tests) and the full admin panel (a smoke sweep across every resource and settings/system page, real create/edit/delete flows, custom actions like review/refund approval, relation managers, bulk actions, CSV import/export, and more — 300+ tests), plus a sitewide responsive/overflow audit across 4 viewports and all 5 locales.
- This work is what found and fixed several of the bugs listed under Fixed below — most of them, including two admin panel pages that were completely unusable to a real browser user, had no prior end-to-end coverage at all.

#### Fixed — Admin panel (critical)
- **Admin bell notifications were completely non-functional for new orders and refund requests** — a wrong class import made every such notification silently throw and die inside an empty catch block; no admin has ever seen one. A second, independent bug made job-failure/health-check alerts invisible to the same bell for an unrelated reason. Both fixed; a failure in this system now at least gets logged instead of vanishing.
- **Customer address book (create/edit) was completely broken** for every customer — a required-but-never-collected field plus a form/database column name mismatch made every save fail.
- **Creating a Customer from the admin always crashed** (no password field, but the column had no default) — now generates one automatically, the same way social-login signups already do.
- **The admin "Create Order" form was completely unusable** — its order-number field was simultaneously required and disabled, so a real admin could never satisfy validation to submit it at all. (Existing automated tests never caught this because they can bypass the disabled-field restriction a real browser can't.)
- **Exporting Products (or any resource with a translatable-text or status column) to CSV always crashed.**
- Category/Manufacturer/Blog/Page slug auto-fill silently stopped working the moment a real admin actually used it — clicking Create raced the async slug-fill against native browser validation on the still-empty required field.
- A seeded-but-uncredentialed SMTP host silently overrode a correctly-configured `.env` mail setup on every fresh seed, breaking all outgoing email.
- The Top Searched OEMs dashboard widget 500'd for any non-super-admin role under strict SQL mode.
- Two relation managers (Menu Items, Shipping Methods) 500'd on Edit for any translatable record title.
- Adding a cross-reference OEM number through the admin always 500'd.

#### Fixed — Storefront responsive/visual bugs
- A decorative corner-bracket border overlapped adjacent text at mobile widths on the preloader and homepage hero.
- Several stat/spec grids (shipping carriers, homepage stats counter, search results price range, account dashboard KPI cards, checkout/cart order totals, CMS section headlines) could bleed a long word or value past their own cell/card border instead of wrapping — fixed sitewide, not just where first noticed.
- The "Trusted Carriers" grid drew a stray double border on mobile because its divider logic only worked correctly at one specific column count.
- A CSS animation side-effect on every homepage/page section could trap the OEM search's live-suggestion dropdown (and similar overlays) permanently underneath the next section on the page, regardless of its own stacking order — fixed at the animation's root cause, sitewide.
- **The mobile navbar overflowed off-screen, pushing the cart and menu buttons past the edge of the viewport, on every single page in German, Lithuanian, French, and Spanish** (though not English) — the logo's tagline was forced onto one unbreakable line, and the longer non-English translations simply didn't fit. Only found via a genuine multi-locale audit; the site had never been checked in anything but English at mobile width before.

#### Fixed — Orders & carriers
- **Customer order-tracking links have been broken for every order, on every carrier, since the carriers were first configured** — the link-building code substituted the wrong placeholder token, so the tracking URL sent to customers always contained the raw, unsubstituted placeholder text instead of their real tracking number.
- As a related fix, the admin could never save *any* change to a real carrier (DHL, DPD, GLS, FedEx, UPS, Omniva, LP Express, Venipak) — the tracking-URL field's validation rejected its own documented placeholder syntax.
- A confirm-payment action on an order in certain states (e.g. already refund-requested) crashed instead of showing the same graceful "Confirmation failed" message other invalid-transition attempts already get.

#### Fixed — Data integrity
- Every one of the 14 seeded homepage sections stored its admin-facing title in a format the admin Edit form couldn't read — opening any section to edit it showed a blank title field, and saving without noticing would have silently erased the real one. Fixed for fresh installs and existing data alike.
- A bulk-catalog-update log's timestamp was silently dropped on every insert, making the log's own date sort/filter meaningless.

#### Fixed — Local dev environment
- The local PHP development server handled only one request at a time by default, which could stall an otherwise-fast page (e.g. the live OEM search suggestions) for 20+ seconds under ordinary page-load request bursts. Now handles a small pool of requests concurrently.

### SEO program, product pages, admin reorganisation and e2e coverage (developed as 1.0.17)

A full SEO program aimed at getting every OEM part page indexed fast at 100k+-product scale, plus a same-scope fix to a settings-staleness issue found while evaluating (not adopting) Laravel Octane. Every migration applies automatically; every new behavior defaults to matching what the site already did — the new detail pages, IndexNow, and Bing ping all ship off/disabled until you opt in from the new SEO Control Center.

#### Added — Per-product detail pages
- Every product can now get its own indexable detail page at `/parts/{oem}/{id}-slug` (opt-in toggle, off by default) — image gallery (featured image + thumbnail strip, click a thumbnail to swap the main image), cross-reference OEM numbers, and a real breadcrumb trail.
- A single confirmed exact/cross-reference match on the search-results hub now 301s straight to that product's detail page instead of showing a one-row hub; a lone *partial* match still shows the hub with its partial-match context, on purpose.
- Discontinued or soft-deleted products, and any detail URL indexed while the feature was later turned back off, always 301 cleanly back to the hub — never a dead link.
- Products with no manual description now get a real, per-product auto-generated one (fitment, delivery time, MOQ, condition, cross-reference count) instead of empty or generic boilerplate text — deliberately designed to vary product-to-product rather than repeat a fixed template.

#### Added — Cross-reference discoverability
- Cross-reference OEM numbers are now listed in the sitemap (deduped, pointing at the detail page when there's a single match) and in Product JSON-LD's `additionalProperty`, and now match in storefront autocomplete too.
- A genuinely zero-result search now returns a real HTTP 404 instead of a 200 "soft 404".

#### Added — Crawling & indexing infrastructure
- Googlebot/Bingbot are now verified (reverse+forward DNS, not just User-Agent string) and exempted from the search rate limiter — previously every crawler request counted against the same 30/min/IP limit as a regular visitor.
- IndexNow support (pushes changed product URLs to Bing/Yandex/Naver/Seznam on save) and a Bing sitemap ping alongside the existing Google one — both admin-configurable, off by default. (Google does not support IndexNow — a common misconception; Google discovery still runs through the sitemap + ping.)
- Per-bot AI-crawler allow/block policy (GPTBot, Google-Extended, PerplexityBot, ClaudeBot, etc., each independently configurable) and a new `/llms.txt`.
- Redirect-loop detection now catches 3+ hop chains, not just a direct reverse pair.
- Global scheme/host/trailing-slash canonicalization (one consistent 301 regardless of which web server fronts a given environment), and tuned OPcache settings for both the Docker and traditional PHP-FPM deployments.

#### Added — Structured data & hreflang
- Product JSON-LD now includes `itemCondition`, a real product image, and every known OEM number (primary + cross-references); a BreadcrumbList block was added to the search-results hub page.
- Hreflang now omits a locale entirely when a product has no genuine translation for it, instead of silently pointing at English-fallback content under that locale's tag — fixes a pre-existing bug on the hub page too, not just new pages.

#### Added — SEO Control Center & Health Dashboard
- Replaced the old single-purpose SEO Settings page with a tabbed **SEO Control Center** (General / Search Results / Structured Data / Crawlers & AI / Sitemap & Indexing / Social) covering every setting above plus the pre-existing ones.
- New **SEO Health Dashboard**: internal search analytics (exact/cross-reference/partial ratio, zero-result rate), content-translation health, feature adoption, IndexNow activity, redirect/404 health, and optional Google Search Console + Core Web Vitals widgets (add your own credentials to enable — both fully built and unit-tested, but need a real property/API key to verify end to end).

#### Fixed — Settings & background workers
- Settings changes (SMTP host, Google/Facebook OAuth credentials, session lifetime, queue retry timing) now take effect on the very next request or queued job, instead of only at the next full process restart — previously affected the long-running queue worker the moment an admin changed one of these mid-shift. Found during an evaluation of Laravel Octane (not adopted this release — flagged as a future staged trial only if it's ever needed).

#### Fixed — Self-Update Engine (git-managed installs)
- **A git-managed install's self-update could fail every single time with "no signed git commit binding"** — the release catalog (releases.json) never carried the signed git-commit fields the pre-flight signature check needs, even though the single-release manifest (version.json) had them correctly. The catalog is what a real update check actually uses whenever it's reachable — the normal case — so this affected every git-managed install, unconditionally. Found and fixed via a real end-to-end update rehearsal (fresh install → self-update), not caught by existing unit tests because they exercised each piece with hand-built fixtures rather than the real generated catalog.
- **A git-managed install's self-update could delete its own live `.env` file and wipe `storage/app/backups` (including the pre-update safety backup that same update had just taken)** — found immediately after fixing the bug above, once the update could actually proceed far enough to reach this step. The FSM itself still reported success (the already-running process kept its config in memory for that one request), masking the problem until the next request found no database credentials and nothing to roll back to. **Important:** this fix protects every update *from* 1.0.17 onward, but the 1.0.16→1.0.17 update itself is still carried out by the old, unfixed code — any git-managed install making this specific hop should back up `.env` by hand first, purely as a precaution. Zip/shared-hosting installs were never affected by either bug.

## 1.0.16 — 2026-08-11

A large batch: a full audit of the Auth, Catalog, Marketing, CMS, Support, and System modules (89 findings, all fixed), a dedicated performance pass after the catalog grew to ~100k products, a sweep for uncached/uninvalidated hot queries sitewide, a new Cloudflare CDN integration, and an image optimization pipeline. Nothing manual required — every migration applies automatically, and every new behavior defaults to matching what the site already did (opt-in where it changes anything user-visible).

### Security
- **Session fixation on login and registration** — a session ID planted in a victim's browser before they logged in (shared terminal, subdomain cookie trick, leaked session ID) previously inherited full account access the moment they authenticated. Both password and social login now regenerate the session ID on login.
- **Hardened social login (Google/Facebook)** — fixed a routing bug that swapped the `lang`/`provider` parameters and made social login entirely non-functional; existing accounts are now only matched by email when the provider itself verified that address; deactivated accounts and the "registration disabled" setting are now enforced on the social path exactly as they already were on password signup.
- **Prevented a non-super_admin admin from granting themselves (or anyone) the super_admin role** — the Admins → Roles picker listed every role including super_admin to anyone holding the generic "edit admins" permission, an unintended full-access escalation path.
- **Admin/customer password hashes and remember-me tokens were being written into the Activity Log in plain text** on every account create/update/delete — visible to any admin with "view activity logs", not just super_admin. Both are now redacted, matching the `***` convention already used for encrypted settings.
- **Fixed an XSS gap in the WYSIWYG editor's preview endpoint** — its sanitizer stripped disallowed tag names but left attributes on allowed tags untouched, so something like `<img onerror=...>` passed straight through. Now uses the project's existing HTMLPurifier profile.
- **Account self-deletion (Account → Settings) now requires re-entering your current password** — previously only a client-side confirmation dialog stood between a hijacked/left-open session and permanently deleting the account.
- **Password-reset now gives an identical response for an unregistered email as for a real one** — the two previously took visibly different UI paths, an account-enumeration signal independent of the message wording.
- **Login throttling is now keyed by email+IP everywhere**, not IP alone in one spot — an attacker spraying bad credentials from one IP could otherwise lock out every legitimate user sharing that IP (office NAT/CGNAT).
- Closed a missing-authorization gap on the CMS section live-preview endpoint (low impact — read-only, auto-escaped output — but inconsistent with its sibling endpoints).

### Fixed — Catalog & Search
- **Product stock now automatically restores when an order is cancelled or refunded** — previously it flipped to "out of stock" the instant an order was placed and nothing ever flipped it back, permanently misrepresenting availability for anything that was never actually delivered.
- **Checkout now re-verifies stock at order creation, not just at add-to-cart** — closes a window where a product going out of stock (or a second concurrent checkout for the last unit) between add-to-cart and payment still resulted in a charged, unfulfillable order.
- Product's soft-delete now has a real restore path in the admin (previously a deleted product, and its order/cart history, had no way back for anyone).
- The Condition bulk-delete action no longer fatal-errors and partially deletes when one of the selected conditions is still in use — now all-or-nothing.
- Deleting a single Condition still in use by products now shows a friendly warning instead of a raw database error.
- The XML product sitemap no longer writes a duplicate URL per seller/condition sharing the same OEM, and no longer excludes in-stock-filtered (but still visible) products.
- The XML car-model sitemap no longer lists models under a deactivated manufacturer (those pages 404 on crawl).
- Non-English visitors now see the Brands page's A–Z letter index and grouping built from the correct language, not always English.
- The catalog search box's free-text `q` search now matches the requested language's product name, not the raw multi-language JSON blob.
- Search/autocomplete/failed-search logs now correctly record their manufacturer/car-model context (columns existed in code but not in the database) and always get a real timestamp (previously silently `NULL`, breaking the zero-results "you might mean" suggestions, the admin Search Logs sort, and the failed-searches nav badge).
- Search result caches now invalidate correctly whenever a product's price, stock, or active state changes.
- Removed a long-dead, always-empty public API endpoint (`/api/v1/parts/{oem}/supersessions`) referencing a data model that was never built.

### Fixed — CMS
- **Page/BlogPost creation and editing was crashing on every single save** in the admin panel (a missing default on the SEO "robots" field) — found and fixed during this release's own final test sweep.
- **The Menu Builder now actually renders in the storefront header and footer** — a fully-built admin feature with no code reading it until now; opt-in, existing sites keep their current nav until an operator builds a menu.
- **The Translations admin screen now actually changes site copy** — edits previously had zero effect on any page; now layered over the file-based translations, database wins when both exist.
- **A Page's "Set as Homepage" / "Show in Header" / "Show in Footer" toggles now actually do what their own helper text has always promised.**
- **SEO Meta (canonical URL, Open Graph, robots directives) is now wired into Page and BlogPost edit screens and their real rendered output** — previously an orphaned feature with no way to create or use it.
- **Deactivating/activating a Language now actually takes effect sitewide** — six different places (locale routing, sitemaps, both language switchers, account settings) each independently hardcoded the same five-language list.
- Matched redirects no longer crash with a 500 (an enum was passed somewhere an integer status code was required); the "no redirect configured" cache-miss case is now actually cached, removing a database query from every storefront page view.
- Redirect URLs are now normalized consistently, duplicate/looping redirects are rejected with a friendly error instead of a crash, and creating a new redirect no longer crashes on its Hit Count field.
- Deleting a media file still referenced by a Page/Post/Manufacturer/SEO record now shows a friendly "still in use" error instead of silently breaking that reference.
- Fixed a crash creating a menu item that links to a CMS page rather than a raw URL.
- A duplicate Language code now shows a friendly inline validation error instead of a raw database error.

### Fixed — Checkout, Support & Marketing
- **Guest abandoned-cart recovery emails now actually go out** — a guest's email was never persisted anywhere the recovery job could find it; only logged-in customers' abandoned carts were ever recovered before.
- Newsletter campaign sends are now safely retry-safe — a mid-send failure no longer risks double-emailing subscribers who already received that campaign.
- A newsletter campaign can no longer be sent twice from a backed-up queue or a double-clicked "Send Now".
- Duplicating an already-sent newsletter campaign no longer inherits its old (already-past) schedule and silently re-sends itself.
- Newsletter unsubscribe/confirm links no longer trigger just from an email client's link-prescanning — they now require an actual page visit and a real button click.
- A manually admin-added newsletter subscriber can now actually receive campaigns (was crashing at send time).
- Scheduled-future blog posts no longer appear early on the homepage or in category/tag counts.
- The Part Inquiry "New Inquiry" admin page (for phone/in-person requests) can now actually be filled in — every field was locked regardless of context.
- A new Part Inquiry now raises an admin bell notification, not just an easy-to-miss email.
- Refund status can no longer be changed by directly editing the record, bypassing the approve/reject/mark-processed workflow and its side effects; concurrent double-processing of the same refund is now blocked.
- Global search results for Contact Messages are no longer all indistinguishable from each other.
- Downloading an invoice PDF now actually serves the pre-generated cached copy instead of silently re-rendering it live on every request.

### Fixed — System & Admin
- **"Seed Demo Data" in the admin panel could silently wipe the entire database** — a flag-collision bug meant its normal confirmation click also triggered a full `migrate:fresh`. Now requires its own explicit flag, plus an additional production safeguard.
- Cron/scheduled task history (Admin → System → Scheduled Tasks) is now actually recorded — the page and its "failed today" badge were permanently empty before.
- The "Run Now" button on a scheduled task now actually runs it, instead of failing every time.
- Moved the audit-log retention setting out of Search Settings (where it was mislabeled) into Security Settings, since it also controls how far back login/admin-action history can be investigated.
- Closed two race conditions where two near-simultaneous requests could both pass a "one at a time" guard (product catalog import start, and the HTTP cron-fallback trigger).
- Sensitive install-time credentials (mail password, admin password hash) are no longer left sitting in a state file indefinitely after a successful install.
- VIES VAT-number validation now has a real timeout on slow/unresponsive responses, not just on the initial connection.
- Re-validating the same VAT number within its 24-hour cache window no longer burns through the rate limit for no reason.
- Settings are now read from cache on every request instead of running four uncached queries on every single page load.
- A shipped order can no longer be wrongly auto-completed off a stale "shipped" record from months earlier if it was later moved back to Processing and re-shipped.
- OTP resend requests can no longer create a duplicate, guessable one-time code under rapid double-clicking.
- Fixed several smaller inconsistencies: rejecting a refund now stamps a processed timestamp; the password-change form now respects the configured minimum length everywhere; expired-OTP cleanup no longer deletes a code still inside its "recently verified" grace window; a Testimonial rating outside 1–5 is now rejected at the database level, not just in the admin form.
- The Payment Settings page had two buttons both labeled "Test Connection" (Airwallex and Paysera), with nothing distinguishing them — now labeled "Test Airwallex Connection" and "Test Paysera Connection".

### Fixed — Update & Backup Engine
- **Backups could silently include (or crash trying to include) a completely different database's tables** — on any MySQL server where the app's database user also has access to another database (common: one MySQL user shared across multiple sites, or a local dev machine with several local installs), the backup engine's table listing wasn't scoped to the app's own database, so it could pull in a sibling database's tables too. Found and fixed via a real end-to-end update rehearsal against a genuine multi-database MySQL server, where it crashed the pre-update backup outright.
- **A backup or update that failed at exactly the wrong moment could leave the app permanently locked out of every future backup and update** — if turning maintenance mode back off (itself a database write) failed while cleaning up after a failure, the lock-release step that should always run next never got the chance, and recovering required manually deleting a lock file by hand. All three cleanup paths (success, failure, and a failure during start-up itself) now release the lock unconditionally, and a start-up failure no longer has its real error message masked by a secondary cleanup error.
- **The scheduled daily update check could crash outright if the mail server wasn't configured or was temporarily down** — notifying admins of a new version is a side effect of a successful check, not the check itself; a failed notification is now logged and safely retried on the next run instead of taking the whole command down with it.

### Performance — built for the ~100k product catalog
- **Bulk Update Products** now processes matching products in chunks instead of loading the entire matched set into memory at once — removes a real memory/timeout risk on a broad filter against a large catalog.
- Added missing database indexes backing the admin product list's default sort and the out-of-stock navigation badge's query.
- **OEM partial/substring search** (storefront fallback, admin table search, admin global search) no longer forces a full table scan on every keystroke — now backed by a MySQL full-text index. Also fixed a pagination bug this surfaced: search results with many identically-priced/stocked products (common right after a bulk import) could shift between pages on reload.
- **"Regenerate sitemap now"** no longer risks running past the request timeout on a large catalog — it now runs as a background job.
- **The storefront OEM search box's autocomplete dropdown is now actually wired up** — the caching and API endpoint behind it already existed but nothing ever called it; it now suggests matches live as you type, with keyboard navigation.
- Guest visitors now get a short-lived, browser-only cache header on safe pages (home, search, brand, blog, CMS pages) — a repeat view or back/forward navigation can skip a full round-trip to the server.

### Performance — caching, Cloudflare CDN, and image optimization
- **Fixed 6 more hot pages/queries sitewide that ran uncached (or cached but never invalidated) on every single visit** — homepage featured-brand product counts, the manufacturer directory, condition lookups, blog listing/sidebar filters, the homepage-override page lookup, and Search Console's status panel. Each now caches with a proper on/off toggle and invalidates the moment the underlying data changes, rather than serving stale counts or re-querying needlessly.
- **Static assets and uploaded media now ship gzip/Brotli-compressed with a 1-year immutable cache header** (`/build`, `/storage`) — previously served uncompressed with no cache header at all, so a repeat visitor re-downloaded every CSS/JS/image file on every page.
- **New image optimization pipeline for uploads** (Media Library, blog/page editor, logos) — automatically resizes oversized images and re-compresses to WebP, configurable (or fully off) from Performance settings. Never applied to refund evidence photos, which must stay exactly as the customer submitted them.
- **New Cloudflare CDN integration** (Performance settings, opt-in, off by default) — purge-only by design: a Test Connection action, a manual "Purge Everything" action, and automatic purging of `sitemap.xml` whenever it regenerates. Deliberately does not push any Cloudflare zone settings (Browser Cache TTL, Auto Minify, etc.) — those are shown as dashboard guidance instead, to configure directly on Cloudflare.
- **Closed 3 more caches with no admin on/off switch** (condition list, homepage hero stats, Search Console status panel) — previously always on with no way to disable; now each has its own toggle, matching the sections/manufacturers caches that already had one.
- **Below-the-fold images now lazy-load** (brand grids, blog/manufacturer listings) — toggleable in Performance settings; the first/hero image on any page always loads immediately regardless of the setting.
- **Preconnect/DNS-prefetch hints** for Google Tag Manager, Facebook Pixel, and Crisp Chat — emitted only when that integration is actually configured, so the browser can open the connection before it's needed instead of after.
- **Releases are now cryptographically signed** — every update is verified against a signing key baked into the app before it's allowed to apply, closing a gap where a tampered release manifest or zip could otherwise be applied even if its checksum matched.

## 1.0.15 — 2026-08-09

### Added
- **Paysera added as a second card payment gateway alongside Airwallex** — wired in the same way as Airwallex (raw HTTP, no SDK): OAuth2 client-credentials auth, order + payment-link creation, and a signature-verified webhook. Card (Airwallex) and Paysera are offered side by side at checkout as independent options.
- **"Hold Funds Until Shipment" for Airwallex card payments** (opt-in, off by default — existing behavior is unchanged unless enabled) — authorizes and holds the customer's card at checkout instead of charging immediately; the charge only actually happens when the order ships (or an admin captures it early from the order page), so you're never left charging a customer for an order that turns out unfulfillable.
- **Git-managed installs now cryptographically verify the exact code `git checkout` pulls down**, not just a downloaded zip's signature — closes a gap where a compromised or re-pushed git remote could have served different code under a validly-signed release tag without detection.

### Security
- **Fixed a path-traversal vulnerability in cross-server backup restore** — a restore manifest's file path was joined onto the restore destination without sanitization, which could allow a crafted backup manifest to write outside the intended restore directory.
- **The legacy `backup:database` command exposed your database password to other local users on shared hosting** — it was passed to `mysqldump` as a plain command-line argument, visible to anyone on the same server via `ps aux` or `/proc/<pid>/cmdline`. Now passed through a temporary, permission-locked credentials file. If you've run this specific command on a shared host, consider rotating that database password.

### Fixed
- **The `/api/cart/*` endpoints used by the mobile app were completely broken** — every single request (add to cart, update quantity, apply coupon, etc.) failed outright due to a routing mismatch, plus a wrong method name and wrong service calls on top. All cart API endpoints now work correctly, with new regression tests covering them.
- **A double-click (or slow-network retry) on "Place Order" could create two paid orders from the same cart** — checkout now locks the cart during order creation so a second concurrent submission cleanly fails instead of double-charging.
- **The payment-success and payment-return pages could fail to recognize a payment that had actually completed successfully**, due to a status comparison bug — affected both Airwallex and Paysera checkouts.
- **Invoice PDFs from different orders placed in the same month could silently overwrite one another** — the save path wasn't unique per order. Every invoice is now saved under its own order number.
- **Invoice PDFs were printing customer names in all-lowercase** ("John Doe" rendered as "john doe" on the billing document).
- **The mobile app's checkout could accept a shipping method that doesn't actually serve the customer's destination country**, and the mobile shipping-methods endpoint had no way to filter by country at all — both fixed; requesting an out-of-zone method is now rejected server-side, and `/api/shipping-methods?country_code=..` now filters correctly.
- **VAT number validation could wrongly reject a valid EU VAT number** when its own embedded country prefix (e.g. the "DE" in "DE123456789") disagreed with a separately-selected country field — the VAT number's own prefix now always takes priority.
- **A coupon configured as "0 = unlimited" uses could incorrectly block every customer from using it (per-customer limit) or reject its own use at checkout (total limit) despite having just been accepted as valid** — both limits now correctly treat 0 the same as no limit at all, matching what the admin panel's own help text has always said.
- **A single-use coupon could, under concurrent checkouts, be redeemed more than once** — usage tracking now locks correctly so this can't happen.
- **A coupon's discount amount could go stale if the cart changed after the coupon was applied** (adding/removing items after applying a % coupon), leading to an incorrect final discount on the order. The discount is now recalculated fresh against the final cart, immediately before the order is placed.
- **Abandoned-cart recovery emails could be marked "sent" even when the email actually failed to deliver**, which meant that customer would never get a retry. The record is now only marked sent once delivery genuinely succeeds.
- **A backup could get permanently stuck "running"** after a database error mid-run, silently blocking every future backup and update until manually cleared from the admin panel.
- **The backup restore command showed version-compatibility warnings *after* the destructive confirmation prompt** — you could confirm an overwrite before ever seeing the warning most relevant to that decision. Warnings (and version-check failures) now surface before you're asked to confirm. The documented `--strict-version` safety flag is also now actually usable — it existed in the underlying options but was never exposed on the command line.
- **A failed update rollback could report itself as successful**, hiding a broken update from the Recovery Console at the exact moment its real recovery steps were needed most.
- **A git-managed install with a missing/unreadable `version.json` only warned instead of blocking an update** — since the rollback path for a git install depends on knowing the current version, this risked starting an update with no way back if anything went wrong. Now hard-blocked for git installs specifically (the zip-update path doesn't share this dependency, so it still only warns there).
- **Backup retention (GFS pruning) could evict a different backup type's files sharing the same day's slot** — retention now correctly scopes to each backup profile independently.
- **`storage/logs/install-*.log` and `updates-*.log` grew forever with no cleanup**, unlike every other log type in the app. Now pruned daily in the same sweep as the rest, honoring the existing 30-day retention setting.
- **Paysera payments were sometimes internally mislabeled as "Bank Transfer"**, showing bank-transfer instructions on the payment page for an order that was never a bank transfer. A retried/duplicate Paysera webhook could also fail unnecessarily, and the webhook duplicate-detection window was about 60x shorter than configured (a units bug: minutes vs. seconds). Manual-capture orders could also receive two confirmation emails instead of one.

## 1.0.14 — 2026-07-31

### Added
- **The one-click updater now works for git-managed deployments** — previously it hard-refused to run at all ("update with git, not the one-click updater"), forcing a manual SSH update every release. A new git-based apply path (fetch + checkout the release tag, `composer install`) runs through the exact same backup-first, poll-driven, auto-rollback flow as the zip-based path — Apply Update now does everything for a git deployment too, no manual commands.
- **RolesSeeder/SettingsSeeder/TaxRatesSeeder/CmsFooterPagesSeeder now run automatically on every update** (rewritten to be purely additive — never revoke a permission or overwrite a value an admin already customized), so this release's new permissions, settings, tax rates, and footer pages backfill themselves with no manual `db:seed` commands.
- **Bulk Update Products rebuilt** (Catalog → Bulk Update Products) — filter products by manufacturer, condition, car model, price range, OEM number, or date added, then apply a price change (% or fixed), condition change, active/inactive toggle, delivery time, or MOQ across every match, not just a checkbox-selected page of rows. Every apply is previewable, requires an explicit confirmation, warns on batches over 500 products, can be downloaded as CSV before committing, and is fully revertible with one click from the Bulk Update Log — split across three new permissions (`bulk update product prices/stock/details`) so roles can be scoped per action type. Large batches email `super_admin`s automatically.
- **Country-based VAT** (opt-in, off by default) — Tax Settings gained a toggle and a new Tax Rates page (Commerce) for per-country VAT rates; when enabled, checkout charges the rate of the customer's shipping country instead of one flat rate for everyone, falling back to the flat rate for any country with no active rate configured. Seeded with starting rates for all 32 EU/EEA countries (including the UK) — **verify every rate before enabling**, these are a documented starting point, not a live feed.
- **Missing `returns-policy` and `shipping-information` footer pages** — the storefront footer has linked to these since before this release, but neither page existed in the database (a seeder/footer drift), so both 404'd. Both now ship with real (editable) content in all 5 languages.
- **"Add All EU/EEA Countries" button** on a Shipping Zone's Countries tab — adds the standard 32-country list in one click, skipping any already assigned; doesn't touch existing countries or other zones.
- **"Back to list" button on every resource's Create/Edit/View page** — previously the only way back to a list was the small breadcrumb link at the top.
- **Google/Facebook OAuth credentials moved off `.env`** — set under Settings → Authentication Settings → Social Login (OAuth), stored encrypted in the database, same pattern as Airwallex payment credentials.
- **Nginx deployment support** — `deploy/nginx/oeparts.conf` (previously only Apache's `public/.htaccess` had any web-server config in the repo, despite the README listing Nginx as supported) and `deploy/php-fpm/oeparts-pool-overrides.conf` for upload/execution limits (`.htaccess`'s overrides silently do nothing under PHP-FPM, which is what Nginx and increasingly Apache both actually run). A root-level `.htaccess` now also blocks direct access if a host's document root is ever misconfigured to the project root instead of `public/`.
- **`TRUSTED_PROXIES`** — new opt-in `.env` key for deployments where Nginx/Apache sits in front of PHP-FPM as a reverse proxy, or behind a CDN/load balancer; without it, IP-based blocking and generated `https://` URLs see the proxy's IP/scheme instead of the real client's. Off (no behavior change) unless set.

### Fixed
- **Selecting a Manufacturer filter on Products, Car Models, Categories, or Blog Posts threw a 500** — Filament's default filter-indicator-chip logic string-interpolates the filtered relation's raw attribute, which is a translatable JSON array (not a string) for `manufacturer.name`/`category.name`; the resulting PHP warning is fatal under this app's error-reporting config. Worse, because the filter is session-persisted, the *next* page load 500'd too, with no way back except clearing cookies. All four filters (plus SeoMeta's incomplete `robots` filter dropdown) now render correctly.
- **The Bulk Update Log page 500'd the moment it had any rows** — same root cause as above (a different case of it): `action_type` is cast to a PHP enum, but the page's badge-formatting code compared the raw enum instance against string literals, which never matches, falling through to `ucfirst()` on an object. Existing test coverage never caught this because it only ever exercised the page with an empty table.
- **Fresh installs never ran `storage:link`** — only the update system's post-update steps did, so uploaded product/blog images 404'd on any brand-new install until someone manually ran the command.
- **Footer logo icon was hidden entirely on mobile** (`hidden sm:block`) — unlike the navbar, which always shows its icon — now shown at every screen size, matching the navbar.
- **`.env` cleanup**: removed `AIRWALLEX_*` (never read from `.env` — `PaymentService` only reads Settings → Payment Settings) and `VIES_TIMEOUT` (never referenced anywhere in the codebase).
- **The "Europe" shipping zone had zero countries after seeding** — `ShippingZonesAndMethodsSeeder`'s own docblock claimed a 6-zone pan-European matrix; the actual code created one zone and three methods but never created a single `ShippingCountry` row. Checkout still worked (a missing zone match silently falls back to "every active method"), but zone-based shipping rules had no effect at all. Fresh installs now seed all 32 countries into the zone; existing installs should use the new "Add All EU/EEA Countries" button instead of re-running the seeder (which truncates first).
- **Every zip-based update left the previous release's code sitting in `storage/app/updates/swap-backup/` forever** — kept as a rollback safety net, but nothing ever cleaned up an OLDER update's copy once a newer one succeeded, so disk usage grew by one full core-paths copy per update with no cap. Now pruned automatically the moment the next update's swap succeeds (keeping only the just-applied version's backup).
- **A zip-based (non-git) update never delivered the new `.htaccess` or `deploy/` deploy docs to a live install** — the swap only touches paths explicitly listed in `core_paths`, and both were missing from that list.
- **The System Info memory-usage widget understated any limit set in gigabytes** — `ini_get('memory_limit')` returns a shorthand string like `"5G"`; casting it straight to `(int)` silently drops the unit suffix, understating a gigabyte-scale limit by up to 1024x (e.g. `"5G"` read as 5 bytes-worth of MB instead of 5120).

### Changed
- **Added a `docker compose --profile nginx up` environment** for contributors — every other Docker profile runs PHP's built-in server, which never exercises nginx's own request routing (the `index.php`-only PHP-FPM carve-out, static asset caching, upload-size limits). This profile runs the real nginx + PHP-FPM stack locally against the exact files the live server uses (`deploy/nginx/oeparts.conf`, `deploy/php-fpm/oeparts-pool-overrides.conf`, bind-mounted, not copied), so nginx-specific regressions surface before they ship instead of after.

## 1.0.13 — 2026-07-25

### Added
- **Health Check, Failed Jobs, Cache Dashboard, System Updates, and Backup Management dashboards reworked** — all five now share a consistent dense-row/status-pill visual language instead of ad-hoc layouts. Health Check and Cache Dashboard gained history snapshots (`health:snapshot`, `cache:snapshot`, scheduled every 5 minutes) backing sparkline trends; Failed Jobs gained job-class grouping, exception classification, search, and bulk retry/flush; System Updates gained a pre-flight readiness strip, a visual step-by-step apply progress indicator, and a recent-updates strip; Backup Management gained a storage/last-backup/retention/encryption overview strip.
- **Release channel, auto-apply-security, and backup retention/schedule/stale-lock-threshold are now editable from the admin panel** instead of `.env`-only (System Updates → Update Settings, Backup Management → Backup Settings). Existing `.env` values seed as the initial database defaults.
- **A stuck shared backup/update lock is now visible and recoverable from the admin panel** — previously a crashed or abandoned run could hold the lock indefinitely with zero visibility anywhere in the UI, silently blocking every future backup and update until the hourly cleanup cron happened to catch it. Backup Management now shows the lock's owner and age live, with a "Release stale lock" action that only ever appears for a lock re-confirmed stale at click time — a genuinely in-progress run can never be interrupted this way.
- **System and Content admin navigation flattened from clusters into sidebar nav groups** — every sub-page kept its URL, but dashboard-style pages (tables, multi-column stat rows) are no longer cramped by a secondary cluster navigation panel eating horizontal space.

### Fixed
- **Login could silently fail on any install still served over plain HTTP** — `SESSION_SECURE_COOKIE` defaulted to `true` and the admin panel forced `https://` URL generation on any `APP_ENV=production` regardless of the site's actual scheme, so the browser refused to persist the session cookie on a host without SSL provisioned yet. Login now appeared to succeed but silently never logged you in. Both now follow the app's actual configured scheme.
- **The web installer's progress bar could stall right after creating the admin account** — the "already installed" guard could fire on the very next progress poll (that step legitimately populates the admins table three steps before the run finishes), redirecting the in-progress install away from itself.
- **`ActivityLog::create()` never actually persisted `created_at`** — not mass-assignable, and the model has no automatic timestamps, so every "last cleared" / "last warmed" / "last action" style display reading it (including the pre-existing Health Check page) always showed nothing. Fixed at the model level; can't silently regress per-call-site again.
- **The "Clear Application Cache" action was scanning the wrong Redis connection and prefix**, silently purging nothing on some installs.

## 1.0.12 — 2026-07-24

### Changed
- **Redis is now a recommended production upgrade, not a hard requirement** — removed the boot-time assertion that crashed `/install` on any host without the redis extension. Cache/session/queue now degrade cleanly to file/database/sync drivers when Redis isn't available, and `.env.example` defaults to `file`/`file`/`sync` so a fresh install always boots regardless of what the host offers. Redis is still recommended for production performance — just no longer required to get started.
- **The installer now runs as a chunked, resumable process** (`InstallManager`) instead of one long synchronous request, fixing a bug where a POST-only route made the final "install complete" step unreachable from a real browser session on some hosts.

### Added
- **HTTP-triggered cron fallback** — if a host's real system cron was never configured (or stopped running), scheduled tasks (backups, sitemap refresh, abandoned-cart emails, update checks) now still fire from a normal page load once the scheduler heartbeat goes stale, instead of silently never running. On by default; disable with `CRON_FALLBACK_ENABLED=false` if you have real cron configured and want to skip the (small, throttled) overhead entirely.
- **Fatal-error email notifications** — an uncaught exception inside the admin panel now emails every `super_admin` the moment it happens, instead of leaving a silent white screen with no signal anything broke.
- **Opt-in unattended security updates** — set `OE_UPDATE_AUTO_SECURITY=true` to have a daily scheduled command auto-apply (and auto-roll-back on failure) any release flagged security-only, using the same backup-first, pre-flight-gated update FSM as a manual "Apply Update" click. Off by default; routine feature releases always still require a manual click, and you're emailed the outcome either way.
- **Cross-server restore is now reachable via a dedicated CLI command** (`php artisan oeparts:backup:restore --import-manifest=...`) — see the README's "Moving to a new server" section for the full walkthrough.
- **Admin panel UI strings are now translatable** — labels across all Filament admin resources are wired through `lang/{locale}/admin.php` for the existing 5 languages, instead of being hardcoded English.

## 1.0.11 — 2026-07-21

### Fixed
- **Admin panel topbar logo didn't match the storefront navbar / login page brand mark** — the topbar version was a bare hexagon with a hardcoded, non-hoverable amber dot and a plain single-weight "OeParts" wordmark, missing the hover-rotate, hover color-invert, corner badge, and split-weight wordmark treatment used everywhere else the brand mark appears. Brought it in line with both reference implementations, verified in both light and dark sidebar themes.
- **5 more `canAccess()` calls could crash a real admin page with "Call to a member function hasRole() on null"** — confirmed live again, this time at the last step of an update (`ErrorMonitor::canAccess()`). The v1.0.9 sweep only grepped for the one-liner `auth('admin')->user()->hasRole(...)` shape and missed the equally common two-line variant used by `Filament\Clusters\System`, `ErrorMonitor`, `ServerMonitor`, `QueueMonitor`, and `HelpPage`. All 5 fixed the same way; the regression test no longer hand-lists classes to check — it now scans `app/Filament/` and calls every declared `canAccess()` as a guest automatically, so this class of bug can't quietly reappear via a hand-maintained list again.
- **"Update available" banner text was illegible in dark mode** — it paired a fixed, pale Filament shade variable as background with a semantic text-color token that flips to near-white in dark mode, so light mode looked fine while dark mode rendered the banner (and its "View details" button) essentially invisible. Replaced with explicit Tailwind `dark:` variants matching the pattern already used elsewhere in the codebase.
- **Storefront maintenance page depended on an external CDN Tailwind script with an incomplete local color config** — missing a class used in three places (timestamp, footer strip, copyright line), so those rendered with none of the intended styling; and depending on a CDN load is a poor fit for the one page guaranteed to render during infrastructure trouble anyway. Rewritten to use the same self-hosted `@vite` build as every other page, with a manual "Refresh page" button added alongside the existing passive copy.

### Performance
- **Full/Database backups felt slow on even a small site** — the resumable backup FSM advances one chunk per poll tick by design (shared-hosting safety), but "one chunk" meant exactly one database table-unit and one encrypted part per step regardless of how little work that actually was — tens of poll cycles (each with a floor delay) for a site with 60+ small tables. The database and encryption stages now batch as many whole units as fit within a wall-clock budget (5 seconds each, configurable) before yielding, bounded by time rather than a fixed count so slower hosts and larger tables/parts are still safe.

## 1.0.10 — 2026-07-19

### Fixed
- **The update-preview "I've reviewed the warnings" checkbox never enabled "Confirm & apply"** — the checkbox used a plain `wire:model` (no `.live`), which only syncs to the server on the next Livewire round-trip, while the Confirm button's disabled state is computed server-side from that same value. Checking the box updated the visible checkbox but never triggered a re-render, so on any release with a pre-flight WARNING (e.g. no release signature key configured, or the Recovery Console disarmed — both common on a fresh install with no extra setup) the button stayed permanently disabled with no way to proceed. Confirmed live via a real apply attempt. Changed to `wire:model.live` so checking the box immediately re-evaluates the button.

## 1.0.9 — 2026-07-19

### Fixed
- **A real 500 ("Call to a member function hasRole() on null") could hit any admin page** — 13 `canAccess()` checks across 3 navigation clusters (Settings, Reports, Content) and 10 pages (Cache Dashboard, Health Check, Failed Jobs, Log Viewer, Server Monitor's Scheduled Tasks page, Permission Matrix, Setup Assistant, Content Revisions, Inventory Log, Bulk Update Log) called `auth('admin')->user()->hasRole(...)`/`->hasAnyRole(...)` without a null-safe operator, unlike the rest of the codebase's established `auth('admin')->user()?->hasRole(...) ?? false` pattern. Whenever `auth('admin')->user()` is null while Filament resolves navigation (confirmed live: immediately after applying an in-app update, likely while the session hadn't fully rehydrated post framework-cache-rebuild), this crashed instead of just hiding the nav item. All 13 now use the null-safe pattern, and a new sweep test (`AdminCanAccessNullSafetyTest`) calls every one of them as a guest to make sure this can't quietly regress.

## 1.0.8 — 2026-07-19

### Fixed
- **A multi-step upgrade applied the latest release directly instead of the required intermediate hop** — when an install was more than one release behind and an intermediate release required stepping through in order (e.g. installed 1.0.5, latest 1.0.7, with 1.0.7 only installable from 1.0.6), clicking "Apply update now" always built its manifest from the *latest* release's own fields, ignoring the resolved upgrade path entirely. This applied the final release's zip directly, would have skipped any intermediate hop's migrations, and — since that manifest never carried the intermediate hop's own `min_version_to_update_from` — silently defeated the pre-flight version-compatibility check meant to block exactly this. Confirmed live on a real two-versions-behind install: pre-flight passed and the jump proceeded with no warning shown. `UpdateChecker` now resolves and exposes the correct next release to apply (the first hop in the upgrade path, not the latest), and the apply flow uses it.

## 1.0.7 — 2026-07-19

### Fixed
- **Full Backup could error out with no progress shown** — the file-backup stage backed up (and encrypted) the entire `vendor/` tree by design, which could crash/time out on large installs and gave zero percentage feedback while running. `vendor/` is now excluded from file backups by default (`composer install --no-dev` reproduces it on restore; set `OE_BACKUP_INCLUDE_VENDOR=true` to opt back into the old fully self-contained behaviour), `BackupManager::finalize()` is now wrapped so a late failure surfaces a real error instead of a bare crash, and every backup stage now reports a completion fraction so the dashboard shows a real progress bar and percentage instead of a bare spinner.
- **"Clear Cache" on the Health Check and Cache dashboards did a full `cache:clear` flush** — a full flush can take out sessions sharing the same Redis store, contrary to this project's own "never broad-flush the cache" rule. Both actions now do a targeted, key-scoped purge instead.

### Added
- **Backup type selection** — "Run backup now" now lets an admin choose Database Only, Files Only, or Full (database + files), instead of always running a full backup.
- **Update apply preview** — the "Apply update now" confirm step now shows the actual version jump, download size, migration count, breaking changes, ETA, and every pre-flight check (with any warnings requiring explicit acknowledgement) before an update starts, instead of a generic browser confirm dialog. The in-progress apply view also now shows a step counter and progress bar.
- **SEO: Sitemap regenerate button** — SEO & Meta settings now has a "Regenerate sitemap now" action and shows when the sitemap was last built, instead of only ever running via the daily scheduled job.
- **SEO: 404 monitor** — frontend 404s are now logged (deduplicated by path, with hit counts) and browsable from the admin, with a one-click "Create redirect" action that resolves the log entry.

### Changed
- **Settings pages save immediately** — replaced the "Save Actions" dropdown → "Preview Changes" → "Confirm Save" three-click flow with a single, direct Save button across every settings page. The change is still recorded in the settings activity log entries written to the main Activity Log; "Reset to Defaults" (a bulk overwrite) still asks for confirmation first.
- Removed the standalone "Settings Activity Log" page from the Settings grid (redundant with the main Activity Log).

## 1.0.6 — 2026-07-19

### Fixed
- **Reports → Sales/Search pages 500'd on every real MySQL install ("clicking Reports shows an error")** — confirmed live: `SalesTopProducts`, `SearchFailedQueries`, and `SearchTopSearches` (the "Top Selling Products" / "Failed Queries" / "Top Searches" report tables) all `GROUP BY` a set of columns while only `SELECT`ing an aggregated `MIN(id)`/`COALESCE(...)` alias — but Filament's `TableWidget` appends `ORDER BY {table}.id` for pagination-stable sorting unless told not to (`Table::hasDefaultKeySort()`, default enabled), and that appended clause references the *raw*, non-aggregated `id` column, which isn't functionally dependent on the `GROUP BY`. Under MySQL's default `sql_mode=only_full_group_by` this is a hard SQL syntax error (`SQLSTATE[42000]`), producing a 500 on every visit to the Sales Report page and the Search Intelligence report's two widgets — 100% reproducible on any standard MySQL/MariaDB install, every time. The test suite runs on SQLite (`.env.testing`), which does not enforce `ONLY_FULL_GROUP_BY`, so this shipped completely undetected by `php artisan test`; it only surfaced live, in a real browser against real MySQL. Added `->defaultKeySort(false)` to all three widgets (each already has its own explicit, correct `orderByDesc()`) and a new regression test that checks the actual mechanism (`hasDefaultKeySort()`) rather than relying on a specific database engine's strictness to catch it. `CustomersTop`, the fourth "Top" widget with the same shape, was verified safe as-is — its `GROUP BY` already includes the real `users.id`, so Filament's appended order-by was never invalid there.

## 1.0.5 — 2026-07-19

### Fixed
- **A stalled/corrupt download could permanently block every future update attempt with "HTTP 416"** — `UpdateDownloader::fetch()`'s resume logic only reset the on-disk file when it was *larger* than the expected size (`$from > $size`); a file that ended up sitting at *exactly* the expected size but with the wrong content (`isComplete()`'s sha256 check rejects it — e.g. from a byte-shifted resume, or a race between two concurrent apply attempts) fell through untouched, so every retry — and every future apply attempt, since the file persists on disk across FSM runs — requested `Range: bytes={size}-`, a range past end-of-file that any server correctly rejects with 416. Confirmed live: two separate real update attempts against GitHub's release CDN failed with the identical "Download failed after 4 attempt(s): Download server returned HTTP 416," with no way to recover short of manually finding and deleting the file. Changed the guard to `$from >= $size` so a full-size-but-invalid file is deleted and retried with a clean, no-Range request instead of looping the same invalid range forever.

## 1.0.4 — 2026-07-19

### Fixed
- **A backup abandoned mid-progress could block every future backup AND update indefinitely** — `BackupJanitor::cleanupPartials()` exists precisely to reclaim a run left `running` forever (e.g. an admin navigates away while "Run backup now" is still AJAX-polling, see v1.0.1) and release the shared lock it holds, but nothing ever called it: `BackupRetentionService` explicitly does not ("Failed/partial runs are the BackupJanitor's job, not retention's"), and `BackupDashboard`'s only use of `BackupJanitor` is the unrelated delete action's `purgeFiles()`. A stuck lock made `PreflightService`'s lock check fail for every subsequent update attempt too, surfacing as "Pre-flight failed: A backup or update is already in progress" with no way to resolve it from the UI. Added `oeparts:backup:cleanup-stale` (wraps `cleanupPartials()`) and scheduled it hourly, matching `config('backup.stale_after_seconds')`'s default 1-hour staleness threshold — a stuck lock now self-heals within the hour instead of requiring manual database/filesystem intervention.

## 1.0.3 — 2026-07-19

### Fixed
- **System Updates page looked download-only — the one-click "Apply update now" button was easy to miss** — the page header still read "One-click updates are coming soon — for now, follow the release notes," stale copy left over from before the one-click apply FSM (Chunk 3.5) shipped, even though `startApply()`/`pollApply()` have worked since. The prominent "Download release" button also rendered above the "Apply update now" section, reinforcing the impression that downloading was the only option. Fixed the header copy to describe the actual one-click flow, moved "Apply update now" to render first (the primary, most-visible action), and demoted "Download release" to an outlined secondary link labelled "Download release (manual install)" for admins without `apply updates` permission or who prefer a manual install.

## 1.0.2 — 2026-07-19

### Fixed
- **Settings pages had no way back except a small breadcrumb link** — every one of the 34 pages under the Settings cluster (34 concrete `SettingsPage` subclasses + the Activity Log table page) had only Save/Discard/Reset-to-Defaults actions in the form footer; the only path back to the Settings overview was a single-word cluster breadcrumb above the header, easy to miss. `SettingsPage::getHeaderActions()` now adds an explicit "Back to Settings" header action (linking to the cluster index) inherited by every subclass; the 3 pages that already had their own header actions for page-specific tools (`EmailSettings`' Send Test Email, `PaymentSettings`' Test Connection, `PerformanceSettings`' Test Cache) now merge it in via `...parent::getHeaderActions()` instead of overriding it away. `SettingsActivityLog` (which extends `Filament\Pages\Page` directly, not `SettingsPage`, since it's a table page) gets its own copy of the same action for consistency.

## 1.0.1 — 2026-07-19

### Fixed
- **Backup Management — "Run backup now" no longer hangs on "Running"** — the button dispatched `RunBackupJob`, which runs the entire backup (full profile, including `vendor/` by design) synchronously via `Artisan::call('oeparts:backup')`. Under `QUEUE_CONNECTION=sync` (the documented shared-hosting setup with no supervisor — README, CLAUDE.md rule #41) this ran the whole backup inline within the web request, blocking well past the web server's/PHP's timeout and leaving the run stuck at `running` with no progress, exactly as the Backup Engine's own chunked design (rule #48) was built to avoid. `BackupDashboard::runNow` now only calls `BackupManager::start()` (fast) and hands off to a new `pollBackup()` method, AJAX-polled one chunk per tick — the same pattern already used by the Update Engine's apply flow (`SystemUpdates::pollApply`). Also resumes polling automatically if the admin reloads the page mid-backup. `RunBackupJob`/`oeparts:backup` are unchanged and still correct for the scheduled cron backup, which has no web-request timeout to respect.

## 1.0.0 — 2026-07-19

Initial public release.

### Added
- Full Laravel 12 B2B/B2C e-commerce platform for genuine OEM auto parts — search-first, no product images, Industrial Blueprint design system
- 55 custom database tables + 8 framework tables
- OEM search engine with normalization, cross-references, and autocomplete
- 20 core modules (search, catalog, orders, payments, shipping, CMS, SEO, etc.)
- FilamentPHP 5.6.7 admin panel with 35+ resources, 4 clusters, 19 settings pages
- 5-language support (EN, DE, LT, FR, ES)
- 12 mail classes, 15 queue jobs, 25 email templates (HTML + plain text)
- Industrial Blueprint storefront design with 14 homepage sections
- Airwallex payment integration (card + bank transfer)
- Web installer wizard (6-step) + demo data seeder
- **OrderService** — centralized order lifecycle management with status transition validation, invoice number generation, and payment handling
- **ShippingService** — EU shipping zone detection, country-based method selection, free shipping threshold calculation, delivery estimation
- **HealthCheckService** — comprehensive system health checks (database, cache, queue, storage, scheduler, assets), surfaced via a `/health` endpoint and an admin dashboard
- **In-App Update & Recovery System** — a one-click, pure-PHP update mechanism built for shared hosting: automatic release detection with in-panel notifications, a 12-point safety pre-flight gate, chunked/resumable and mandatorily-encrypted (AES-256-GCM) backups with off-site (S3/SFTP) support and GFS retention, atomic file-swap updates with post-update verification and automatic rollback on failure, and a framework-independent Recovery Console for disaster recovery when the app itself can't boot
- Cryptographically signed releases (RSA-SHA256) with SHA-256 checksum verification
- GitHub Actions CI/CD: automated test suite (PHP 8.2/8.3/8.4 matrix) + tag-triggered release build/publish pipeline
- Branding system (colors/logo configurable from admin settings)
- CLAUDE.md — comprehensive AI coding rules documenting all critical patterns (bcmath, auth guards, cache rules, SEO, OTP, VIES)
- GitHub-quality documentation (README, SECURITY.md, CODE_OF_CONDUCT.md)

### Fixed
- JSON-LD structured data rendering under Laravel 12's new `@context` Blade directive (escaped to `@@context` across 9 storefront views)
- Installer, admin font, and legacy gradient-CSS cleanups
