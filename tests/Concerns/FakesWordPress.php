<?php

declare(strict_types=1);

namespace Appinio\Tests\Concerns;

use Brain\Monkey\Functions;

/**
 * In-memory options and transients, and an Appinio API stub that records every call.
 * Call fakeWordPress() in setUp() after Monkey\setUp().
 */
trait FakesWordPress
{
    /** @var array<string, mixed> */
    protected array $options = [];

    /** @var array<string, mixed> */
    protected array $transients = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: mixed, timeout: int}> */
    protected array $calls = [];

    /**
     * Answers by path (the URL after `/v1`), first match wins; anything else is a 404.
     *
     * @var array<string, array{0: int, 1: array<string, mixed>}>
     */
    protected array $answers = [];

    protected function fakeWordPress(): void
    {
        Functions\when('get_option')->alias(fn (string $key, mixed $default = false) => \array_key_exists($key, $this->options) ? $this->options[$key] : $default);
        Functions\when('update_option')->alias(function (string $key, mixed $value): bool {
            $this->options[$key] = $value;

            return true;
        });
        Functions\when('delete_option')->alias(function (string $key): bool {
            unset($this->options[$key]);

            return true;
        });
        Functions\when('get_transient')->alias(fn (string $key) => $this->transients[$key] ?? false);
        Functions\when('set_transient')->alias(function (string $key, mixed $value): bool {
            $this->transients[$key] = $value;

            return true;
        });
        Functions\when('delete_transient')->alias(function (string $key): bool {
            unset($this->transients[$key]);

            return true;
        });

        Functions\when('__')->returnArg();
        Functions\when('sanitize_text_field')->alias(static fn ($value) => trim(strip_tags((string) $value)));
        Functions\when('sanitize_key')->alias(static fn ($key) => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)));
        Functions\when('rest_sanitize_boolean')->alias(static fn ($value) => \is_string($value) ? ! \in_array(strtolower($value), ['false', '0', ''], true) : (bool) $value);
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('home_url')->justReturn('https://shop.test');
        Functions\when('admin_url')->alias(static fn (string $path = '') => 'https://shop.test/wp-admin/' . $path);
        Functions\when('wp_parse_url')->alias(static fn (string $url, int $component = -1) => parse_url($url, $component));

        // The real Client: only the HTTP layer is stubbed.
        Functions\when('get_locale')->justReturn('en_US');
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('wp_json_encode')->alias(static fn ($data, int $flags = 0) => json_encode($data, $flags));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_request')->alias(function (string $url, array $args): array {
            $this->calls[] = [
                'method' => $args['method'],
                'url' => $url,
                'headers' => $args['headers'],
                'body' => isset($args['body']) ? json_decode($args['body'], true) : null,
                'timeout' => $args['timeout'],
            ];
            $path = substr($url, \strlen('https://api.app-in.io/v1'));

            foreach ($this->answers as $prefix => $answer) {
                if (str_starts_with($path, $prefix)) {
                    return ['status' => $answer[0], 'body' => (string) json_encode($answer[1])];
                }
            }

            return ['status' => 404, 'body' => '{}'];
        });
        Functions\when('wp_remote_retrieve_response_code')->alias(static fn (array $response) => $response['status']);
        Functions\when('wp_remote_retrieve_body')->alias(static fn (array $response) => $response['body']);
        Functions\when('wp_remote_retrieve_header')->justReturn('');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function answer(string $path, int $status, array $body = []): void
    {
        $this->answers[$path] = [$status, $body];
    }
}
