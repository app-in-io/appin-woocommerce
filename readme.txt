=== AppIn Search – AI Semantic & Multilingual Product Search for WooCommerce ===
Contributors: appinio
Tags: woocommerce, semantic search, ai search, product search, multilingual
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI product search for WooCommerce that understands meaning, typos and 100+ languages. Free plan. Set up inside WordPress in minutes.

== Description ==

Found a bug or have an idea? Tell us on [GitHub](https://github.com/app-in-io/appin-woocommerce/issues).

AppIn Search connects your WooCommerce store to AppIn AI Search — semantic, typo-tolerant product search that understands what shoppers *mean*, not just the keywords they type. It also speaks 100+ languages out of the box, including true cross-language search: a query typed in one language finds products described in another.

Everything happens inside WordPress. Install the plugin, enter your email and the code we send you, and the setup wizard does the rest: it creates your free AppIn account, sets up the keys, sends your products and turns on the AI search. You do not have to visit another website.

See it on a demo store (46 seconds):

https://www.youtube.com/watch?v=Cih96MxnYpU

The plugin does three things:

1. **Keeps your catalog in sync.** Every product create, update, stock change, trash and restore goes to AppIn automatically. "Sync all products" sends the whole catalog in background batches and removes products that are no longer published.
2. **Adds AI search to your storefront.** A click in your store's search field opens the AI search window. You can also add an AI search button, or keep your standard search and use only the button.
3. **Shows your plan and usage in WP admin.** On the **Plan & account** tab you see your plan, this month's searches and your keys. You upgrade, manage payment or use your own AI provider key from there.

The AI, indexing and ranking run on the AppIn cloud service. The plugin connects your store to it.

= At a glance =

* Set up in WordPress — sign up with your email and a one-time code. No dashboard, no copying keys.
* 100+ languages, true cross-language search — no separate configuration per language.
* Semantic and typo-tolerant — understands meaning and intent, not just exact keywords.
* Real-time sync — every product change goes to the search automatically.
* Plan, usage and billing in WP admin — plus your own AI provider key (OpenAI, Azure OpenAI, Anthropic, Google Gemini or Mistral) if you want one.

= Plans =

* **Free** — 200 search requests a month for one store, with every search feature. No card.
* **Pro** — €49 a month in the EU, CHF 49 in Switzerland, $49 elsewhere, excluding VAT. 100,000 search requests and 10 million AI tokens a month for one store.
* **Pro trial** — while our founding programme is open, a new store gets Pro free for 2 months, without a card. When the trial ends, the store moves to the Free plan. Nothing is deleted.

You upgrade, pay and download invoices on the **Plan & account** tab in WP admin. Payment goes through Stripe. Plans and limits apply to the AppIn cloud service, not to the plugin code: the plugin itself is free and complete.

= Features =

* Setup wizard — connect the store, run the first sync and set up the search widget in three short steps.
* Four tabs after the setup — **Dashboard**, **Sync settings**, **Widget** and **Plan & account**.
* Dashboard — how the AI search does for your store: searches, the click-through rate and the share of searches that found products, compared with the period before; the top searches, with the products the AI search and the standard WooCommerce search find for each; the searches with no results and the searches without a click. The product sync and the usage of your plan at a glance. Choose the last 7, 30 or 90 days.
* Status line — one sentence says whether the AI search works, with one button to fix it when it does not.
* Multilingual and cross-language — 100+ languages out of the box; a query in one language finds products described in another.
* Real-time product sync — create, update, stock change, trash and restore are all sent automatically.
* Debounced and reliable — Action Scheduler merges WooCommerce's multiple saves into one API call, so one edit never sends a product twice.
* Sync all products — sends your whole catalog in background batches with a live progress bar, and removes unpublished products from the search.
* Rich field mapping — title, description, price, sale/compare-at price, currency, image, stock, SKU, categories, tags, rating, review count, brand and product attributes.
* Variable and grouped products — the parent is indexed with min/max variation price and aggregated attributes; grouped products include their children.
* Product Bundles — bundles are indexed with the bundle price range and the products they contain.
* AI search window — opens from your store's search field. The plugin finds the search field of most themes by itself.
* AI results page — a search from the search field (Enter) and "Show all results" show AI results on your store's search page. After a search from the search field, pages and posts still come from your standard search. "Show all results" opens the product results page of WooCommerce, with prices and Add to cart. When the AI search finds one product, WooCommerce opens that product. If AppIn does not answer, the page shows your standard results. This also works with themes that make their own product lists on the search page, for example Jupiter X.
* Keep your standard search — choose "Only the AI search button", and your search field works as before.
* AI search button — add it with a block or the `[appinio_search_button]` shortcode. Set its label (translatable with Polylang or WPML), colours and icon on the **Widget** tab, with a live preview.
* Light / Dark / Auto — pick a widget theme, or let Auto match your store's background.
* Your brand colours — set the accent, background and text colour of the search window on the **Widget** tab, with a live preview. No CSS needed.
* Category-aware — on category pages the search window shows results from that category.
* Usage notices — WordPress tells you at 80% and 100% of your monthly allowance.
* Upgrade and billing — upgrade to Pro, change the card, download invoices or cancel from WP admin. Payment runs on Stripe.
* Status guard — only published products are indexed; drafts and trashed products are removed from the search.
* HPOS compatible — declares WooCommerce High-Performance Order Storage compatibility.

= Requirements =

* WordPress 6.3+
* WooCommerce 8.0+
* PHP 8.1+
* An AppIn account. The setup wizard creates one for free; you only need an email address.

== External services ==

This plugin relies on the AppIn cloud service to provide AI search. It is **not** self-hosted.

**What is sent and when:**

1. When a product is created, updated, or its stock changes — and during "Sync all products" — the plugin sends that product's data (title, description, price, currency, image URL, stock status, SKU, categories, tags, rating, review count, brand, attributes, and the product's language when Polylang or WPML sets one) to the AppIn API (`https://api.app-in.io`), authenticated with your secret API key. AppIn indexes it for search. Each request to the AppIn API also carries your site language (the default language of Polylang or WPML when one is active, otherwise the WordPress Site Language setting; for example `nl`). AppIn uses it as your store's default search language.
2. When a product is trashed or unpublished, the plugin sends a delete request containing the product ID.
3. On every storefront page load (once a Public Key is configured), the plugin loads the AppIn search widget JavaScript from `https://cdn.app-in.io/v1/search.js`. The visitor's browser fetches this file directly from AppIn's CDN, which receives standard HTTP request metadata (IP address, user agent, referrer).
4. When a shopper searches, the widget sends the query text and your Public Key to the AppIn API, which returns ranked results. With each search it also sends a random id for that search, and the id of the search it replaces when the shopper typed on, so the search analytics can skip searches cut short by typing or by clearing the field. The ids identify a search, never the shopper. When the shopper clicks a result, a suggested product or "Show all results", the widget reports that click with the product, its position and the path of the page (without the part after `?`).
5. When you connect the store, your email address, store name, store URL and admin language are sent to the AppIn API (`https://api.app-in.io`). AppIn creates your account, or finds the account of a store that was connected before, and emails a one-time verification code. When you paste a secret key instead, the plugin sends it to the AppIn API to check it.
6. On the plugin's settings screen, the plugin reads your plan, usage and keys from the AppIn API, and sends your store's base country so AppIn can show prices in your currency. When you save an own AI provider key on the **Plan & account** tab (under **Advanced → AI provider**), the plugin sends that key to the AppIn API, which stores it encrypted and uses it for your store's AI requests. On the **Dashboard** tab, the plugin reads the search counts, the queries that found nothing, the queries without a click and the top search queries of your store for the chosen period from the AppIn API. For each top query it runs the standard WooCommerce search of your store in WordPress, which sends nothing to AppIn. When you disconnect the store, the plugin asks the AppIn API to revoke the store's keys.
7. Payment: when you click **Upgrade** or **Manage payment and invoices**, the plugin asks the AppIn API for a payment page and opens it. Payment runs on Stripe (`https://checkout.stripe.com`, `https://billing.stripe.com`), which collects your card, billing address and VAT number. The plugin never sees your card details. Stripe's terms: [https://stripe.com/legal](https://stripe.com/legal); privacy: [https://stripe.com/privacy](https://stripe.com/privacy).
8. Results page: when a shopper opens the first page of a new search on your store's search results page (not a later page, a sort or a filter of it, and not the page that "Show all results" opens), the plugin tells the AppIn API that the search came from the results page, so the Dashboard can count those searches. With that search the plugin also sends the shopper's user agent (the browser name and version that the browser reports, up to 512 characters). AppIn stores it with the search and uses it only to leave searches by bots out of the Dashboard.
9. Plugin status: when a connected store (one with a saved secret key) activates, deactivates or deletes the plugin, or saves a new key, the plugin tells the AppIn API which of these happened. The request carries that event, your store's address (so AppIn can ignore a staging copy of the store) and your secret key; a store that never connected sends nothing. When you delete the plugin, AppIn also revokes the store's keys, the same as **Disconnect**. Your AppIn account, search index and plan stay.

Your store's product catalog, shoppers' search queries, the shopper's user agent with a results-page search (item 8) and your own account email are sent. The plugin sends no names, email addresses or orders of your customers.

**Terms and privacy:**

* Terms of Service: [https://app-in.io/terms](https://app-in.io/terms)
* WooCommerce Service Terms (product schedule): [https://app-in.io/woocommerce/eula](https://app-in.io/woocommerce/eula)
* Privacy Policy: [https://app-in.io/privacy](https://app-in.io/privacy)
* Data Processing Agreement (GDPR): [https://app-in.io/dpa](https://app-in.io/dpa)

Using this plugin means the search widget script runs in visitors' browsers and product data is transmitted to AppIn. Please update your own site's privacy notice accordingly.

== Installation ==

1. Upload the plugin via **Plugins → Add New → Upload Plugin**, or install it from the WordPress.org plugin directory.
2. Activate the plugin (WooCommerce must be active).
3. Go to **WooCommerce → AppIn Search**. A short setup wizard opens.
4. **Connect**: enter your email and store name, agree to the terms, then enter the 6-digit code we email you. A new store gets a free AppIn account, and both keys are set up for you. You do not have to visit another website.
   Did AppIn support give you a secret key (`sk_live_...`)? Click **Enter the key** and paste it. The public key is filled in for you.
5. **First sync**: the wizard sends your published products to AppIn and shows the progress. You can go on while it runs.
6. **Search widget**: choose how visitors open the AI search and the widget theme, then click **Finish**.

After the wizard, the settings screen has four tabs: **Dashboard**, **Sync settings**, **Widget** and **Plan & account**.

== Support ==

* Bug reports and feature requests: [github.com/app-in-io/appin-woocommerce/issues](https://github.com/app-in-io/appin-woocommerce/issues)
* Source code: [github.com/app-in-io/appin-woocommerce](https://github.com/app-in-io/appin-woocommerce). The settings screen is a compiled JavaScript app. Its source is in `admin/src` of the repository. To build it, run `npm ci && npm run build`.

== Frequently Asked Questions ==

= How much does it cost? =

The Free plan costs nothing and includes 200 search requests a month. Pro costs €49 / CHF 49 / $49 a month, excluding VAT. While our founding programme is open, a new store can try Pro free for 2 months, without a card. See "Plans" above.

= Do I need an AppIn account? =

Yes, but you create it inside the plugin. The setup wizard asks for your email, sends you a 6-digit code and creates a free account. You do not have to visit another website. Your plan, usage and keys are on the **Plan & account** tab.

= Does it support multiple languages and cross-language search? =

Yes. AppIn Search understands 100+ languages out of the box, including true cross-language search — a query typed in one language can find products described in another. No per-language setup required.

= How is this different from a keyword search plugin? =

Keyword plugins match the literal words a shopper types, so typos, synonyms, or descriptive phrasing ("warm winter jacket") often return nothing. AppIn Search uses semantic AI embeddings to understand intent and meaning, so it finds relevant products even when the query doesn't share exact words with the product title or description.

= Where do I find my API Key and Public Key? =

On the **Plan & account** tab, under **Advanced → Account & keys**. The public key (`pk_live_...`) powers the search widget and is safe to show in the browser. The secret key (`sk_live_...`) sends your products; the plugin shows only its first characters. The wizard sets up both keys, so you do not have to copy them.

= Will it slow down my store? =

No. Syncing happens in the background via Action Scheduler. The search widget loads as a deferred ES module from the AppIn CDN.

= Does it handle variable and grouped products? =

Yes. Variable products are indexed as the parent with min/max variation prices and aggregated attributes. Grouped products include their children. Bundles from the Product Bundles extension are indexed with the bundle price range and the products they contain.

= How does real-time sync avoid duplicate API calls? =

WooCommerce saves a product several times per edit. The plugin debounces these through Action Scheduler with a short coalesce window, so only one sync fires per edit.

= What happens when I unpublish or trash a product? =

It is removed from the AppIn index automatically. Only published products stay indexed.

= Can I re-index everything from scratch? =

Yes. On the **Sync settings** tab, under **Advanced**, use **Remove all products**, then **Sync all products**.

= How do visitors open the AI search? =

In two ways. Both open the same search window, with the same look. You choose which ones your store uses.

* **Search field** (on by default): a visitor clicks the search field of your store, and the AI search opens. The plugin finds the search field of most themes by itself.
* **AI search button** (optional): a visitor clicks the button, and the AI search opens. You add the button where you want it, for example in the header or on the home page.

The button is useful when you want to keep your standard search, when your theme has no search field, when the AI search does not open from the search field, or when you want a clear way to the AI search. On the **Widget** tab you choose the way, and the tab shows how the search works with your settings.

= Can I keep my standard search? =

Yes. On the **Widget** tab, under **How visitors open the AI search**, choose **Only the AI search button**. The search field of your store then works as before. Add the AI search button, so visitors can open the AI search next to it. Under **Search results** you choose, apart from each other, which results visitors see after a search from the search field (Enter) and after **Show all results** in the AI search window: AI results or the standard results of your store.

= How do I add an AI search button? =

Add the **AI search button** block (in the Widgets category) to a page or a post, or to the header of a block theme (**Appearance → Editor**). In the classic editor, a widget area or a page builder, put the shortcode `[appinio_search_button]` where the button goes. A click on the button opens the AI search. The shortcode takes two optional attributes: `label="Find a product"` and `variant="icon"` (icon only). The button shows only when a Public Key is set.

= How do I change the button's label, colours or icon? =

Go to **WooCommerce → AppIn Search → Widget**. The label, the button colour, the text colour and the icon apply to every button. Leave the label empty to show "AI search" in the visitor's language. With Polylang or WPML, translate your own label under their string translations. A label set on a single block or shortcode wins over the settings. For other styles, your theme's CSS can target `semantic-search-button::part(button)`.

= How do I give the search window the colours of my brand? =

Go to **WooCommerce → AppIn Search → Widget**, card **Search window look**. Set the **Accent colour** (prices, links and the product under the pointer), the **Background colour** and the **Text colour** of the search window. The preview shows the result before you save. The colours apply to the light and the dark theme. Clear a colour to go back to the default. Make sure that the text and the accent are easy to read on the background.

= I lost the key, or I reinstalled the plugin. How do I connect again? =

Run the wizard again and enter the email address the store was registered with. AppIn emails that address a code. The store gets a new key pair, and the old keys stop working. Your index, plan and settings stay. For a store that is already registered, only that email address gets a code; the plugin does not say which address it is. If no code arrives, write to support@app-in.io.

= What does "Disconnect store" do? =

On the **Plan & account** tab, under **Advanced → Account & keys**, **Disconnect store** asks AppIn to revoke the store's keys and removes them from the plugin. Products stop syncing and the search widget stops working. Your index, plan and settings stay, so you can connect again later with the account email. **Issue new keys** in the same place replaces both keys without disconnecting (use it when a key may have leaked).

= Can I use my own AI provider key? =

Yes. On the **Plan & account** tab, under **Advanced → AI provider**, choose OpenAI, Azure OpenAI, Anthropic, Google Gemini or Mistral and paste your key. AppIn checks the key with the provider before it saves it, and stores it encrypted. With your own key, AI costs go to your provider account and the monthly AI token limit no longer applies. The request limit of your plan still applies. Choose **AppIn AI** to go back to the AI included in your plan.

= How do I upgrade or cancel my plan? =

On the **Plan & account** tab. **Upgrade to Pro** opens Stripe Checkout, which collects your card, billing address and VAT number and shows the price in your store's currency. **Manage payment and invoices** opens the Stripe customer portal: change the card, download invoices or cancel. A canceled plan stays active until the end of the paid month. To change the billing address or VAT number after payment, write to support@app-in.io. A plan from another source (an invoice, or the Shopify app) is managed by AppIn support.

= What happens when I reach my monthly limit? =

At 80% and at 100% of the request or AI token allowance, WordPress shows a notice on the WooCommerce and AppIn Search screens. The **Plan & account** tab shows the usage and the date the allowance starts again.

= Can my theme open the AI search from its own code? =

Yes. Dispatch the `appin-search:open` event on `window`:

`window.dispatchEvent(new CustomEvent('appin-search:open'));`

This works on every page where the search widget loads (a Public Key is set).

== Screenshots ==

1. The AI search window on a WooCommerce store: "lightweight shelter for two people" finds the right tents, with photo, category and price.
2. The setup wizard: enter your email and store name, then the code we send you. The plugin creates your account and keys.
3. The Sync settings tab: the status line says the AI search works and finds all published products. "Sync all products" and automatic sync are below it.
4. The Widget tab: how visitors open the AI search, which results they see, and a preview of the search window and the AI search button.
5. The Plan & account tab: your plan, this month's searches, and the AI provider and key settings.

== Changelog ==

= 1.9.0 =
* Changed: the Dashboard counts the searches in the AI search window and on your results page together, and leaves search engine robots and other crawlers out. The click-through rate stays a rate of the AI search window searches, because only the window records clicks. A results-page search now sends the visitor's browser name (user agent) to AppIn, so AppIn can recognise crawlers. See "External services", item 8.

= 1.8.0 =
* New: a connected store tells AppIn when the plugin is activated, deactivated or deleted. When you delete the plugin, AppIn revokes the store's keys, the same as "Disconnect". See "External services", item 9.

= 1.7.1 =
* Readme: a demo video.

= 1.7.0 =
* New: "Show all results" in the AI search window can show the number of products, for example "Show all results (8)", when the search is certain of it. It shows on stores with WPML or Polylang, with "AI results", when WooCommerce does not hide out-of-stock products.

= 1.6.3 =
* Fixed: "Show all results" in the AI search window opens the WooCommerce product results page, with prices, Add to cart, filters and sorting. Before, some themes showed the products as blog posts.
* Changed: the plugin is called "AppIn Search" again. Your settings do not change.

= 1.6.2 =
* Fixed: with themes such as Jupiter X, the search results page keeps the theme's normal look (title, sidebar, "New search") when the AI search finds products that the exact words do not. Before, a small typo showed the AI products in the theme's "No results" layout.
* Fixed: translations follow the rules of each WordPress translation team (Dutch, German, Estonian, Ukrainian).
* New: Swiss German translation.

= 1.6.1 =
* Readme: plans and prices.

= 1.6.0 =
* Fixed: themes that make their own product list on the search results page, for example Jupiter X, now show the AI search results in that list too. Before, a small typo showed "No results" on such a page, although the AI search found products.
* New: the setting "Show AI results in the search lists of your theme" on the Widget tab, in the card Search results. It is on by default. Turn it off only if the search results page shows wrong products.
* Changed: the author name on the Plugins screen links to app-in.io.

= 1.5.0 =
* New: the Dashboard tab opens first. It shows the search analytics of your store for the last 7, 30 or 90 days: the searches, the click-through rate and the share of searches with results, compared with the period before.
* New: the top searches, with the products the AI search found and the products the standard WooCommerce search finds for the same words.
* New: the searches with no results and the searches without a click, so you see what shoppers looked for and did not find.
* Changed: the Sync tab is now called Sync settings. The product sync and the plan usage also show on the Dashboard.
* Changed: the AI search window marks a search the visitor replaced while still typing, so the analytics count only real searches.

= 1.4.0 =
* New: colours of the AI search window. On the Widget tab, set the accent, background and text colour of the search window to match your brand.
* New: support for the WooCommerce Product Bundles extension. Bundles appear in the AI search with the bundle price and stock, and a search finds a bundle by the products it holds.
* Changed: the look settings on the Widget tab are two cards: the search window and the AI search button.
* Fixed: a colour field without a colour no longer reads "Custom". The field shows which default applies.
* Fixed: the AI results page waits up to 20 seconds for a slow search, so it no longer falls back to "0 results".
* Fixed: a search from a pretty search URL (/search/term/) sends the plain term to the AI search.

= 1.3.2 =
* Changed: the Dutch, German, Estonian and Ukrainian translations follow the glossary of each WordPress translation team.
* New: a German formal (Sie) translation.

= 1.3.1 =
* Changed: the plugin page on wordpress.org now describes the 1.3.0 admin app, with new screenshots.
* Changed: the "Enter the key" hint no longer points to the Appinio dashboard. Use this path for a secret key that Appinio support gave you.

= 1.3.0 =
* New: a new admin page under WooCommerce → Appinio Search. A short wizard connects the store, runs the first sync and sets up the search widget. After that, three tabs: Sync, Widget and Plan & account.
* New: keep your standard search. On the Widget tab, choose "Only the AI search button": the search field of your store works as before, and visitors open the AI search with the AI search button. You also choose which results visitors see after a search from the search field and after "Show all results": AI results or the standard results of your store.
* New: "Sync all products" also removes products that are no longer published from the search.
* New: see your plan, this month's search and AI usage, and your keys in WP admin. A notice shows when you reach 80% and 100% of your allowance.
* New: lost or deleted keys? Connect again with the store owner's email. Appinio sends a code to that email, and the plugin gets new keys.
* New: upgrade to Pro, manage your subscription and use your own AI provider key from WP admin.
* New: disconnect the store from the plugin. Your index and subscription stay.

= 1.2.0 =
* Internal: the plugin can now also be built for the WooCommerce Marketplace. Nothing changes for installs from wordpress.org.

= 1.1.0 =
* New: AI search button. Add it with the "AI search button" block or the `[appinio_search_button]` shortcode. A click opens the AI search.
* New: button settings under WooCommerce → Appinio Search: label (translatable with Polylang or WPML), button colour, text colour and icon.
* New: your theme can open the AI search with the `appin-search:open` event.
* Fix: a Shop Manager can now save the plugin settings. Before, saving showed "Sorry, you are not allowed to manage options for this site".
* WordPress 6.3 or later is now required.

= 1.0.0 =
* First stable release: the plugin leaves the public beta.
* The plugin now sends your site language (for example `nl`) with each request to the Appinio API. Appinio uses it as the default search language of your store. Product languages from Polylang or WPML are unchanged.

= 0.9.2 =
* Confirmed compatibility with WordPress 7.1 ("Tested up to" bumped). No changes to the plugin's behavior.

= 0.9.0 =
* Public beta — first release.
* Real-time WooCommerce product sync (create, update, stock, trash, restore) via Action Scheduler.
* One-click Bulk Sync and Delete All from Index with live progress.
* Full field mapping including variable/grouped products, brand, and attributes.
* AI search widget (`<semantic-search>`) loaded from the Appinio CDN, auto-wired to the store search input and category-aware.
* HPOS compatibility.

== Upgrade Notice ==

= 1.9.0 =
The Dashboard counts every search, on the results page too, and leaves bots out.

= 1.8.0 =
The plugin tells AppIn when it is activated, deactivated or deleted.

= 1.7.1 =
Readme: a demo video.

= 1.7.0 =
"Show all results" can show the number of products.

= 1.6.3 =
"Show all results" opens the WooCommerce product results page. The plugin name is "AppIn Search".

= 1.6.2 =
The search results page of themes such as Jupiter X keeps its normal look after a typo. Translation fixes and Swiss German.

= 1.6.1 =
Readme: plans and prices.

= 1.6.0 =
Shows the AI search results in the search lists of themes such as Jupiter X, so a typo on the search results page no longer shows "No results".

= 1.5.0 =
Adds a Dashboard with the search analytics of your store: top searches, searches with no results and searches without a click.

= 1.4.0 =
Adds search window colours and support for WooCommerce Product Bundles. The AI results page now waits up to 20 seconds for a slow search.

= 1.3.0 =
New admin page with a setup wizard, usage and plan overview, reconnect by email, and subscription management in WP admin.

= 1.1.0 =
Adds an AI search button (block and shortcode) with label, colour and icon settings. Requires WordPress 6.3 or later.

= 1.0.0 =
First stable release. Adds the site language to API requests for better search in your store's language.

= 0.9.0 =
Public beta.
