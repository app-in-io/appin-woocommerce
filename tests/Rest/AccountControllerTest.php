<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Account\AccountCache;
use Appinio\Rest\AccountController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AccountControllerTest extends TestCase
{
    use FakesWordPress;

    /** @var array<string, mixed> */
    private const ACCOUNT = [
        'keys' => ['public_key' => 'pk_live_x', 'secret_key_prefix' => 'sk_live_abcd'],
        'usage' => ['requests' => ['used' => 812, 'limit' => 1000]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        $this->options = ['appinio_api_key' => 'sk_live_x', 'woocommerce_default_country' => 'CH'];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_the_account_is_read_once_and_cached_for_an_hour(): void
    {
        $this->answer('/plugin/account', 200, self::ACCOUNT);

        $first = (new AccountController)->show(new \WP_REST_Request);
        $second = (new AccountController)->show(new \WP_REST_Request);

        self::assertSame(self::ACCOUNT, $first->get_data());
        self::assertSame(self::ACCOUNT, $second->get_data());
        self::assertCount(1, $this->calls);
        self::assertSame('https://api.app-in.io/v1/plugin/account?country=CH', $this->calls[0]['url']);
        self::assertSame(10, $this->calls[0]['timeout']);
        self::assertSame(self::ACCOUNT, $this->transients[AccountCache::TRANSIENT]);
    }

    public function test_refresh_reads_it_again(): void
    {
        $this->transients[AccountCache::TRANSIENT] = ['stale' => true];
        $this->answer('/plugin/account', 200, self::ACCOUNT);

        $response = (new AccountController)->show(new \WP_REST_Request(['refresh' => '1']));

        self::assertSame(self::ACCOUNT, $response->get_data());
        self::assertCount(1, $this->calls);
    }

    public function test_a_failure_is_not_cached(): void
    {
        $this->answer('/plugin/account', 503);

        $error = (new AccountController)->show(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_unreachable', $error->get_error_code());
        self::assertArrayNotHasKey(AccountCache::TRANSIENT, $this->transients);
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function countries(): array
    {
        return [
            'country with a state' => ['DE:BE', 'DE'],
            'lower case' => ['us', 'US'],
            'empty' => ['', null],
            'garbage' => ['1', null],
        ];
    }

    #[DataProvider('countries')]
    public function test_the_store_country_is_the_woocommerce_base_country(string $option, ?string $expected): void
    {
        $this->options['woocommerce_default_country'] = $option;

        self::assertSame($expected, AccountCache::storeCountry());
    }
}
