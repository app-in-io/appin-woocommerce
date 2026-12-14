<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Frontend\SearchButton;
use Appinio\Rest\SettingsController;
use Appinio\Settings\WidgetSettings;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingsControllerTest extends TestCase
{
    use FakesWordPress;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        Functions\when('sanitize_hex_color')->alias(static fn ($color) => preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color) === 1 ? $color : null);
        Functions\when('absint')->alias(static fn ($value) => abs((int) $value));
        Functions\when('wp_attachment_is_image')->alias(static fn ($id) => $id === 42);
        Functions\when('wp_get_attachment_image_url')->alias(static fn ($id) => $id === 42 ? 'https://shop.test/icon.png' : false);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_an_existing_install_reads_its_saved_settings_unchanged(): void
    {
        $this->options = [
            'appinio_auto_sync' => '',
            'appinio_search_selector' => '#s',
            'appinio_widget_theme' => 'auto',
            'appinio_button_color' => '#112233',
            'appinio_button_icon' => '42',
        ];

        $data = (new SettingsController)->show(new \WP_REST_Request)->get_data();

        self::assertSame([
            'appinio_auto_sync' => false,
            'appinio_search_selector' => '#s',
            'appinio_results_page' => true,
            'appinio_field_opens' => true,
            'appinio_show_all' => 'ai',
            'appinio_theme_lists' => true,
            'appinio_widget_theme' => 'auto',
            'appinio_widget_accent_color' => '',
            'appinio_widget_background_color' => '',
            'appinio_widget_text_color' => '',
            'appinio_button_label' => '',
            'appinio_button_color' => '#112233',
            'appinio_button_text_color' => '',
            'appinio_button_icon' => 42,
            'icon_url' => 'https://shop.test/icon.png',
        ], $data);
    }

    public function test_turning_auto_sync_off_forgets_the_last_clean_sync(): void
    {
        $this->options['appinio_last_cleanup'] = '2026-12-09 10:00:00';

        (new SettingsController)->save(new \WP_REST_Request([], ['appinio_auto_sync' => true]));
        self::assertArrayHasKey('appinio_last_cleanup', $this->options);

        (new SettingsController)->save(new \WP_REST_Request([], ['appinio_auto_sync' => false]));
        self::assertArrayNotHasKey('appinio_last_cleanup', $this->options);
    }

    public function test_save_sanitizes_each_option_and_ignores_unknown_keys(): void
    {
        $response = (new SettingsController)->save(new \WP_REST_Request([], [
            'appinio_auto_sync' => false,
            'appinio_results_page' => 'false',
            'appinio_field_opens' => 'false',
            'appinio_show_all' => 'everything',
            'appinio_theme_lists' => 'false',
            'appinio_widget_theme' => 'neon',
            'appinio_search_selector' => '<b>.search</b>',
            'appinio_button_label' => ' Find ',
            'appinio_button_color' => 'red',
            'appinio_button_text_color' => '#fff',
            'appinio_button_icon' => 7,
            'appinio_widget_accent_color' => '#1a2b4c',
            'appinio_widget_background_color' => 'navy;}body{display:none',
            'appinio_widget_text_color' => '#FFF',
            'appinio_api_key' => 'sk_live_injected',
        ]));

        // '0', not false: update_option() writes nothing for false on a missing option.
        self::assertSame('0', $this->options['appinio_auto_sync']);
        self::assertSame('0', $this->options['appinio_results_page']);
        self::assertSame('0', $this->options['appinio_field_opens']);
        self::assertSame('ai', $this->options['appinio_show_all'], 'an unknown choice falls back to AI results');
        self::assertSame('0', $this->options['appinio_theme_lists']);
        self::assertSame('light', $this->options['appinio_widget_theme']);
        self::assertSame('.search', $this->options['appinio_search_selector']);
        self::assertSame('Find', $this->options['appinio_button_label']);
        self::assertSame('', $this->options['appinio_button_color']);
        self::assertSame('#fff', $this->options['appinio_button_text_color']);
        self::assertSame(0, $this->options['appinio_button_icon'], 'not an image');
        self::assertSame('#1a2b4c', $this->options['appinio_widget_accent_color']);
        self::assertSame('', $this->options['appinio_widget_background_color'], 'not a hex colour');
        self::assertSame('#FFF', $this->options['appinio_widget_text_color']);
        self::assertArrayNotHasKey('appinio_api_key', $this->options);
        self::assertSame('light', $response->get_data()['appinio_widget_theme']);
    }

    public function test_the_owner_can_keep_the_standard_search(): void
    {
        $data = (new SettingsController)->save(new \WP_REST_Request([], [
            'appinio_field_opens' => false,
            'appinio_results_page' => false,
            'appinio_show_all' => 'standard',
        ]))->get_data();

        self::assertFalse($data['appinio_field_opens']);
        self::assertFalse($data['appinio_results_page']);
        self::assertSame('standard', $data['appinio_show_all']);
    }

    public function test_save_keeps_options_that_are_not_sent(): void
    {
        $this->options['appinio_widget_theme'] = 'dark';

        (new SettingsController)->save(new \WP_REST_Request([], ['appinio_button_label' => 'Search']));

        self::assertSame('dark', $this->options['appinio_widget_theme']);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function themes(): array
    {
        return [
            'light' => ['light', 'light'],
            'dark' => ['dark', 'dark'],
            'auto' => ['auto', 'auto'],
            'unknown' => ['neon', 'light'],
            'array' => [['dark'], 'light'],
            'null' => [null, 'light'],
        ];
    }

    #[DataProvider('themes')]
    public function test_the_theme_is_one_the_widget_understands(mixed $input, string $expected): void
    {
        self::assertSame($expected, WidgetSettings::sanitizeTheme($input));
    }

    public function test_finish_closes_the_wizard(): void
    {
        $this->options['appinio_onboarding_pending'] = 1;

        (new SettingsController)->completeOnboarding(new \WP_REST_Request);

        self::assertArrayNotHasKey('appinio_onboarding_pending', $this->options);
    }

    public function test_uninstall_deletes_every_setting_and_the_new_state(): void
    {
        $uninstall = (string) file_get_contents(\dirname(__DIR__, 2) . '/uninstall.php');

        foreach ([...array_keys(WidgetSettings::DEFAULTS), ...SearchButton::OPTIONS, 'appinio_onboarding_pending'] as $option) {
            self::assertStringContainsString("'{$option}'", $uninstall, "uninstall.php must delete {$option}");
        }

        self::assertStringContainsString("'appinio_account'", $uninstall);
    }
}
