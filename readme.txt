=== MX AutoSearchTyper – Animated Search Placeholder ===
Contributors: media-x
Tags: search, search suggestions, typing animation, woocommerce, search analytics
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 9.0
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your search field suggests what to look for: best sellers, offers and top searches, typed into its placeholder for each page.

== Description ==

An empty search field tells shoppers nothing. MX AutoSearchTyper makes it suggest what to look for: it types example searches into the field's grey placeholder, such as "Bestseller: Trail Runner X" on a category page or "On sale: Winter jackets" on the front page. Shoppers accept a suggestion with one key and go straight to the results.

It works with the search you already have: the standard WordPress search, your theme's search, the WordPress and WooCommerce search blocks, and live-search plugins such as FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search and Ajax Search Lite. Nothing is written into the field until the shopper types or accepts a phrase.

**Step-by-step user guide:** [MX AutoSearchTyper documentation](https://media-x.hr/en/docs/mx-autosearchtyper/)

= Works with your existing search =

* **WordPress search:** the standard search form and search widget of any theme, and the WordPress search block, work out of the box, with no setup.
* **FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search and Ajax Search Lite:** the phrases are typed into their search field, and an accepted phrase opens their live suggestions with products instead of a results page. A product picked in their dropdown is counted in the statistics as a search from the field.
* **Themes and blocks:** WooCommerce and Storefront, the WordPress search block, the WooCommerce product search block and Woodmart have ready selectors.
* **Any other theme:** a button finds the search fields on your home page and writes their selector for you. Separate desktop and mobile search fields both work: each page types into the one the visitor sees.
* **Phones:** a search the theme opens with an icon starts typing as soon as it opens.
* Your search, its results and its settings stay exactly as they are; nothing is replaced.

= Smart phrases, page by page =

* **Tokens** fill in live values from your shop for the page shown: the category, tag or brand, the number of products, best sellers by real sales, products on sale, new products, and the most frequent searches you approve.
* **Phrase sets** give the front page, shop, categories (with their subcategories and products), tags, brands, product pages, pages and languages their own phrases, with priorities when several apply.
* **After a search without results** the field suggests something broader or a product worth seeing.
* **Ready on activation:** example phrases and sets with tokens, so they fit any shop (in your site's language where a translation is available). Where no phrase has a value, starter phrases from your largest categories and best sellers are used.
* **Live preview** on the settings screen, and the admin bar on every page shows which phrases it types and why.

= One key to search =

* In the focused empty field the phrase stays as a suggestion: Enter, → or a second click or tap accepts it; on phones, the keyboard's Search key.
* A phrase with a token searches only its value: "Bestseller: Trail Runner X" searches for "Trail Runner X".
* Phrases ending in … or ? ("Search products…", "What are you looking for today?") are invitations: shown, never searched.
* Tab always moves on, so keyboard users passing through are never stopped.

= Search statistics without cookies =

* What shoppers search for, which phrases they see and use, and what they do not find. Off until you switch it on.
* Searches without results become phrases with one click.
* Reports per phrase, search, page and language, for the last 7, 30 or 90 days or your own dates.
* Left out (each can be changed): the shop's staff, bots and link previews, junk searches, very short searches and words you block.
* No cookies, IP addresses or user accounts. Records are deleted automatically after the period you choose.
* Optional Google Analytics 4 / Google Tag Manager events: ast_focus, ast_submit, ast_phrase_click and ast_zero_results.

= Multilingual =

* Phrases can be translated with WPML or Polylang string translation, or each language gets its own phrase sets.

= Light, fast and accessible =

* About 8 KB gzipped, no jQuery, loaded only on pages with a search form (and on search results pages while the statistics are on).
* Token values are cached for an hour; pages without a search form run no extra database queries for visitors.
* Visitors who prefer reduced motion see one still phrase; the field keeps a stable accessible name; typing pauses while the mouse is over the field and in hidden tabs.
* Three rounds a day by default, and once a shopper has been in the field the animation stops on that page.

= Import and export =

* Phrases and phrase sets as a JSON file, to move them between sites or keep a copy.

Settings: Settings > AutoSearchTyper.

== Installation ==

1. Install the plugin from Plugins > Add New (search for "MX AutoSearchTyper") or upload the ZIP file, then activate it.
2. Open Settings > AutoSearchTyper. Example phrases and phrase sets are already filled in: the search field starts typing at once, and you can change them to fit your shop.
3. Open your shop as an administrator: the admin bar item "Search phrases" shows which phrases each page types and why. If a page has no animation, it says why, and the Search field section offers ready selectors for common themes and search plugins.

== Frequently Asked Questions ==

= Does it replace my search? =

No. It animates the placeholder of the search field you already have: the theme's, a search block, or a live-search plugin's (FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search, Ajax Search Lite). Their search and results stay as they are.

= Which search plugins and themes does it work with? =

The standard WordPress search works out of the box. FiboSearch, Advanced Woo Search, YITH WooCommerce Ajax Search and Ajax Search Lite, the WordPress and WooCommerce search blocks, WooCommerce and Storefront, and Woodmart have ready selectors. Any other theme works too: the Search field tab finds the search fields on your home page and writes their selector.

= What happens with a live-search plugin when a shopper accepts a phrase? =

Its own suggestions with products open, as if the shopper had typed the phrase, so they can pick a product directly. This can be switched off (Live search), and then the phrase is searched like any other.

= My theme's search field does not type. What can I do? =

Open the page as an administrator: the admin bar item "Search phrases" says why. If it says no search form was found, set Load the script to Always on the Search field tab, or use the button that finds the search fields on your home page.

= Can I show different phrases on category, brand or product pages? =

Yes, with phrase sets. Each set applies to the page types, categories, tags, brands, pages or languages you choose, and tokens fill in the category, brand or best sellers of the page shown.

= Where do the best sellers and other product names come from? =

From your shop: best sellers by real sales, the newest products and products on sale, only those a shopper can buy and find (published, visible, in stock). Values are refreshed every hour; no cron job is needed.

= Can visitors' searches appear in the field? =

Only searches you approve. The {{top_search}} token shows the most frequent searches that found something, but only those approved in the Searches report, because visitors' words become text everyone sees.

= Can it type something into a visitor's search? =

Only when the visitor accepts a phrase (Enter, → or a second click or tap). Until then nothing is written into the field.

= Does it work on phones? =

Yes. A search the theme opens with an icon starts typing when it opens; the first tap stops typing and offers the phrase, the second accepts it. Animation on phones can be switched off.

= Does it work with page caching? =

Yes. Settings apply once the page cache is cleared, and the statistics also count visits to cached pages.

= Does it work without WooCommerce? =

Yes. Without WooCommerce there are no product tokens and conditions; phrases, sets for pages and languages, accepting and statistics work.

= Will it slow down my site? =

The script is about 8 KB gzipped, without jQuery, and by default loads only on pages with a search form, and on search results pages while the statistics or Google Analytics events are on (with "Always" on every page). Token values (best sellers, products on sale and so on) are cached for an hour; with automatic detection, pages without a search form run no extra database queries for visitors.

= What does it store about visitors? =

No cookies. The visitor's browser keeps a date and a round counter in its local storage, so the phrases are shown only as often as you set (3 rounds a day by default); it is never sent anywhere. Nothing is recorded on the site until you switch on the built-in statistics; then only the events listed under Privacy, without cookies, IP addresses or user accounts. Google Analytics 4 / Tag Manager events are sent only if you switch them on.

= Can I translate the phrases? =

Yes: with WPML or Polylang string translation, or with phrase sets limited to a language.

= What happens when I delete the plugin? =

Its settings and statistics are deleted, unless you switch on Keep settings and statistics on the Statistics tab.

== Screenshots ==

1. The demo: the phrases change with the page type, and a click keeps the phrase as a suggestion.
2. Example searches are typed into the placeholder of the theme's search field.
3. A click into the field keeps the phrase as a suggestion; Enter or → accepts it.
4. Together with FiboSearch: the accepted phrase opens its suggestions with products.
5. General phrases with tokens that are filled in for the page shown.
6. A phrase set for category pages.
7. Accepting a phrase, and live search with search plugins.
8. Built-in statistics: searches, searches without results and phrase clicks.
9. Searches without results become phrases with one click.
10. What is left out of the statistics: staff roles, bots, junk, short searches and blocked words.
11. The admin bar shows which phrases a page types and why.
12. On a phone, in the search the theme opens with its icon.

== Privacy ==

* No cookies. To show the phrases only as often as configured, the visitor's browser keeps a counter in its local storage (keys beginning with mxast:); it is never sent anywhere. With endless rounds nothing is stored. When search events are sent (built-in statistics, or GA4/GTM on the site), a search is counted once per browser session: the session storage keeps a mark for it (keys beginning with mxast:s: followed by the search's signature, never its words), deleted when the tab is closed. A search with an e-mail address is passed to GA4/GTM without its words.
* Built-in statistics (off by default) are stored in this site's own database tables: event type (focus on the field, search sent from it, search results page, phrase accepted), the search words or the phrase shown, the number of results, the phrase set, the page path (a search address such as /search/words/ without the words), the language and the time, and for fast reports the same counts per day (event type, language, and search words, phrase or page). A search containing an e-mail address is stored without its text, and a page path containing one not at all. No IP address, cookie, browser identifier or user account is stored. Records are deleted automatically after the retention period (90 days unless changed) and can be deleted by hand; uninstalling removes them unless you chose to keep them. The statistics endpoint (/wp-json/mxast/v1/event) is public and accepts only these fields; a search counts only with the signature of its results page, and a signed search can be sent again (a cached results page must keep counting), which the limits bound: at most 300 events a minute (filter mxast_events_per_minute); past 20,000 events a day (filter mxast_events_per_day) only the daily counts go on. To limit requests per visitor, the IP address is used only as a salted hash in memory, and only with a persistent object cache.
* Google Analytics 4 / Google Tag Manager (off by default, independent of the built-in statistics; switched on on the Statistics tab): if the site already loads gtag.js or a dataLayer, the events ast_focus, ast_submit, ast_phrase_click and ast_zero_results are passed to it with the phrase, phrase set and language (and the search words for searches without results). They are then subject to that service and your consent setup.
* Suggested text for your privacy policy is added to Settings > Privacy > Policy Guide.

== Third-party materials ==

Admin icons follow Lucide (https://lucide.dev), some of them derived from Feather.

Lucide – ISC License. Copyright (c) 2026 Lucide Icons and Contributors. Permission to use, copy, modify, and/or distribute this software for any purpose with or without fee is hereby granted, provided that the above copyright notice and this permission notice appear in all copies. THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.

Feather (icons Lucide derives from it) – MIT License. Copyright (c) 2013-present Cole Bemis. Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions: The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software. THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.

== Changelog ==

= 1.0.0 =
* First version.
