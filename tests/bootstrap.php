<?php

declare(strict_types=1);

require_once \dirname(__DIR__) . '/vendor/autoload.php';

// Define WordPress constants used by the plugin
if (! defined('ABSPATH')) {
    \define('ABSPATH', '/tmp/wordpress/');
}

if (! defined('DAY_IN_SECONDS')) {
    \define('DAY_IN_SECONDS', 86400);
}

// Minimal WooCommerce type hierarchy so Mockery mocks satisfy the mapper's
// `WC_Product` type-hint and its `instanceof WC_Product_Variable` branch.
// Empty interfaces — Mockery still stubs any method dynamically.
if (! interface_exists('WC_Product')) {
    interface WC_Product {}
}

// WooCommerce 9.1+: the mapper asks method_exists(), which does not see a stubbed method.
if (! interface_exists('WC_Product_With_Gtin')) {
    interface WC_Product_With_Gtin extends WC_Product
    {
        public function get_global_unique_id(string $context = 'view'): string;
    }
}

if (! interface_exists('WC_Product_Variable')) {
    interface WC_Product_Variable extends WC_Product {}
}

// Product Bundles extension (WooCommerce.com) — the mapper's `instanceof WC_Product_Bundle` branch.
if (! interface_exists('WC_Product_Bundle')) {
    interface WC_Product_Bundle extends WC_Product {}
}

// Minimal WP_Query so Mockery mocks satisfy the SearchResults `\WP_Query` type-hint.
if (! class_exists('WP_Query')) {
    class WP_Query
    {
        /** @var list<int> */
        public array $posts = [];

        public int $found_posts = 0;

        /** @var array<string, mixed> The arguments of the last query made, for the tests. */
        public static array $lastArgs = [];

        /** @var int The found_posts the next query answers, for the tests. */
        public static int $nextFound = 0;

        /** @var Throwable|null What the next query throws, for the tests. */
        public static ?Throwable $nextError = null;

        /**
         * @param  array<string, mixed>  $args
         */
        public function __construct(array $args = [])
        {
            self::$lastArgs = $args;

            if (self::$nextError !== null) {
                $error = self::$nextError;
                self::$nextError = null;

                throw $error;
            }

            $this->found_posts = self::$nextFound;
        }

        public function get(string $key, mixed $default = ''): mixed
        {
            return $default;
        }

        public function set(string $key, mixed $value): void {}

        public function is_main_query(): bool
        {
            return false;
        }

        public function is_search(): bool
        {
            return false;
        }
    }
}

// Minimal REST classes for the controllers in src/Rest. Only what the controllers call.
if (! class_exists('WP_Error')) {
    class WP_Error
    {
        /**
         * @param  array<string, mixed>  $data
         */
        public function __construct(private string $code = '', private string $message = '', private mixed $data = []) {}

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): mixed
        {
            return $this->data;
        }
    }
}

if (! class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        /**
         * @param  array<string, mixed>  $params
         * @param  array<string, mixed>|null  $json
         */
        public function __construct(private array $params = [], private ?array $json = null) {}

        public function get_param(string $key): mixed
        {
            return $this->params[$key] ?? null;
        }

        /**
         * @return array<string, mixed>
         */
        public function get_params(): array
        {
            return [...$this->params, ...($this->json ?? [])];
        }
    }
}

if (! class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        public function __construct(private mixed $data = null, private int $status = 200) {}

        public function get_data(): mixed
        {
            return $this->data;
        }

        public function get_status(): int
        {
            return $this->status;
        }
    }
}
