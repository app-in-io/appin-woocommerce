<?php

declare(strict_types=1);

namespace Appinio\Tests\Admin;

use Appinio\Account\AccountCache;
use Appinio\Admin\QuotaNotice;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuotaNoticeTest extends TestCase
{
    use FakesWordPress;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        Functions\when('esc_html')->returnArg();
        Functions\when('esc_html__')->returnArg();
        Functions\when('esc_attr')->returnArg();
        Functions\when('esc_url')->returnArg();
        Functions\when('get_current_screen')->justReturn((object) ['id' => 'edit-product']);
        Functions\when('wc_get_screen_ids')->justReturn(['edit-product', 'woocommerce_page_wc-settings']);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $usage
     */
    private function render(array $usage): string
    {
        $this->transients[AccountCache::TRANSIENT] = ['usage' => $usage];

        ob_start();
        (new QuotaNotice)->render();

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: float}>
     */
    public static function ratios(): array
    {
        return [
            'requests highest' => [['requests' => ['used' => 900, 'limit' => 1000], 'tokens' => ['used' => 1, 'limit' => 100]], 0.9],
            'tokens highest' => [['requests' => ['used' => 1, 'limit' => 1000], 'tokens' => ['used' => 100, 'limit' => 100]], 1.0],
            'unlimited tokens (own key)' => [['requests' => ['used' => 10, 'limit' => 100], 'tokens' => ['used' => 5000, 'limit' => null]], 0.1],
            'all unlimited' => [['requests' => ['used' => 10, 'limit' => null]], 0.0],
            'empty' => [[], 0.0],
        ];
    }

    /**
     * @param  array<string, mixed>  $usage
     */
    #[DataProvider('ratios')]
    public function test_the_highest_ratio_ignores_unlimited_meters(array $usage, float $expected): void
    {
        self::assertEqualsWithDelta($expected, QuotaNotice::highestRatio($usage), 0.0001);
    }

    public function test_no_notice_below_80_percent(): void
    {
        self::assertSame('', $this->render(['requests' => ['used' => 799, 'limit' => 1000]]));
    }

    public function test_a_warning_from_80_percent(): void
    {
        $html = $this->render(['requests' => ['used' => 800, 'limit' => 1000]]);

        self::assertStringContainsString('notice-warning', $html);
        self::assertStringContainsString('more than 80%', $html);
        self::assertStringContainsString('admin.php?page=appinio-search&tab=subscription', $html);
    }

    public function test_an_error_at_100_percent(): void
    {
        $html = $this->render(['tokens' => ['used' => 500, 'limit' => 500]]);

        self::assertStringContainsString('notice-error', $html);
        self::assertStringContainsString('whole monthly allowance', $html);
    }

    public function test_it_reads_only_the_cache_and_never_calls_the_api(): void
    {
        ob_start();
        (new QuotaNotice)->render();

        self::assertSame('', ob_get_clean());
        self::assertSame([], $this->calls);
    }

    public function test_no_notice_outside_woocommerce_screens(): void
    {
        Functions\when('get_current_screen')->justReturn((object) ['id' => 'dashboard']);

        self::assertSame('', $this->render(['requests' => ['used' => 1000, 'limit' => 1000]]));
    }

    public function test_the_appinio_page_shows_it(): void
    {
        Functions\when('get_current_screen')->justReturn((object) ['id' => 'woocommerce_page_appinio-search']);

        self::assertStringContainsString('notice-error', $this->render(['requests' => ['used' => 1000, 'limit' => 1000]]));
    }

    public function test_no_notice_for_a_user_without_the_capability(): void
    {
        Functions\when('current_user_can')->justReturn(false);

        self::assertSame('', $this->render(['requests' => ['used' => 1000, 'limit' => 1000]]));
    }
}
