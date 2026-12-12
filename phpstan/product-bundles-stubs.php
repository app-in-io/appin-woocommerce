<?php

/**
 * Minimal Product Bundles stubs (WooCommerce.com extension, not a dependency of this plugin).
 * Only the members this plugin calls. Signatures follow Product Bundles 8.8.0.
 */
class WC_Product_Bundle extends WC_Product
{
    /**
     * @param  string  $min_or_max  'min' or 'max'.
     * @param  bool  $display
     * @return mixed A price, or '' when there is none.
     */
    public function get_bundle_price($min_or_max = 'min', $display = false) {}

    /**
     * @param  string  $min_or_max  'min' or 'max'.
     * @param  bool  $display
     * @return mixed A price, or '' when there is none.
     */
    public function get_bundle_regular_price($min_or_max = 'min', $display = false) {}

    /**
     * @param  string  $context  'view' or 'edit'.
     * @return array<int, WC_Bundled_Item>
     */
    public function get_bundled_items($context = 'view') {}
}

class WC_Bundled_Item
{
    /**
     * @param  array<string, mixed>  $args
     * @return WC_Product|false
     */
    public function get_product($args = []) {}

    /**
     * @param  string  $where  'product', 'cart' or 'order'.
     * @return bool
     */
    public function is_visible($where = 'product') {}
}

/**
 * Map of bundled item IDs to the IDs of the bundles that contain a product.
 *
 * @param  mixed  $product  WC_Product or product ID.
 * @param  bool  $allow_cache
 * @return array<int, int>
 */
function wc_pb_get_bundled_product_map($product, $allow_cache = true) {}
