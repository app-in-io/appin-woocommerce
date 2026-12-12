# Spec: Index WooCommerce Product Bundles
Status: Implemented

## Context & Goal
Stores with the Product Bundles extension (type `bundle`, class `WC_Product_Bundle`)
get bundles in the index only by chance (save hook), with a wrong price (base price
only) and a stale stock status. Goal: bundles are indexed like variable products:
correct min/max price, contents, fresh stock.

## Functional requirements
FR-1: Bulk sync includes products of type `bundle` when that type is registered
      (`wc_get_product_types()` has the key `bundle`). Without the extension the
      query is unchanged.
FR-2: For a bundle, `price` = `get_bundle_price('min')`; `price_min` = the same;
      `price_max` = `get_bundle_price('max')`. When the extension returns '' (no
      individual pricing, or unlimited max), fall back: `price` = `get_price()`,
      `price_max` omitted.
FR-3: `compare_at_price` for a bundle on sale = `get_bundle_regular_price('min')`.
FR-4: A bundle sends `children`: one entry per bundled item visible on the product
      page (`is_visible('product')`), product published; fields as for grouped
      (id, title, url, price, sku, image_url, in_stock) from the bundled product.
FR-5: The bundle `content` ends with one line "Bundle contents: A, B, C" (visible
      item titles) so semantic search finds a bundle by its contents.
FR-6: A bundle is re-synced when the extension updates its stock props
      (`woocommerce_product_object_updated_props` with `bundled_items_stock_status`
      or `bundle_stock_quantity`).
FR-7: A save of a product inside a bundle also schedules a sync of every bundle
      that contains it (`wc_pb_get_bundled_product_map()`), when that function exists.
FR-8: Trashing or deleting a product inside a bundle also schedules a sync of every
      bundle that contains it (same map, read before Product Bundles removes its rows).
FR-9: A bundle lists each product once in `children` and in the contents line, also
      when the store added the same product as two bundled items.
FR-10: A bundle sync does not schedule itself again. Reading a bundle can make Product
      Bundles write its stock props and fire the FR-6 hook; while the plugin maps a
      product in `syncProduct()`, that hook is ignored.

## Acceptance criteria
AC-1: BulkSyncTest: the `wc_get_products` type list contains `bundle` only when it is registered.
AC-2: ProductMapperTest: a dynamic bundle (base 0, min 30, max 55) maps price=30, price_min=30, price_max=55.
AC-3: ProductMapperTest: max '' → no price_max; min '' → price from get_price().
AC-4: ProductMapperTest: on-sale bundle gets compare_at_price from bundle regular min.
AC-5: ProductMapperTest: children hold only visible, published items; content has the contents line.
AC-6: ProductSyncTest: updated_props with a bundle stock prop schedules a sync; other props do not.
AC-7: ProductSyncTest: scheduling a product inside a bundle also schedules the bundle.
AC-9: ProductSyncTest: scheduleDelete of a product inside a bundle schedules the delete and a bundle sync.
AC-10: ProductMapperTest: a product bundled twice appears once in children and the contents line.
AC-11: ProductSyncTest: the FR-6 hook fired during syncProduct() schedules nothing.
AC-8: phpunit, phpstan, pint --test, phpcs all green.

## Non-goals
- Widget "from X" price display (widget repo).
- API / DTO changes (none needed).
- Other extension types (composite, subscriptions, mix-and-match).
- Live test in the local WP harness (optional follow-up).

## Edge cases
- Bundle with no items: no `children`, no contents line.
- Hidden bundled items (`single_product_visibility = hidden`) are not exposed.
- A child product that is catalog-hidden stays out of the index itself; the bundle still lists it.
- Variation children of a bundle: map lookup uses the parent id (the extension does this).
- Bulk sync maps outside `syncProduct()`: a bundle with stale stock props can still get one
  extra single sync after a full sync. Accepted (no loop; the next read finds the props unchanged).

## Open questions
None.
