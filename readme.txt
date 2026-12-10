=== Appinio Search – AI Semantic & Multilingual Product Search for WooCommerce ===
Contributors: appinio
Tags: woocommerce, semantic search, ai search, product search, multilingual
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI semantic, multilingual, typo-tolerant product search for WooCommerce. Auto-syncs your catalog and adds a smart search widget.

== Description ==

Found a bug or have an idea? Tell us on [GitHub](https://github.com/app-in-io/appin-woocommerce/issues).

Appinio Search connects your WooCommerce store to Appinio AI Search — semantic, typo-tolerant product search that understands what shoppers *mean*, not just the keywords they type. It also speaks 100+ languages out of the box, including true cross-language search: a query typed in one language finds products described in another.

The plugin does two things:

1. **Keeps your catalog in sync** — every product create, update, stock change, trash, and restore is pushed to Appinio automatically, in real time. A one-click Bulk Sync indexes your entire catalog in background batches.
2. **Adds AI search to your storefront** — drops the `<semantic-search>` widget onto your store, wired to your existing search box, so shoppers get instant, relevance-ranked results.

The plugin is a thin integration layer: all AI, indexing, embedding, and ranking runs on the Appinio cloud service. You need an Appinio account and an API key to use it.

= At a glance =

* 100+ languages, true cross-language search — no separate configuration per language.
* Semantic + typo-tolerant — understands meaning and intent, not just exact keywords.
* Real-time sync + one-click Bulk Sync — every change pushed automatically, whole catalog indexed in background batches.
* 17+ product fields mapped — including variable/grouped products, brand, and attributes.
* Managed cloud backend (bge-m3 embeddings), EU-hosted; BYOK (bring your own LLM key) supported.

= Features =

* Sign up from the plugin — create your Appinio account with an email + one-time code, no dashboard round-trip; your API keys are set up automatically.
* Multilingual & cross-language — 100+ languages out of the box; a query in one language finds products described in another.
* Real-time product sync — create, update, stock change, trash, and restore are all pushed automatically.
* Debounced & reliable — Action Scheduler coalesces WooCommerce's multiple saves into one API call, so a single edit never triggers duplicate indexing.
* One-click Bulk Sync — index your whole catalog in background batches, with a live progress indicator.
* Rich field mapping — title, description, price, sale/compare-at price, currency, image, stock, SKU, categories, tags, rating, review count, brand, and product attributes.
* Variable & grouped products — the parent is indexed with min/max variation price and aggregated attributes; grouped products include their children.
* AI search widget — the `<semantic-search>` element, loaded from the Appinio CDN and auto-wired to your store's search input.
* Light / Dark / Auto appearance — pick a widget theme, or let Auto match your store's background.
* AI search button — add an "AI search" button with a block or the `[appinio_search_button]` shortcode. Set its label (translatable with Polylang or WPML), colours and icon in the settings.
* Category-aware — on category pages the widget scopes results to that category automatically.
* Status guard — only published products are indexed; drafts and trashed products are removed from the index.
* HPOS compatible — declares WooCommerce High-Performance Order Storage compatibility.

= Requirements =

* WordPress 6.3+
* WooCommerce 8.0+
* PHP 8.1+
* An active Appinio account — [sign up at app-in.io](https://app-in.io).

== External services ==

This plugin relies on the Appinio cloud service to provide AI search. It is **not** self-hosted.

**What is sent and when:**

1. When a product is created, updated, or its stock changes — and during Bulk Sync — the plugin sends that product's data (title, description, price, currency, image URL, stock status, SKU, categories, tags, rating, review count, brand, attributes, and the product's language when Polylang or WPML sets one) to the Appinio API (`https://api.app-in.io`), authenticated with your secret API key. Appinio indexes it for search. Each request to the Appinio API also carries your site language (the default language of Polylang or WPML when one is active, otherwise the WordPress Site Language setting; for example `nl`). Appinio uses it as your store's default search language.
2. When a product is trashed or unpublished, the plugin sends a delete request containing the product ID.
3. On every storefront page load (once a Public Key is configured), the plugin loads the Appinio search widget JavaScript from `https://cdn.app-in.io/v1/search.js`. The visitor's browser fetches this file directly from Appinio's CDN, which receives standard HTTP request metadata (IP address, user agent, referrer).
4. When a shopper searches, the widget sends the query text and your Public Key to the Appinio API, which returns ranked results.
5. If you register from within the plugin, your email address, store name, store URL, and admin language are sent to the Appinio API (`https://api.app-in.io`) to create your account and email you a one-time verification code. This happens only when you choose to sign up from the plugin.

No customer personal data is sent — only your store's product catalog, shoppers' search queries, and (if you register in-plugin) your own account email.

**Terms and privacy:**

* Terms of Service: [https://app-in.io/terms](https://app-in.io/terms)
* WooCommerce Service Terms (product schedule): [https://app-in.io/woocommerce/eula](https://app-in.io/woocommerce/eula)
* Privacy Policy: [https://app-in.io/privacy](https://app-in.io/privacy)
* Data Processing Agreement (GDPR): [https://app-in.io/dpa](https://app-in.io/dpa)

Using this plugin means the search widget script runs in visitors' browsers and product data is transmitted to Appinio. Please update your own site's privacy notice accordingly.

== Installation ==

1. Upload the plugin via **Plugins → Add New → Upload Plugin**, or install it from the WordPress.org plugin directory.
2. Activate the plugin (WooCommerce must be active).
3. Go to **WooCommerce → Appinio Search**.
4. **Create your account right here**: enter your email and store name, then the 6-digit code we email you. Your keys are set up automatically. (Already have a key? Paste your **API Key** `sk_live_...` instead — [get it at my.app-in.io](https://my.app-in.io).)
5. Click **Sync All Products** to index your catalog.
6. The storefront widget uses your **Public Key** (`pk_live_...`), set automatically on registration or entered manually, plus an optional custom search-input CSS selector.

== Support ==

* Bug reports and feature requests: [github.com/app-in-io/appin-woocommerce/issues](https://github.com/app-in-io/appin-woocommerce/issues)

== Frequently Asked Questions ==

= Do I need an Appinio account? =

Yes. The plugin is a WooCommerce integration for the Appinio cloud service. Create an account and get your API keys at [my.app-in.io](https://my.app-in.io).

= Does it support multiple languages and cross-language search? =

Yes. Appinio Search understands 100+ languages out of the box, including true cross-language search — a query typed in one language can find products described in another. No per-language setup required.

= How is this different from a keyword search plugin? =

Keyword plugins match the literal words a shopper types, so typos, synonyms, or descriptive phrasing ("warm winter jacket") often return nothing. Appinio Search uses semantic AI embeddings to understand intent and meaning, so it finds relevant products even when the query doesn't share exact words with the product title or description.

= Where do I find my API Key and Public Key? =

In the Appinio dashboard under **Sites → API Keys**. The secret key (`sk_live_...`) is used for syncing; the public key (`pk_live_...`) is safe to expose in the browser and powers the search widget.

= Will it slow down my store? =

No. Syncing happens in the background via Action Scheduler. The search widget loads as a deferred ES module from the Appinio CDN.

= Does it handle variable and grouped products? =

Yes. Variable products are indexed as the parent with min/max variation prices and aggregated attributes. Grouped products include their children.

= How does real-time sync avoid duplicate API calls? =

WooCommerce saves a product several times per edit. The plugin debounces these through Action Scheduler with a short coalesce window, so only one sync fires per edit.

= What happens when I unpublish or trash a product? =

It is removed from the Appinio index automatically. Only published products stay indexed.

= Can I re-index everything from scratch? =

Yes. Use **Delete All from Index**, then **Sync All Products**.

= How do I add an AI search button? =

Add the **AI search button** block (in the Widgets category), or put the shortcode `[appinio_search_button]` in a page, a post or a widget. A click on the button opens the AI search. The shortcode takes two optional attributes: `label="Find a product"` and `variant="icon"` (icon only). The button shows only when a Public Key is set.

= How do I change the button's label, colours or icon? =

Go to **WooCommerce → Appinio Search → AI Search Button**. The label, the button colour, the text colour and the icon apply to every button. Leave the label empty to show "AI search" in the visitor's language. With Polylang or WPML, translate your own label under their string translations. A label set on a single block or shortcode wins over the settings. For other styles, your theme's CSS can target `semantic-search-button::part(button)`.

= Can my theme open the AI search from its own code? =

Yes. Dispatch the `appin-search:open` event on `window`:

`window.dispatchEvent(new CustomEvent('appin-search:open'));`

This works on every page where the search widget loads (a Public Key is set).

== Screenshots ==

1. The AI search widget on a WooCommerce storefront returning semantic results.
2. WooCommerce → Appinio Search admin: connection settings, sync status, and Sync All / Delete All controls.
3. WooCommerce → Appinio Search → AI Search Button: label, button colour, text colour and icon for every AI search button.

== Changelog ==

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

= 1.1.0 =
Adds an AI search button (block and shortcode) with label, colour and icon settings. Requires WordPress 6.3 or later.

= 1.0.0 =
First stable release. Adds the site language to API requests for better search in your store's language.

= 0.9.0 =
Public beta.
