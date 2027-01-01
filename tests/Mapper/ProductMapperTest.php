<?php

declare(strict_types=1);

namespace Appinio\Tests\Mapper;

use Appinio\I18n\LanguageResolver;
use Appinio\Mapper\ProductMapper;
use Appinio\Tests\Concerns\MocksWooCommerceProduct;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

class ProductMapperTest extends TestCase
{
    use MocksWooCommerceProduct;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_to_api_data_includes_category_and_category_id(): void
    {
        $product = $this->makeWcProduct();

        $term = Mockery::mock('WP_Term');
        $term->name = 'Shoes';
        $term->term_id = 42;
        $term->parent = 0;

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_cat' => [$term],
            default => false,
        });

        $mapper = new ProductMapper;
        $data = $mapper->toApiData($product);

        self::assertSame('Shoes', $data['category']);
        self::assertSame(42, $data['category_id']);
    }

    public function test_category_and_category_id_null_when_no_terms(): void
    {
        $product = $this->makeWcProduct();

        Functions\when('get_the_terms')->justReturn(false);

        $mapper = new ProductMapper;
        $data = $mapper->toApiData($product);

        self::assertArrayNotHasKey('category', $data);
        self::assertArrayNotHasKey('category_id', $data);
    }

    public function test_category_uses_deepest_term(): void
    {
        $product = $this->makeWcProduct();

        $parent = Mockery::mock('WP_Term');
        $parent->name = 'Clothing';
        $parent->term_id = 10;
        $parent->parent = 0;

        $child = Mockery::mock('WP_Term');
        $child->name = 'Shoes';
        $child->term_id = 42;
        $child->parent = 10;

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_cat' => [$parent, $child],
            default => false,
        });

        $mapper = new ProductMapper;
        $data = $mapper->toApiData($product);

        self::assertSame('Shoes', $data['category']);
        self::assertSame(42, $data['category_id']);
    }

    public function test_maps_base_scalar_fields(): void
    {
        $product = $this->makeWcProduct();
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('1', $data['id']);
        self::assertSame('Test Product', $data['title']);
        self::assertSame("Short desc\n\nFull desc", $data['content']);
        self::assertSame(29.99, $data['price']);
        self::assertSame('EUR', $data['currency']);
        self::assertTrue($data['in_stock']);
        self::assertFalse($data['on_sale']);
        self::assertSame('simple', $data['product_type']);
        self::assertSame('TEST-001', $data['sku']);
        self::assertSame(4.5, $data['rating']);
        self::assertSame(10, $data['reviews_count']);
        // Not on sale and no image → these keys are filtered out.
        self::assertArrayNotHasKey('compare_at_price', $data);
        self::assertArrayNotHasKey('image_url', $data);
    }

    public function test_sku_absent_when_empty(): void
    {
        $product = $this->makeWcProduct(['get_sku' => '']);
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertArrayNotHasKey('sku', $data);
    }

    public function test_compare_at_price_is_regular_price_when_on_sale(): void
    {
        $product = $this->makeWcProduct([
            'is_on_sale' => true,
            'get_price' => '30.00',
            'get_regular_price' => '40.00',
        ]);
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertTrue($data['on_sale']);
        self::assertSame(30.0, $data['price']);
        self::assertSame(40.0, $data['compare_at_price']);
    }

    public function test_image_url_resolved_when_image_present(): void
    {
        $product = $this->makeWcProduct(['get_image_id' => 77]);
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('https://shop.test/image.jpg', $data['image_url']);
    }

    public function test_tags_mapped_from_product_tag_terms(): void
    {
        $product = $this->makeWcProduct();

        $summer = Mockery::mock('WP_Term');
        $summer->name = 'Summer';
        $sale = Mockery::mock('WP_Term');
        $sale->name = 'Sale';

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_tag' => [$summer, $sale],
            default => false,
        });

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(['Summer', 'Sale'], $data['tags']);
    }

    public function test_custom_attributes_mapped_to_name_value_pairs(): void
    {
        $attribute = Mockery::mock('WC_Product_Attribute');
        $attribute->allows('get_name')->andReturn('color');
        $attribute->allows('is_taxonomy')->andReturn(false);
        $attribute->allows('get_options')->andReturn(['Red', 'Blue']);

        $product = $this->makeWcProduct(['get_attributes' => [$attribute]]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('wc_attribute_label')->justReturn('Color');

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame([
            ['name' => 'Color', 'value' => 'Red'],
            ['name' => 'Color', 'value' => 'Blue'],
        ], $data['attributes']);
    }

    public function test_taxonomy_attributes_use_product_terms(): void
    {
        $attribute = Mockery::mock('WC_Product_Attribute');
        $attribute->allows('get_name')->andReturn('pa_size');
        $attribute->allows('is_taxonomy')->andReturn(true);

        $product = $this->makeWcProduct(['get_attributes' => [$attribute]]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('wc_attribute_label')->justReturn('Size');
        Functions\when('wc_get_product_terms')->justReturn(['S', 'M']);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame([
            ['name' => 'Size', 'value' => 'S'],
            ['name' => 'Size', 'value' => 'M'],
        ], $data['attributes']);
    }

    public function test_variable_product_exposes_price_range(): void
    {
        // WC_Product_Variable extends WC_Product (see tests/bootstrap.php) → instanceof both.
        $product = Mockery::mock('WC_Product_Variable');
        $this->applyWcProductStubs($product, ['get_id' => 2, 'get_type' => 'variable']);
        $product->allows('get_variation_prices')->with(true)->andReturn([
            'price' => ['10' => 10.0, '11' => 25.0, '12' => 15.0],
        ]);

        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(10.0, $data['price_min']);
        self::assertSame(25.0, $data['price_max']);
    }

    public function test_grouped_product_includes_published_children(): void
    {
        $product = $this->makeWcProduct(['get_type' => 'grouped', 'get_children' => [101, 102]]);
        Functions\when('get_the_terms')->justReturn(false);

        $children = [101 => $this->mockChild(101, 'publish'), 102 => $this->mockChild(102, 'publish')];
        Functions\when('wc_get_product')->alias(fn ($id) => $children[$id] ?? false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertCount(2, $data['children']);
        self::assertSame('101', $data['children'][0]['id']);
        self::assertSame('Child 101', $data['children'][0]['title']);
    }

    public function test_grouped_product_skips_unpublished_children(): void
    {
        $product = $this->makeWcProduct(['get_type' => 'grouped', 'get_children' => [201, 202]]);
        Functions\when('get_the_terms')->justReturn(false);

        $children = [201 => $this->mockChild(201, 'publish'), 202 => $this->mockChild(202, 'draft')];
        Functions\when('wc_get_product')->alias(fn ($id) => $children[$id] ?? false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertCount(1, $data['children']);
        self::assertSame('201', $data['children'][0]['id']);
    }

    public function test_bundle_priced_by_its_items_exposes_min_and_max_price(): void
    {
        // Base price 0: the bundle costs what its items cost (Product Bundles "priced individually").
        $product = $this->makeBundle(['get_price' => '0'], min: 30.0, max: 55.0);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(30.0, $data['price']);
        self::assertSame(30.0, $data['price_min']);
        self::assertSame(55.0, $data['price_max']);
    }

    public function test_bundle_with_unlimited_max_quantity_has_no_max_price(): void
    {
        // Product Bundles returns '' for the max price when an item has no max quantity.
        $product = $this->makeBundle(min: 30.0, max: '');

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(30.0, $data['price']);
        self::assertSame(30.0, $data['price_min']);
        self::assertArrayNotHasKey('price_max', $data);
    }

    public function test_bundle_without_a_bundle_price_falls_back_to_its_own_price(): void
    {
        $product = $this->makeBundle(['get_price' => '49.00'], min: '', max: '');

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(49.0, $data['price']);
        self::assertArrayNotHasKey('price_min', $data);
        self::assertArrayNotHasKey('price_max', $data);
    }

    public function test_bundle_on_sale_compares_with_its_regular_min_price(): void
    {
        $product = $this->makeBundle(['is_on_sale' => true, 'get_regular_price' => '0'], min: 30.0, max: 55.0, regularMin: 40.0);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(40.0, $data['compare_at_price']);
    }

    public function test_bundle_lists_its_visible_published_items_as_children(): void
    {
        $product = $this->makeBundle(bundledItems: [
            $this->mockBundledItem($this->mockChild(401, 'publish')),
            $this->mockBundledItem($this->mockChild(402, 'publish'), visible: false),
            $this->mockBundledItem($this->mockChild(403, 'draft')),
            $this->mockBundledItem($this->mockChild(404, 'publish')),
        ]);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(['401', '404'], array_column($data['children'], 'id'));
        self::assertSame('Child 401', $data['children'][0]['title']);
        self::assertSame(9.99, $data['children'][0]['price']);
        self::assertStringEndsWith("\n\nBundle contents: Child 401, Child 404", $data['content']);
    }

    public function test_bundle_lists_a_product_bundled_twice_once(): void
    {
        $socks = $this->mockChild(501, 'publish');
        $product = $this->makeBundle(bundledItems: [
            $this->mockBundledItem($socks),
            $this->mockBundledItem($this->mockChild(502, 'publish')),
            $this->mockBundledItem($socks),
        ]);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(['501', '502'], array_column($data['children'], 'id'));
        self::assertStringEndsWith('Bundle contents: Child 501, Child 502', $data['content']);
    }

    public function test_bundle_without_items_has_no_children_and_plain_content(): void
    {
        $product = $this->makeBundle();

        $data = (new ProductMapper)->toApiData($product);

        self::assertArrayNotHasKey('children', $data);
        self::assertSame("Short desc\n\nFull desc", $data['content']);
    }

    public function test_brand_from_taxonomy_takes_priority(): void
    {
        $product = $this->makeWcProduct();

        $brand = Mockery::mock('WP_Term');
        $brand->name = 'Adidas';

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_brand' => [$brand],
            default => false,
        });

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Adidas', $data['brand']);
    }

    public function test_brand_falls_back_to_attribute(): void
    {
        $product = $this->makeWcProduct(['__brand' => 'Nike']);
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Nike', $data['brand']);
    }

    public function test_lang_from_resolver_is_included(): void
    {
        $product = $this->makeWcProduct();
        Functions\when('get_the_terms')->justReturn(false);

        $mapper = new ProductMapper(new class extends LanguageResolver
        {
            public function postLanguage(int $postId): ?string
            {
                return 'fr';
            }
        });

        $data = $mapper->toApiData($product);

        self::assertSame('fr', $data['lang']);
    }

    public function test_lang_absent_on_single_language_store(): void
    {
        $product = $this->makeWcProduct();
        Functions\when('get_the_terms')->justReturn(false);

        // Default resolver, no multilingual plugin → postLanguage() returns null → key dropped.
        $data = (new ProductMapper)->toApiData($product);

        self::assertArrayNotHasKey('lang', $data);
    }

    public function test_site_locale_is_not_sent_as_product_lang(): void
    {
        $product = $this->makeWcProduct();
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('get_locale')->justReturn('nl_BE');

        // The site language travels once as the X-Site-Language header, never per product.
        $data = (new ProductMapper)->toApiData($product);

        self::assertArrayNotHasKey('lang', $data);
    }

    public function test_category_html_entities_are_decoded(): void
    {
        $product = $this->makeWcProduct();

        $term = Mockery::mock('WP_Term');
        $term->name = 'Drinkware &amp; Bottles';
        $term->term_id = 7;
        $term->parent = 0;

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_cat' => [$term],
            default => false,
        });

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Drinkware & Bottles', $data['category']);
    }

    public function test_title_and_content_fallback_decode_html_entities(): void
    {
        $product = $this->makeWcProduct([
            'get_name' => 'Salt &amp; Pepper Kit',
            'get_short_description' => '',
            'get_description' => '',
        ]);
        Functions\when('get_the_terms')->justReturn(false);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Salt & Pepper Kit', $data['title']);
        self::assertSame('Salt & Pepper Kit', $data['content']);
    }

    public function test_tag_and_brand_html_entities_are_decoded(): void
    {
        $product = $this->makeWcProduct();

        $tag = Mockery::mock('WP_Term');
        $tag->name = 'Salt &amp; Pepper';

        $brand = Mockery::mock('WP_Term');
        $brand->name = 'Ben &amp; Jerry';

        Functions\when('get_the_terms')->alias(fn ($id, $taxonomy) => match ($taxonomy) {
            'product_tag' => [$tag],
            'product_brand' => [$brand],
            default => false,
        });

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame(['Salt & Pepper'], $data['tags']);
        self::assertSame('Ben & Jerry', $data['brand']);
    }

    public function test_attribute_value_html_entities_are_decoded(): void
    {
        $attribute = Mockery::mock('WC_Product_Attribute');
        $attribute->allows('get_name')->andReturn('finish');
        $attribute->allows('is_taxonomy')->andReturn(false);
        $attribute->allows('get_options')->andReturn(['Baker&#039;s Choice']);

        $product = $this->makeWcProduct(['get_attributes' => [$attribute]]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('wc_attribute_label')->justReturn('Finish');

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame([
            ['name' => 'Finish', 'value' => "Baker's Choice"],
        ], $data['attributes']);
    }

    public function test_encoded_markup_in_description_is_stripped_not_leaked(): void
    {
        $product = $this->makeWcProduct([
            'get_short_description' => 'Fits &lt;div&gt;spec&lt;/div&gt; here',
            'get_description' => '',
        ]);
        Functions\when('get_the_terms')->justReturn(false);
        // Realistic strip so decoded entities that turn into real markup get removed.
        Functions\when('wp_strip_all_tags')->alias(fn ($s) => strip_tags((string) $s));

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Fits spec here', $data['content']);
    }

    public function test_encoded_comparison_operators_in_description_survive_stripping(): void
    {
        $product = $this->makeWcProduct([
            'get_short_description' => 'Rated to &lt; -5°C, packs to &lt; 1L',
            'get_description' => '',
        ]);
        Functions\when('get_the_terms')->justReturn(false);
        // Realistic strip so the strip-before-decode ordering is exercised as in production.
        Functions\when('wp_strip_all_tags')->alias(fn ($s) => strip_tags((string) $s));

        $data = (new ProductMapper)->toApiData($product);

        // A bare "<" followed by a space/digit is real text, not markup — nothing eaten.
        self::assertSame('Rated to < -5°C, packs to < 1L', $data['content']);
    }

    public function test_encoded_less_than_before_letter_is_not_eaten(): void
    {
        // "under M" written as an encoded comparison operator. Decode-before-strip turns it into
        // a bare "<M …" that strip_tags treats as an unclosed tag and eats to end of string.
        $product = $this->makeWcProduct([
            'get_short_description' => 'Ideal for sizes &lt;M and above',
            'get_description' => '',
        ]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('wp_strip_all_tags')->alias(fn ($s) => strip_tags((string) $s));

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Ideal for sizes <M and above', $data['content']);
    }

    public function test_real_markup_in_description_is_stripped_and_entities_decoded(): void
    {
        $product = $this->makeWcProduct([
            'get_short_description' => '<p>Warm &amp; light</p>',
            'get_description' => '',
        ]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('wp_strip_all_tags')->alias(fn ($s) => strip_tags((string) $s));

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('Warm & light', $data['content']);
    }

    /**
     * A Product Bundles product. `min` / `max` / `regularMin` are what get_bundle_price() /
     * get_bundle_regular_price() return: a float, or '' when Product Bundles has no value.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<object>  $bundledItems
     */
    private function makeBundle(
        array $overrides = [],
        float|string $min = 30.0,
        float|string $max = 55.0,
        float|string $regularMin = 30.0,
        array $bundledItems = [],
    ): \WC_Product {
        $product = Mockery::mock('WC_Product_Bundle');
        $this->applyWcProductStubs($product, ['get_id' => 3, 'get_type' => 'bundle', ...$overrides]);
        $product->allows('get_bundle_price')->with('min')->andReturn($min);
        $product->allows('get_bundle_price')->with('max')->andReturn($max);
        $product->allows('get_bundle_regular_price')->with('min')->andReturn($regularMin);
        $product->allows('get_bundled_items')->andReturn($bundledItems);

        Functions\when('get_the_terms')->justReturn(false);

        return $product;
    }

    /** A Product Bundles bundled item; `visible` is its visibility on the bundle's product page. */
    private function mockBundledItem(\WC_Product $child, bool $visible = true): object
    {
        $item = Mockery::mock('WC_Bundled_Item');
        $item->allows('is_visible')->with('product')->andReturn($visible);
        $item->allows('get_product')->andReturn($child);

        return $item;
    }

    private function mockChild(int $id, string $status): \WC_Product
    {
        $child = Mockery::mock('WC_Product');
        $child->allows('get_status')->andReturn($status);
        $child->allows('get_id')->andReturn($id);
        $child->allows('get_name')->andReturn("Child $id");
        $child->allows('get_price')->andReturn('9.99');
        $child->allows('get_sku')->andReturn("C$id");
        $child->allows('get_image_id')->andReturn(0);
        $child->allows('is_in_stock')->andReturn(true);

        return $child;
    }

    /**
     * @param  array<int, array{sku?: string, gtin?: string, status?: string}>  $variations  By variation id.
     * @param  array<string, mixed>  $overrides
     */
    private function variableProduct(array $variations, array $overrides = []): \WC_Product
    {
        $product = Mockery::mock('WC_Product_Variable, WC_Product_With_Gtin');
        $this->applyWcProductStubs($product, [
            'get_global_unique_id' => '',
            'get_type' => 'variable',
            'get_variation_prices' => ['price' => []],
            'get_children' => array_keys($variations),
            ...$overrides,
        ]);

        Functions\when('get_post_status')->alias(fn (int $id) => $variations[$id]['status'] ?? 'publish');
        Functions\when('get_post_meta')->alias(fn (int $id, string $key): string => $variations[$id][
            ['_sku' => 'sku', '_global_unique_id' => 'gtin'][$key]
        ] ?? '');

        return $product;
    }

    public function test_sends_the_codes_of_the_variations_and_every_gtin(): void
    {
        Functions\when('get_the_terms')->justReturn(false);
        $product = $this->variableProduct([
            11 => ['sku' => 'JY577A', 'gtin' => '4006381333931'],
            12 => [], // no own codes
            13 => ['sku' => 'JY577C', 'gtin' => '4006381333931'],
            14 => ['sku' => 'JY577-OFF', 'status' => 'private'], // the owner disabled it
        ], ['get_sku' => 'JY577', 'get_global_unique_id' => '4006381333900']);

        $data = (new ProductMapper)->toApiData($product);

        self::assertSame('JY577', $data['sku']);
        self::assertSame(['4006381333900', 'JY577A', '4006381333931', 'JY577C'], $data['codes']);
    }

    public function test_a_product_without_more_codes_sends_no_list(): void
    {
        Functions\when('get_the_terms')->justReturn(false);
        // Also WooCommerce before 9.1: the product has no get_global_unique_id().
        self::assertArrayNotHasKey('codes', (new ProductMapper)->toApiData($this->makeWcProduct()));
    }

    public function test_sends_at_most_500_codes(): void
    {
        Functions\when('get_the_terms')->justReturn(false);
        $variations = [];
        foreach (range(1, 501) as $id) {
            $variations[$id] = ['sku' => "V-{$id}"];
        }

        $data = (new ProductMapper)->toApiData($this->variableProduct($variations));

        self::assertCount(500, $data['codes']);
    }
}
