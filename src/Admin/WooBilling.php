<?php

declare(strict_types=1);

namespace Appinio\Admin;

use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The billing panel of the WooCommerce Marketplace build: the plan, the WooCommerce.com
 * subscription, and the buttons to buy or cancel Pro.
 *
 * A purchase starts on the Appinio API (it holds the WooCommerce.com API secret), which
 * answers with a woocommerce.com page where the merchant confirms and pays. WooCommerce.com
 * then sends the merchant back to this settings page. The plan changes only once the API
 * reads the paid contract, so the panel says "payment pending" until then.
 * State between the requests (the open checkout, a one-time notice) lives in per-user
 * transients, never in the URL: a URL arg would survive reloads and settings saves.
 *
 * This file ships only in the Woo build (`.distignore` keeps it out of the wordpress.org
 * build).
 */
class WooBilling
{
    private const CAPABILITY = 'manage_woocommerce';

    /** A purchase may redirect only to this host or one of its subdomains. */
    private const CHECKOUT_HOST = 'woocommerce.com';

    /**
     * Set when the merchant leaves for the WooCommerce.com payment page. While it is set,
     * the panel re-reads the contract from WooCommerce.com, says "Payment pending" and hides
     * the Upgrade button. Per user, so two admins never see each other's checkout.
     */
    private const CHECKOUT_TRANSIENT = 'appinio_woo_checkout';

    /** 15 minutes: an abandoned checkout must not hide the Upgrade button for long. */
    private const CHECKOUT_TTL = 900;

    /** The result of the last Upgrade or Cancel, shown once on the next page load. */
    private const NOTICE_TRANSIENT = 'appinio_woo_notice';

    private const NOTICE_TTL = 300;

    public function __construct(private ?Client $client = null) {}

    public function register(): void
    {
        add_action('admin_post_appinio_woo_subscribe', [$this, 'handleSubscribe']);
        add_action('admin_post_appinio_woo_cancel', [$this, 'handleCancel']);
    }

    public function handleSubscribe(): void
    {
        $this->authorize('appinio_woo_subscribe');

        $result = $this->client()->wooSubscribe($this->returnUrl());
        $url = $result['body']['confirmation_url'] ?? null;

        if ($result['ok'] && \is_string($url) && self::isCheckoutUrl($url)) {
            // Only for this request and only for the checked host: wp_safe_redirect() refuses
            // any host that is not allowed, and no other redirect on the site may use this one.
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            add_filter('allowed_redirect_hosts', static fn (array $hosts): array => [...$hosts, $host]);

            set_transient($this->checkoutKey(), 1, self::CHECKOUT_TTL);
            $this->redirectTo($url);

            return;
        }

        $this->flashNotice(self::failureNotice($result));
        $this->redirectBack();
    }

    public function handleCancel(): void
    {
        $this->authorize('appinio_woo_cancel');

        $result = $this->client()->wooCancel();

        $this->flashNotice($result['ok'] ? 'canceled' : self::failureNotice($result));
        $this->redirectBack();
    }

    public function render(): void
    {
        $checkingOut = (bool) get_transient($this->checkoutKey());
        $result = $this->client()->wooBilling($checkingOut);

        echo '<div class="card appinio-billing"><h2>' . esc_html__('Your plan', 'appinio-search') . '</h2>';

        $this->renderNotice();

        if (! $result['ok']) {
            echo '<p>' . esc_html__('Could not load your plan. Please reload the page in a moment.', 'appinio-search') . '</p></div>';

            return;
        }

        $state = $result['body'];
        $plan = (string) ($state['plan'] ?? 'free');
        $contract = \is_array($state['contract'] ?? null) ? $state['contract'] : null;
        $status = \is_array($contract) ? (string) ($contract['status'] ?? '') : '';

        $paymentPending = $checkingOut && $plan !== 'pro' && $status === 'pending';

        if ($paymentPending) {
            echo '<div class="notice notice-info inline"><p>'
                . esc_html__('Payment pending: WooCommerce.com is confirming your purchase. Reload this page in a minute.', 'appinio-search')
                . '</p></div>';
        } elseif ($checkingOut) {
            // The checkout has an outcome: stop re-reading WooCommerce.com on every page load.
            delete_transient($this->checkoutKey());
        }

        printf('<p><strong>%s</strong></p>', esc_html(self::planLabel($plan)));

        $this->renderTrial($state['trial_ends_at'] ?? null);
        $this->renderContract($contract);

        // Not while the payment is pending: a second purchase makes the API cancel the
        // pending one, which the merchant may have just confirmed on WooCommerce.com.
        if (! $paymentPending && ! empty($state['can_subscribe'])) {
            $this->renderSubscribeButton($state);
        }

        if (\in_array($status, ['active', 'paused'], true)) {
            $this->renderCancelButton();
        }

        echo '</div>';
    }

    /** The end of a trial that is still running. */
    private function renderTrial(mixed $trialEndsAt): void
    {
        $timestamp = self::timestamp($trialEndsAt);

        if ($timestamp === null || $timestamp <= time()) {
            return;
        }

        echo '<p>' . esc_html(\sprintf(
            /* translators: %s: date */
            __('Trial ends %s.', 'appinio-search'),
            self::formatDate($timestamp)
        )) . '</p>';
    }

    /**
     * @param  array<string, mixed>|null  $contract
     */
    private function renderContract(?array $contract): void
    {
        if ($contract === null) {
            return;
        }

        $status = (string) ($contract['status'] ?? '');
        $next = self::date($contract['next_payment_date'] ?? null);
        $end = self::date($contract['end_date'] ?? null);

        $line = match (true) {
            $status === 'active' && $next !== null => \sprintf(
                /* translators: %s: date */
                __('Billed by WooCommerce.com. Next payment: %s.', 'appinio-search'),
                $next
            ),
            $status === 'paused' => __('WooCommerce.com could not take the last payment and will try again. Check your payment method on WooCommerce.com.', 'appinio-search'),
            $status === 'canceled' && $end !== null => \sprintf(
                /* translators: %s: date */
                __('Canceled. Pro stays active until %s.', 'appinio-search'),
                $end
            ),
            default => '',
        };

        if ($line !== '') {
            echo '<p>' . esc_html($line) . '</p>';
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function renderSubscribeButton(array $state): void
    {
        $price = is_numeric($state['price'] ?? null) ? (float) $state['price'] : 0.0;

        // Disabled on submit: a double click would start two purchases.
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="this.querySelector(\'[type=submit]\').disabled = true;">';
        wp_nonce_field('appinio_woo_subscribe');
        echo '<input type="hidden" name="action" value="appinio_woo_subscribe" />';

        // No price from the API: say nothing rather than "$0 a month".
        if ($price > 0) {
            printf(
                '<p>%s</p>',
                esc_html(\sprintf(
                    /* translators: %s: monthly price in US dollars */
                    __('Pro: more searches and up to 3 stores, %s a month, billed by WooCommerce.com.', 'appinio-search'),
                    '$' . number_format_i18n($price, floor($price) === $price ? 0 : 2)
                ))
            );
        }
        submit_button(__('Upgrade to Pro', 'appinio-search'), 'primary', 'submit', false);
        echo '</form>';
    }

    private function renderCancelButton(): void
    {
        $confirm = __('Cancel your Pro subscription? Pro stays active until the end of the paid month.', 'appinio-search');

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js($confirm) . '\');">';
        wp_nonce_field('appinio_woo_cancel');
        echo '<input type="hidden" name="action" value="appinio_woo_cancel" />';
        submit_button(__('Cancel subscription', 'appinio-search'), 'secondary', 'submit', false);
        echo '</form>';
    }

    private function renderNotice(): void
    {
        $notice = get_transient($this->noticeKey());

        if (! \is_string($notice) || $notice === '') {
            return;
        }

        delete_transient($this->noticeKey());

        $message = match ($notice) {
            'canceled' => [__('Your subscription is canceled. Pro stays active until the end of the paid month.', 'appinio-search'), 'success'],
            // The API also sends it while another purchase for this account is in progress.
            'contract_live' => [__('A Pro subscription is already active, or a purchase is in progress. Reload this page in a minute.', 'appinio-search'), 'warning'],
            'own_billing_source' => [__('Your Appinio account already pays through another billing method. Please contact Appinio support to move it to WooCommerce.com.', 'appinio-search'), 'warning'],
            'invalid_return_url' => [__('This store\'s address does not match your Appinio account. Please contact Appinio support.', 'appinio-search'), 'error'],
            'unreachable' => [__('Could not reach WooCommerce.com. Please try again in a few minutes.', 'appinio-search'), 'error'],
            'refused' => [__('WooCommerce.com billing is not available for this store right now. Please contact Appinio support.', 'appinio-search'), 'error'],
            default => null,
        };

        if ($message !== null) {
            printf('<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr($message[1]), esc_html($message[0]));
        }
    }

    private function returnUrl(): string
    {
        return admin_url('admin.php?page=appinio-search');
    }

    /**
     * The notice for a failed Upgrade or Cancel. The API's own `code` when it sends one;
     * "unreachable" only when a retry can help (network error, 429, 5xx); "refused" for any
     * other refusal (a 4xx without a code), where a retry cannot help.
     *
     * @param  array{ok: bool, status: int, body: array<string, mixed>}  $result
     */
    private static function failureNotice(array $result): string
    {
        $code = $result['body']['code'] ?? null;

        if (\is_string($code) && $code !== '') {
            return sanitize_key($code);
        }

        return Client::isRetryable($result['status']) ? 'unreachable' : 'refused';
    }

    private function flashNotice(string $notice): void
    {
        set_transient($this->noticeKey(), $notice, self::NOTICE_TTL);
    }

    private function checkoutKey(): string
    {
        return self::CHECKOUT_TRANSIENT . '_' . get_current_user_id();
    }

    private function noticeKey(): string
    {
        return self::NOTICE_TRANSIENT . '_' . get_current_user_id();
    }

    private static function isCheckoutUrl(string $url): bool
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));

        return $scheme === 'https'
            && ($host === self::CHECKOUT_HOST || str_ends_with($host, '.' . self::CHECKOUT_HOST));
    }

    private static function planLabel(string $plan): string
    {
        return match ($plan) {
            'free' => __('Free plan', 'appinio-search'),
            'pro' => __('Pro plan', 'appinio-search'),
            'founding_woo' => __('Founding trial', 'appinio-search'),
            'enterprise' => __('Enterprise plan', 'appinio-search'),
            default => ucfirst($plan),
        };
    }

    private static function date(mixed $iso): ?string
    {
        $timestamp = self::timestamp($iso);

        return $timestamp === null ? null : self::formatDate($timestamp);
    }

    private static function timestamp(mixed $iso): ?int
    {
        if (! \is_string($iso) || $iso === '') {
            return null;
        }

        $timestamp = strtotime($iso);

        return $timestamp === false ? null : $timestamp;
    }

    private static function formatDate(int $timestamp): string
    {
        return (string) wp_date((string) get_option('date_format'), $timestamp);
    }

    private function client(): Client
    {
        return $this->client ??= new Client;
    }

    private function authorize(string $action): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to do this.', 'appinio-search'));
        }

        check_admin_referer($action);
    }

    /**
     * Protected so tests can capture the redirect instead of exiting the process.
     */
    protected function redirectTo(string $url): void
    {
        wp_safe_redirect($url);
        exit;
    }

    /**
     * Protected so tests can capture the redirect instead of exiting the process.
     */
    protected function redirectBack(): void
    {
        wp_safe_redirect(admin_url('admin.php?page=appinio-search'));
        exit;
    }
}
