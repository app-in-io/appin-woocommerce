<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\AccountCache;
use Appinio\Edition\Edition;
use Appinio\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Billing hand-offs. The edition decides the upstream: Stripe for the wordpress.org build,
 * WooCommerce.com for the Woo Marketplace build. A successful hand-off answers a `url` on
 * the upstream's own host; the admin app sends the browser there.
 */
final class BillingController extends RestController
{
    public function __construct(
        private ?Edition $edition = null,
        private AccountCache $cache = new AccountCache,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/billing', 'GET', [$this, 'state']);
        $this->route('/billing/checkout', 'POST', [$this, 'checkout']);
        $this->route('/billing/portal', 'POST', [$this, 'portal']);
        $this->route('/billing/cancel', 'POST', [$this, 'cancel']);
    }

    public function state(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $billing = $this->edition()->billing();
        $state = $billing->state();

        if ($state !== null && ($state['ok'] ?? true) === false) {
            return self::error('billing_unavailable', __('Could not load your plan. Please try again in a moment.', 'appinio-search'), 502);
        }

        return self::ok(['upstream' => $billing->name(), 'state' => $state]);
    }

    public function checkout(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->respond($this->edition()->billing()->checkout(AccountCache::storeCountry()));
    }

    public function portal(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->respond($this->edition()->billing()->portal());
    }

    public function cancel(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->respond($this->edition()->billing()->cancel());
    }

    /**
     * @param  array{ok: bool, url?: string, code?: string, message?: string}  $handoff
     */
    private function respond(array $handoff): \WP_REST_Response|\WP_Error
    {
        // The plan may change on the other side: read it again next time.
        $this->cache->flush();

        if ($handoff['ok']) {
            return self::ok(isset($handoff['url']) ? ['url' => $handoff['url']] : ['done' => true]);
        }

        $code = $handoff['code'] ?? 'refused';
        $extra = isset($handoff['message']) ? ['detail' => $handoff['message']] : [];

        return match ($code) {
            'contract_live' => self::error($code, __('A Pro subscription is already active, or a purchase is in progress. Reload this page in a minute.', 'appinio-search'), 409, $extra),
            'own_billing_source' => self::error($code, __('Your Appinio account already pays through another billing method. Please contact Appinio support.', 'appinio-search'), 409, $extra),
            'invalid_return_url' => self::error($code, __('This store\'s address does not match your Appinio account. Please contact Appinio support.', 'appinio-search'), 409, $extra),
            'verify_email' => self::error($code, __('Confirm your account email first: open the link in the email from Appinio.', 'appinio-search'), 403, $extra),
            'unsupported' => self::error($code, __('This build manages payment on WooCommerce.com.', 'appinio-search'), 400, $extra),
            'unreachable' => self::error($code, __('Could not reach the payment page. Please try again in a few minutes.', 'appinio-search'), 502, $extra),
            default => self::error('refused', __('Payment is not available for this store right now. Please contact Appinio support.', 'appinio-search'), 409, $extra),
        };
    }

    private function edition(): Edition
    {
        return $this->edition ?? Plugin::instance()->edition();
    }
}
