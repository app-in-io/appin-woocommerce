<?php

declare(strict_types=1);

namespace Appinio\Tests\Frontend;

use Appinio\Frontend\SearchWidget;
use Appinio\I18n\LanguageResolver;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class SearchWidgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        // renderElement() wraps the element in wp_kses — pass the markup through.
        Functions\when('wp_kses')->returnArg();

        // show-all-url is built from get_search_link() (permalink-aware) + esc_url().
        // Stub the search URL so the {query} placeholder round-trips through str_replace.
        Functions\when('esc_url')->returnArg();
        Functions\when('get_search_link')->alias(static fn ($query) => 'https://store.test/?s=' . $query);
        Functions\when('add_query_arg')->alias(static fn ($key, $value, $url) => $url . (str_contains($url, '?') ? '&' : '?') . $key . '=' . $value);
        // WidgetSettings::sanitizeBool() reads the field-opens option.
        Functions\when('rest_sanitize_boolean')->alias(static fn ($value) => \is_string($value) ? ! \in_array(strtolower($value), ['false', '0', ''], true) : (bool) $value);

        // Auto theme prints an inline luminance script via wp_print_inline_script_tag.
        Functions\when('wp_print_inline_script_tag')->alias(static function ($javascript): void {
            echo $javascript;
        });

        // enqueueAssets() resolves the CDN URL through the `appinio_cdn_url` filter.
        // Default: pass the value through unchanged (no override registered).
        Functions\when('apply_filters')->returnArg(2);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_actions(): void
    {
        $widget = new SearchWidget;
        $widget->register();

        self::assertNotFalse(has_action('wp_enqueue_scripts', [$widget, 'enqueueAssets']));
        self::assertNotFalse(has_action('wp_enqueue_scripts', [$widget, 'enqueueStyle']));
        self::assertNotFalse(has_action('wp_footer', [$widget, 'renderElement']));
    }

    public function test_enqueue_assets_when_public_key_set(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_test123',
            default => $default,
        });

        Functions\expect('wp_enqueue_script')
            ->once()
            ->with(
                'appinio-search-widget',
                'https://cdn.app-in.io/v1/search.js',
                [],
                null,
                ['strategy' => 'defer', 'in_footer' => true]
            );

        $widget = new SearchWidget;
        $widget->enqueueAssets();

        // Brain Monkey expectations are verified on tearDown
        self::assertTrue(true);
    }

    public function test_enqueue_assets_skipped_when_no_public_key(): void
    {
        Functions\when('get_option')->justReturn('');

        Functions\expect('wp_enqueue_script')->never();

        $widget = new SearchWidget;
        $widget->enqueueAssets();

        self::assertTrue(true);
    }

    public function test_render_element_with_public_key(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringContainsString('<semantic-search', $output);
        self::assertStringContainsString('api-key="pk_live_abc123"', $output);
        self::assertStringContainsString('platform="woocommerce"', $output);
        self::assertStringNotContainsString('category-id', $output);
        self::assertStringNotContainsString('input-selector', $output);
    }

    public function test_render_element_includes_lang_on_multilingual_store(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget(new class extends LanguageResolver
        {
            public function currentLanguage(): ?string
            {
                return 'de';
            }
        });

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringContainsString('lang="de"', $output);
    }

    public function test_render_element_omits_lang_on_single_language_store(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringNotContainsString('lang=', $output);
    }

    public function test_render_element_skipped_when_no_key(): void
    {
        Functions\when('get_option')->justReturn('');

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertEmpty($output);
    }

    public function test_render_element_with_category_page(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(true);
        Functions\when('get_queried_object_id')->justReturn(42);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringContainsString('category-id="42"', $output);
    }

    public function test_render_element_with_custom_selector(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '.my-search-input',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringContainsString('input-selector=".my-search-input"', $output);
    }

    public function test_render_element_passes_canonical_show_all_url(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        // Permalink-aware URL from get_search_link(), with the widget's {query} placeholder
        // preserved (esc_url must not have encoded the braces), the product search, so
        // WooCommerce renders its product results page, and the flag that tells the results
        // page the visitor came from the AI search window.
        self::assertStringContainsString('show-all-url="https://store.test/?s={query}&post_type=product&appinio_all=1"', $output);
    }

    public function test_render_element_show_all_url_keeps_pretty_search_permalinks(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);
        Functions\when('get_search_link')->alias(static fn ($query) => 'https://store.test/search/' . $query . '/');

        ob_start();
        (new SearchWidget)->renderElement();
        $output = (string) ob_get_clean();

        self::assertStringContainsString('show-all-url="https://store.test/search/{query}/?post_type=product&appinio_all=1"', $output);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function renderWithOptions(array $options, ?string $lang = 'de'): string
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => $options[$key] ?? match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });
        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $resolver = new class($lang) extends LanguageResolver
        {
            public function __construct(private ?string $language) {}

            public function currentLanguage(): ?string
            {
                return $this->language;
            }
        };

        ob_start();
        (new SearchWidget($resolver))->renderElement();

        return (string) ob_get_clean();
    }

    public function test_render_element_hides_the_count_without_a_known_language(): void
    {
        // A single-language store: the window filters by <html lang>, the results page by
        // no language, so the two can find different products.
        self::assertStringNotContainsString('show-all-count', $this->renderWithOptions([], null));
    }

    public function test_render_element_allows_show_all_count_through_wp_kses(): void
    {
        $allowed = null;
        Functions\when('wp_kses')->alias(function (string $html, array $allowedHtml) use (&$allowed): string {
            $allowed = $allowedHtml;

            return $html;
        });

        $this->renderWithOptions([]);

        self::assertTrue($allowed['semantic-search']['show-all-count'] ?? false);
    }

    public function test_render_element_lets_the_widget_count_when_the_link_opens_ai_results(): void
    {
        self::assertStringContainsString('show-all-count=""', $this->renderWithOptions([]));
    }

    public function test_render_element_hides_the_count_when_the_link_opens_standard_results(): void
    {
        // The standard WooCommerce search can find a different number of products.
        $output = $this->renderWithOptions(['appinio_show_all' => 'standard']);

        self::assertStringNotContainsString('show-all-count', $output);
    }

    public function test_render_element_hides_the_count_when_out_of_stock_products_are_hidden(): void
    {
        // The index counts out-of-stock products; the product results page would not list them.
        $output = $this->renderWithOptions(['woocommerce_hide_out_of_stock_items' => 'yes']);

        self::assertStringNotContainsString('show-all-count', $output);
    }

    public function test_render_element_show_all_url_falls_back_when_token_mangled(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);
        // A filter slug-sanitized the token out of the URL — it can no longer be replaced.
        Functions\when('get_search_link')->justReturn('https://store.test/search/appinio-q/');
        Functions\when('home_url')->alias(static fn ($path = '') => 'https://store.test/' . ltrim((string) $path, '/'));

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        // Falls back to the always-valid plain ?s= form so {query} is never lost.
        self::assertStringContainsString('show-all-url="https://store.test/?s={query}&post_type=product&appinio_all=1"', $output);
    }

    public function test_render_element_binds_no_search_field_when_the_owner_keeps_the_standard_search(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_field_opens' => '0',
            default => $default,
        });
        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        ob_start();
        (new SearchWidget)->renderElement();
        $output = (string) ob_get_clean();

        self::assertStringContainsString(' input-binding="off"', $output);
    }

    public function test_render_element_binds_the_search_field_by_default(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            default => $default,
        });
        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        ob_start();
        (new SearchWidget)->renderElement();
        $output = (string) ob_get_clean();

        self::assertStringNotContainsString('input-binding', $output);
    }

    public function test_render_element_dark_theme_sets_attribute(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            'appinio_widget_theme' => 'dark',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringContainsString('theme="dark"', $output);
        self::assertStringNotContainsString("setAttribute('theme'", $output);
    }

    public function test_render_element_light_theme_omits_attribute_and_script(): void
    {
        // No stored theme → defaults to light → no theme attribute, no inline script.
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        self::assertStringNotContainsString('theme=', $output);
        self::assertStringNotContainsString("setAttribute('theme'", $output);
    }

    public function test_render_element_auto_theme_prints_luminance_script(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = '') => match ($key) {
            'appinio_public_key' => 'pk_live_abc123',
            'appinio_search_selector' => '',
            'appinio_widget_theme' => 'auto',
            default => $default,
        });

        Functions\when('esc_attr')->returnArg();
        Functions\when('is_product_category')->justReturn(false);

        $widget = new SearchWidget;

        ob_start();
        $widget->renderElement();
        $output = ob_get_clean();

        // Auto resolves client-side: no server-rendered theme attribute, but the
        // luminance script that flips the element to dark is emitted.
        self::assertStringNotContainsString('theme="dark"', $output);
        self::assertStringContainsString("setAttribute('theme', 'dark')", $output);
    }

    public function test_cdn_url_returns_hardcoded_default_with_filter_passthrough(): void
    {
        // The production default is baked into SearchWidget::DEFAULT_CDN_URL; the filter
        // passes it through unchanged → the canonical prod script URL.
        self::assertSame('https://cdn.app-in.io/v1/search.js', SearchWidget::cdnUrl());
    }

    public function test_cdn_url_filter_override_wins_over_default(): void
    {
        // The dev harness registers `appinio_cdn_url` to target the local Vite dev server.
        // The filter receives the hardcoded default and its return value takes precedence.
        Functions\when('apply_filters')->alias(function (string $hook, string $value): string {
            self::assertSame('appinio_cdn_url', $hook);
            self::assertSame('https://cdn.app-in.io/v1/search.js', $value);

            return 'http://localhost:5174/src/search/loader.ts';
        });

        self::assertSame('http://localhost:5174/src/search/loader.ts', SearchWidget::cdnUrl());
    }

    /**
     * @param  array<string, string>  $options
     */
    private function withWindowColours(string $key, array $options = []): void
    {
        Functions\when('get_option')->alias(static fn ($option, $default = '') => match (true) {
            $option === 'appinio_public_key' => $key,
            \array_key_exists($option, $options) => $options[$option],
            default => $default,
        });
        Functions\when('sanitize_hex_color')->alias(static fn ($color) => preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color) === 1 ? $color : null);
        Functions\when('wp_register_style')->justReturn(true);
        Functions\when('wp_enqueue_style')->justReturn(null);
    }

    public function test_accent_colour_sets_the_accent_and_its_tints(): void
    {
        $this->withWindowColours('pk_live_abc123', ['appinio_widget_accent_color' => '#1a2b4c']);

        Functions\expect('wp_add_inline_style')
            ->once()
            ->with(
                'appinio-search-window',
                'semantic-search{--appin-primary:#1a2b4c'
                . ';--appin-accent-soft:color-mix(in srgb,var(--appin-primary) 10%,var(--appin-surface))'
                . ';--appin-skeleton-accent:color-mix(in srgb,var(--appin-primary) 14%,var(--appin-surface))'
                . ';--appin-accent-border:color-mix(in srgb,var(--appin-primary) 35%,transparent)}'
            );

        (new SearchWidget)->enqueueStyle();

        self::assertTrue(true);
    }

    public function test_background_colour_sets_the_surface_and_the_neutral_tokens(): void
    {
        $this->withWindowColours('pk_live_abc123', ['appinio_widget_background_color' => '#fdf6e3']);

        $css = '';
        Functions\when('wp_add_inline_style')->alias(static function ($handle, $data) use (&$css): void {
            $css = $data;
        });

        (new SearchWidget)->enqueueStyle();

        self::assertStringStartsWith('semantic-search{--appin-surface:#fdf6e3;', $css);
        self::assertStringContainsString('--appin-border:color-mix(in srgb,var(--appin-text) 14%,var(--appin-surface))', $css);
        self::assertStringContainsString('--appin-text-secondary:color-mix(in srgb,var(--appin-text) 70%,var(--appin-surface))', $css);
        self::assertStringNotContainsString('--appin-text:', $css, 'the theme keeps its text colour');
        self::assertStringNotContainsString('--appin-primary:', $css, 'the theme keeps its accent');
        self::assertStringContainsString(
            '--appin-accent-soft:color-mix(in srgb,var(--appin-primary) 10%,var(--appin-surface))',
            $css,
            'the card under the pointer is mixed into the own background, not the theme tint'
        );
        self::assertStringContainsString('--appin-error-bg:color-mix(in srgb,#ef4444 8%,var(--appin-surface))', $css);
    }

    public function test_text_colour_sets_the_text_and_the_neutral_tokens(): void
    {
        $this->withWindowColours('pk_live_abc123', ['appinio_widget_text_color' => '#222222']);

        $css = '';
        Functions\when('wp_add_inline_style')->alias(static function ($handle, $data) use (&$css): void {
            $css = $data;
        });

        (new SearchWidget)->enqueueStyle();

        self::assertStringStartsWith('semantic-search{--appin-text:#222222;', $css);
        self::assertStringContainsString('--appin-muted:', $css);
        self::assertStringContainsString('--appin-error-border:', $css, 'the error text stays readable');
        self::assertStringNotContainsString('--appin-surface:', $css);
        self::assertStringNotContainsString('--appin-accent-soft', $css, 'the theme tints still fit the theme surface');
    }

    public function test_invalid_stored_window_colour_prints_nothing(): void
    {
        $this->withWindowColours('pk_live_abc123', ['appinio_widget_accent_color' => 'red;}body{display:none']);

        Functions\expect('wp_add_inline_style')->never();

        (new SearchWidget)->enqueueStyle();

        self::assertTrue(true);
    }

    public function test_no_window_colours_print_no_style(): void
    {
        $this->withWindowColours('pk_live_abc123');

        Functions\expect('wp_register_style')->never();
        Functions\expect('wp_add_inline_style')->never();

        (new SearchWidget)->enqueueStyle();

        self::assertTrue(true);
    }

    public function test_no_public_key_prints_no_window_style(): void
    {
        $this->withWindowColours('', ['appinio_widget_accent_color' => '#1a2b4c']);

        Functions\expect('wp_add_inline_style')->never();

        (new SearchWidget)->enqueueStyle();

        self::assertTrue(true);
    }
}
