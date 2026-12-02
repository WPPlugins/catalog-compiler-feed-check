=== Newbs Catalog Feed Check ===
Contributors: newbsprod
Tags: woocommerce, product feed, merchant center, catalog
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check WooCommerce products and variations locally. Optionally schedule metered Google and Meta checks with a monthly request allowance.

== Description ==
Open WooCommerce > Catalog Feed Check. The free local checks show product rows and links to the product editor. Variation links open the variable product's variations panel and display the variation ID. Local checks read titles, SKUs, prices and image fields. They do not test remote images or merchant acceptance.

Daily channel checks require WooCommerce, working WordPress cron, a RapidAPI account enrolled in Catalog Compiler, and an administrator's explicit opt-in. Up to 250 products share a request for Google and Meta. Runs report errors and warnings, link the first 200 findings to their products, and stop on failure or budget exhaustion. A partial run shows the number of checked products.

== Installation ==
1. Install and activate WooCommerce.
2. Upload the plugin ZIP from Plugins > Add Plugin, activate it, then open WooCommerce > Catalog Feed Check.
3. Optional: enter your own RapidAPI key and monthly request cap. Select the market and default condition, enable paid checks and save. A wp-config.php constant named CATALOG_COMPILER_RAPIDAPI_KEY overrides the stored key.

== External services ==
Free local checks send no catalog data. When an administrator enables paid checks, the plugin sends product IDs/SKUs, titles, descriptions, URLs, prices, availability, identifiers, variety attributes and the chosen market to Catalog Compiler through catalog-compiler.p.rapidapi.com. The key authenticates your RapidAPI account. Customer, order and payment records are not used. Each attempt reserves one cent of the installation's calendar-month API allowance before sending. Failed attempts remain reserved. RapidAPI's separate bandwidth charges and calls made by other applications are outside this cap.
Service terms: https://feeds.newbsscraping.com/terms
Service privacy: https://feeds.newbsscraping.com/privacy
RapidAPI terms: https://rapidapi.com/terms
RapidAPI privacy: https://rapidapi.com/privacy

== Changelog ==
= 1.0.2 =
Update the link that opens RapidAPI pricing from the plugin settings.
= 1.0.1 =
Identify the Newbs release and WordPress.org contributor in the plugin metadata.
= 1.0.0 =
Local product findings, variation edit links and opt-in daily catalog checks with a monthly request allowance.
