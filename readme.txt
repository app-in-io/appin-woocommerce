=== Appinio Search – AI Semantic & Multilingual Product Search for WooCommerce ===
Contributors: appinio
Tags: woocommerce, semantic search, ai search, product search, multilingual
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.3.0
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
5. When you connect the store, your email address, store name, store URL and admin language are sent to the Appinio API (`https://api.app-in.io`). Appinio creates your account, or finds the account of a store that was connected before, and emails a one-time verification code. When you paste a secret key instead, the plugin sends it to the Appinio API to check it.
6. On the plugin's settings screen, the plugin reads your plan, usage and keys from the Appinio API, and sends your store's base country so Appinio can show prices in your currency. When you save an own AI provider key on the **Plan & account** tab (under **Advanced → AI provider**), the plugin sends that key to the Appinio API, which stores it encrypted and uses it for your store's AI requests. When you disconnect the store, the plugin asks the Appinio API to revoke the store's keys.
7. Payment: when you click **Upgrade** or **Manage payment and invoices**, the plugin asks the Appinio API for a payment page and opens it. Payment runs on Stripe (`https://checkout.stripe.com`, `https://billing.stripe.com`), which collects your card, billing address and VAT number. The plugin never sees your card details. Stripe's terms: [https://stripe.com/legal](https://stripe.com/legal); privacy: [https://stripe.com/privacy](https://stripe.com/privacy).

No customer personal data is sent — only your store's product catalog, shoppers' search queries, and your own account email.

**Terms and privacy:**

* Terms of Service: [https://app-in.io/terms](https://app-in.io/terms)
* WooCommerce Service Terms (product schedule): [https://app-in.io/woocommerce/eula](https://app-in.io/woocommerce/eula)
* Privacy Policy: [https://app-in.io/privacy](https://app-in.io/privacy)
* Data Processing Agreement (GDPR): [https://app-in.io/dpa](https://app-in.io/dpa)

Using this plugin means the search widget script runs in visitors' browsers and product data is transmitted to Appinio. Please update your own site's privacy notice accordingly.

== Installation ==

1. Upload the plugin via **Plugins → Add New → Upload Plugin**, or install it from the WordPress.org plugin directory.
2. Activate the plugin (WooCommerce must be active).
3. Go to **WooCommerce → Appinio Search**. A short setup wizard opens.
4. **Connect**: enter your email and store name, agree to the terms, then enter the 6-digit code we email you. A new store gets a free Appinio account, and both keys are set up for you. (Already have a key? Choose **I already have a secret key** and paste the secret key `sk_live_...` — [find it at my.app-in.io](https://my.app-in.io). The public key is filled in for you.)
5. **First sync**: the wizard sends your published products to Appinio and shows the progress. You can go on while it runs.
6. **Search widget**: choose the widget theme and how the plugin finds your search field, then click **Finish**.

After the wizard, the settings screen has three tabs: **Sync**, **Widget** and **Plan & account**.

== Support ==

* Bug reports and feature requests: [github.com/app-in-io/appin-woocommerce/issues](https://github.com/app-in-io/appin-woocommerce/issues)
* Source code: [github.com/app-in-io/appin-woocommerce](https://github.com/app-in-io/appin-woocommerce). The settings screen is a compiled JavaScript app. Its source is in `admin/src` of the repository. To build it, run `npm ci && npm run build`.

== Frequently Asked Questions ==

= Do I need an Appinio account? =

Yes. The plugin is a WooCommerce integration for the Appinio cloud service. The setup wizard creates a free account for you with an email code. You can also manage the account at [my.app-in.io](https://my.app-in.io).

= Does it support multiple languages and cross-language search? =

Yes. Appinio Search understands 100+ languages out of the box, including true cross-language search — a query typed in one language can find products described in another. No per-language setup required.

= How is this different from a keyword search plugin? =

Keyword plugins match the literal words a shopper types, so typos, synonyms, or descriptive phrasing ("warm winter jacket") often return nothing. Appinio Search uses semantic AI embeddings to understand intent and meaning, so it finds relevant products even when the query doesn't share exact words with the product title or description.

= Where do I find my API Key and Public Key? =

On the **Plan & account** tab, under **Advanced → Account & keys**. The public key (`pk_live_...`) powers the search widget and is safe to show in the browser. The secret key (`sk_live_...`) sends your products; the plugin shows only its first characters. Both are also in the Appinio dashboard under **Sites → API Keys**.

= Will it slow down my store? =

No. Syncing happens in the background via Action Scheduler. The search widget loads as a deferred ES module from the Appinio CDN.

= Does it handle variable and grouped products? =

Yes. Variable products are indexed as the parent with min/max variation prices and aggregated attributes. Grouped products include their children.

= How does real-time sync avoid duplicate API calls? =

WooCommerce saves a product several times per edit. The plugin debounces these through Action Scheduler with a short coalesce window, so only one sync fires per edit.

= What happens when I unpublish or trash a product? =

It is removed from the Appinio index automatically. Only published products stay indexed.

= Can I re-index everything from scratch? =

Yes. On the **Sync** tab, under **Advanced**, use **Remove all products**, then **Sync all products**.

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

Go to **WooCommerce → Appinio Search → Widget**. The label, the button colour, the text colour and the icon apply to every button. Leave the label empty to show "AI search" in the visitor's language. With Polylang or WPML, translate your own label under their string translations. A label set on a single block or shortcode wins over the settings. For other styles, your theme's CSS can target `semantic-search-button::part(button)`.

= I lost the key, or I reinstalled the plugin. How do I connect again? =

Run the wizard again and enter the email address the store was registered with. Appinio emails that address a code. The store gets a new key pair, and the old keys stop working. Your index, plan and settings stay. For a store that is already registered, only that email address gets a code; the plugin does not say which address it is. If no code arrives, write to support@app-in.io.

= What does "Disconnect store" do? =

On the **Plan & account** tab, under **Advanced → Account & keys**, **Disconnect store** asks Appinio to revoke the store's keys and removes them from the plugin. Products stop syncing and the search widget stops working. Your index, plan and settings stay, so you can connect again later with the account email. **Issue new keys** in the same place replaces both keys without disconnecting (use it when a key may have leaked).

= Can I use my own AI provider key? =

Yes. On the **Plan & account** tab, under **Advanced → AI provider**, choose OpenAI, Azure OpenAI, Anthropic, Google Gemini or Mistral and paste your key. Appinio checks the key with the provider before it saves it, and stores it encrypted. With your own key, AI costs go to your provider account and the monthly AI token limit no longer applies. The request limit of your plan still applies. Choose **Appinio AI** to go back to the AI included in your plan.

= How do I upgrade or cancel my plan? =

On the **Plan & account** tab. **Upgrade to Pro** opens Stripe Checkout, which collects your card, billing address and VAT number and shows the price in your store's currency. **Manage payment and invoices** opens the Stripe customer portal: change the card, download invoices or cancel. A canceled plan stays active until the end of the paid month. To change the billing address or VAT number after payment, write to support@app-in.io. A plan from another source (an invoice, or the Shopify app) is managed by Appinio support.

= What happens when I reach my monthly limit? =

At 80% and at 100% of the request or AI token allowance, WordPress shows a notice on the WooCommerce and Appinio Search screens. The **Plan & account** tab shows the usage and the date the allowance starts again.

= Can my theme open the AI search from its own code? =

Yes. Dispatch the `appin-search:open` event on `window`:

`window.dispatchEvent(new CustomEvent('appin-search:open'));`

This works on every page where the search widget loads (a Public Key is set).

== Screenshots ==

1. The AI search widget on a WooCommerce storefront returning semantic results.
2. WooCommerce → Appinio Search admin: connection settings, sync status, and Sync All / Delete All controls.
3. WooCommerce → Appinio Search → Widget: how visitors open the AI search, which results they see, how to add the AI search button, and the look of the search window and the button.

== Changelog ==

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

= 1.3.0 =
New admin page with a setup wizard, usage and plan overview, reconnect by email, and subscription management in WP admin.

= 1.1.0 =
Adds an AI search button (block and shortcode) with label, colour and icon settings. Requires WordPress 6.3 or later.

= 1.0.0 =
First stable release. Adds the site language to API requests for better search in your store's language.

= 0.9.0 =
Public beta.
