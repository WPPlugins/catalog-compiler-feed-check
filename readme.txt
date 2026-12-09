=== Newbs Catalog Feed Check ===
Contributors: newbsprod
Tags: woocommerce, product feed, merchant center, catalog
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find WooCommerce feed errors for free. Run one Google and Meta check for US $0.01 per batch with your own RapidAPI key and a monthly cap.

== Description ==
Open WooCommerce > Catalog Feed Check. The free local checks show product rows and links to the product editor. Variation links open the variable product's variations panel and display the variation ID. Local checks read titles, SKUs, prices and image fields. They do not test remote images or merchant acceptance.

One-time checks start on the current product page. One request checks both Google and Meta for up to 250 published catalog entries and returns product edit links, per-channel counts and specific fields to fix. No daily schedule is required. For example, a missing image can block the same variation in both channels. Add the photo in WooCommerce and run a fresh check to verify the repair.

Daily channel checks require WooCommerce, working WordPress cron, a RapidAPI account enrolled in Catalog Compiler, and an administrator's explicit opt-in. Up to 250 products share a request for Google and Meta. Runs report errors and warnings, link the first 200 findings to their products, and stop on failure or budget exhaustion. A partial run shows the number of checked products.

== Installation ==
1. Install and activate WooCommerce.
2. In Plugins > Add Plugin, search for Newbs Catalog Feed Check, install and activate it. Open WooCommerce > Catalog Feed Check.
3. Optional: enroll in Catalog Compiler on RapidAPI. Enter your key and set a monthly cap of 1 to allow a single request. Choose your market and save with daily checks off. Select Run one Google and Meta check.
4. For recurring coverage, choose a sufficient cap and enable daily checks separately. A wp-config.php constant named CATALOG_COMPILER_RAPIDAPI_KEY overrides the stored key.

== External services ==
Free local checks send no catalog data. When an administrator starts a one-time check or enables daily checks, the plugin sends product IDs/SKUs, titles, descriptions, URLs, prices, availability, identifiers, variety attributes and the chosen market to Catalog Compiler through catalog-compiler.p.rapidapi.com. The key authenticates your RapidAPI account. Customer, order and payment records are not used. Each attempt reserves one cent of the installation's calendar-month API allowance before sending. Failed attempts remain reserved. RapidAPI's separate bandwidth charges and calls made by other applications are outside this cap.
Service terms: https://feeds.newbsscraping.com/terms
Service privacy: https://feeds.newbsscraping.com/privacy
RapidAPI terms: https://rapidapi.com/terms
RapidAPI privacy: https://rapidapi.com/privacy

== Changelog ==
= 1.1.0 =
Run one Google and Meta check from any product page, with a shared monthly cap, duplicate-submission protection and per-channel results.
= 1.0.2 =
Update the link that opens RapidAPI pricing from the plugin settings.
= 1.0.1 =
Identify the Newbs release and WordPress.org contributor in the plugin metadata.
= 1.0.0 =
Local product findings, variation edit links and opt-in daily catalog checks with a monthly request allowance.
