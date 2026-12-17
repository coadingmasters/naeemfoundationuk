<?php

namespace App\Services;

use App\Models\PayPalPlan;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin wrapper over the PayPal Orders v2 REST API.
 *
 * Only the server ever sees the client secret. The browser gets the client ID
 * (public by design) so the JS SDK can render the buttons, but every amount is
 * calculated here from the live basket — a tampered client payload can never
 * change what is charged.
 */
class PayPal
{
    /** Config for the active mode (sandbox or live). */
    private array $cfg;

    public function __construct()
    {
        $mode = config('paypal.mode', 'sandbox');
        $this->cfg = config("paypal.{$mode}", []);
    }

    /** Are credentials present for the active mode? */
    public function isConfigured(): bool
    {
        return ! empty($this->cfg['client_id']) && ! empty($this->cfg['client_secret']);
    }

    /** Public client ID — safe to render into the page for the JS SDK. */
    public function clientId(): ?string
    {
        return $this->cfg['client_id'] ?? null;
    }

    public function mode(): string
    {
        return config('paypal.mode', 'sandbox');
    }

    /**
     * OAuth2 access token, cached until just before it expires.
     *
     * The cache key includes the client ID so switching sandbox/live keys can
     * never reuse a token minted for the other environment.
     */
    public function accessToken(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PayPal credentials are not configured.');
        }

        $key = 'paypal:token:'.md5($this->cfg['client_id']);

        return Cache::remember($key, now()->addMinutes(50), function () {
            $res = Http::asForm()
                ->withBasicAuth($this->cfg['client_id'], $this->cfg['client_secret'])
                ->timeout(20)
                ->post($this->cfg['base_url'].'/v1/oauth2/token', [
                    'grant_type' => 'client_credentials',
                ]);

            if (! $res->successful()) {
                $this->logFailure('oauth token', $res);
                throw new RuntimeException('Could not authenticate with PayPal.');
            }

            return (string) $res->json('access_token');
        });
    }

    /**
     * Create an order and return PayPal's order ID.
     *
     * @param  float  $amount  Charged total, already calculated server-side.
     * @param  string  $currency  ISO code — GBP / USD / CAD.
     * @param  string  $reference  Our own reference, echoed back on capture.
     */
    public function createOrder(float $amount, string $currency, string $reference, string $description = ''): string
    {
        $res = $this->request()->post($this->cfg['base_url'].'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                // custom_id (not invoice_id) so a retried payment is never
                // rejected by PayPal as a duplicate invoice.
                'custom_id' => $reference,
                'description' => mb_substr($description ?: config('app.name'), 0, 127),
                'amount' => [
                    'currency_code' => $currency,
                    'value' => number_format($amount, 2, '.', ''),
                ],
            ]],
            'application_context' => [
                'brand_name' => mb_substr((string) config('paypal.brand_name'), 0, 127),
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'PAY_NOW',
            ],
        ]);

        if (! $res->successful()) {
            $this->logFailure('create order', $res);
            throw new RuntimeException('Could not start the PayPal payment.');
        }

        return (string) $res->json('id');
    }

    /**
     * Capture an approved order — this is the step that actually moves money.
     *
     * @return array{status: string, capture_id: ?string, amount: ?string, currency: ?string, payer_email: ?string}
     */
    public function captureOrder(string $orderId): array
    {
        // No params to send, but PayPal rejects a truly empty body as
        // malformed JSON — Laravel's post() with no $data defaults to `[]`,
        // which json_encodes to `[]` (an array) rather than `{}` (an
        // object), and PayPal's schema requires the latter.
        $res = $this->request()->withBody('{}', 'application/json')
            ->post($this->cfg['base_url']."/v2/checkout/orders/{$orderId}/capture");

        if (! $res->successful()) {
            $this->logFailure('capture order', $res);
            throw new RuntimeException('PayPal could not complete the payment.');
        }

        $capture = $res->json('purchase_units.0.payments.captures.0', []);

        return [
            'status' => (string) $res->json('status'),
            'capture_id' => $capture['id'] ?? null,
            'amount' => $capture['amount']['value'] ?? null,
            'currency' => $capture['amount']['currency_code'] ?? null,
            'payer_email' => $res->json('payer.email_address'),
        ];
    }

    /** Read an order back from PayPal (used to double-check amounts). */
    public function getOrder(string $orderId): array
    {
        $res = $this->request()->get($this->cfg['base_url']."/v2/checkout/orders/{$orderId}");

        if (! $res->successful()) {
            $this->logFailure('get order', $res);
            throw new RuntimeException('Could not read the PayPal order.');
        }

        return $res->json();
    }

    // ------------------------------------------------------------ subscriptions

    /**
     * The reusable catalog product every donation plan hangs off. Created once
     * per mode and cached, so we don't make a new product on every plan.
     */
    public function ensureProduct(): string
    {
        $key = 'paypal:product:'.$this->mode().':'.md5((string) $this->cfg['client_id']);

        return Cache::rememberForever($key, function () {
            $res = $this->request()->post($this->cfg['base_url'].'/v1/catalogs/products', [
                'name' => (string) config('paypal.brand_name').' Donation',
                'description' => 'Recurring charitable donation',
                'type' => 'SERVICE',
                'category' => 'CHARITY',
            ]);

            if (! $res->successful()) {
                $this->logFailure('create product', $res);
                throw new RuntimeException('Could not set up recurring giving.');
            }

            return (string) $res->json('id');
        });
    }

    /**
     * Find or create a recurring billing plan for this exact amount + currency +
     * interval (DAY, WEEK, MONTH or YEAR), so the donor is charged the same
     * amount every period. Plans are cached in paypal_plans (scoped by mode)
     * and reused.
     */
    public function ensureRecurringPlan(float $amount, string $currency, string $interval = 'MONTH', float $setupFee = 0, int $totalCycles = 0): string
    {
        // 0 = until the donor cancels; a number = it stops by itself after that many billings.
        $totalCycles = max(0, $totalCycles);
        $amount = round($amount, 2);
        // One-off gifts in the same basket: charged once, at sign-up, never repeated.
        $setupFee = max(0, round($setupFee, 2));
        $interval = in_array(strtoupper($interval), ['DAY', 'WEEK', 'MONTH', 'YEAR'], true) ? strtoupper($interval) : 'MONTH';
        $word = match ($interval) {
            'DAY' => 'Daily', 'WEEK' => 'Weekly', 'YEAR' => 'Yearly', default => 'Monthly'
        };

        $existing = PayPalPlan::query()
            ->where('mode', $this->mode())
            ->where('currency', $currency)
            ->where('amount', $amount)
            ->where('interval', $interval)
            ->where('setup_fee', $setupFee)
            ->where('total_cycles', $totalCycles)
            ->first();

        if ($existing) {
            return $existing->plan_id;
        }

        $productId = $this->ensureProduct();

        $res = $this->request()->post($this->cfg['base_url'].'/v1/billing/plans', [
            'product_id' => $productId,
            'name' => $word.' gift '.$currency.' '.number_format($amount, 2).($totalCycles > 0 ? ' x '.$totalCycles : '').($setupFee > 0 ? ' + one-off '.number_format($setupFee, 2) : ''),
            'description' => $word.' recurring donation of '.$currency.' '.number_format($amount, 2),
            'status' => 'ACTIVE',
            'billing_cycles' => [[
                'frequency' => ['interval_unit' => $interval, 'interval_count' => 1],
                'tenure_type' => 'REGULAR',
                'sequence' => 1,
                'total_cycles' => $totalCycles, // 0 = until cancelled
                'pricing_scheme' => [
                    'fixed_price' => [
                        'value' => number_format($amount, 2, '.', ''),
                        'currency_code' => $currency,
                    ],
                ],
            ]],
            'payment_preferences' => array_filter([
                'auto_bill_outstanding' => true,
                'setup_fee' => $setupFee > 0
                    ? ['value' => number_format($setupFee, 2, '.', ''), 'currency_code' => $currency]
                    : null,
                // If the one-off part fails to charge, don't start the subscription.
                'setup_fee_failure_action' => $setupFee > 0 ? 'CANCEL' : 'CONTINUE',
                'payment_failure_threshold' => 3,
            ], fn ($v) => $v !== null),
        ]);

        if (! $res->successful()) {
            $this->logFailure('create plan', $res);
            throw new RuntimeException('Could not set up the recurring plan.');
        }

        $planId = (string) $res->json('id');

        PayPalPlan::create([
            'mode' => $this->mode(),
            'currency' => $currency,
            'amount' => $amount,
            'interval' => $interval,
            'setup_fee' => $setupFee,
            'total_cycles' => $totalCycles,
            'product_id' => $productId,
            'plan_id' => $planId,
        ]);

        return $planId;
    }

    /** Read a subscription back from PayPal (to verify + record it). */
    public function getSubscription(string $subscriptionId): array
    {
        $res = $this->request()->get($this->cfg['base_url']."/v1/billing/subscriptions/{$subscriptionId}");

        if (! $res->successful()) {
            $this->logFailure('get subscription', $res);
            throw new RuntimeException('Could not read the PayPal subscription.');
        }

        return $res->json();
    }

    /** Cancel an active subscription (admin action). Returns true on success. */
    public function cancelSubscription(string $subscriptionId, string $reason = 'Cancelled by the charity'): bool
    {
        try {
            $res = $this->request()->post(
                $this->cfg['base_url']."/v1/billing/subscriptions/{$subscriptionId}/cancel",
                ['reason' => mb_substr($reason, 0, 127)]
            );
        } catch (\Throwable $e) {
            Log::error('PayPal cancel subscription failed', ['subscription' => $subscriptionId, 'error' => $e->getMessage()]);

            return false;
        }

        if ($res->successful()) {
            return true;
        }

        $this->logFailure('cancel subscription', $res);

        // PayPal refuses to cancel one that is already cancelled/expired: nothing left to stop.
        try {
            return in_array($this->getSubscription($subscriptionId)['status'] ?? '', ['CANCELLED', 'EXPIRED'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Verify a webhook really came from PayPal.
     *
     * Returns false when no webhook ID is configured, so an unconfigured
     * install can never be tricked into trusting a forged notification.
     */
    public function verifyWebhook(array $headers, array $body): bool
    {
        $webhookId = $this->cfg['webhook_id'] ?? null;

        if (empty($webhookId)) {
            return false;
        }

        $header = fn (string $name) => $headers[strtolower($name)][0] ?? null;

        $res = $this->request()->post($this->cfg['base_url'].'/v1/notifications/verify-webhook-signature', [
            'auth_algo' => $header('paypal-auth-algo'),
            'cert_url' => $header('paypal-cert-url'),
            'transmission_id' => $header('paypal-transmission-id'),
            'transmission_sig' => $header('paypal-transmission-sig'),
            'transmission_time' => $header('paypal-transmission-time'),
            'webhook_id' => $webhookId,
            'webhook_event' => $body,
        ]);

        return $res->successful() && $res->json('verification_status') === 'SUCCESS';
    }

    private function request()
    {
        return Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(30);
    }

    /** Log the failure without ever writing credentials into the log. */
    private function logFailure(string $step, Response $res): void
    {
        Log::error("PayPal {$step} failed", [
            'status' => $res->status(),
            'body' => mb_substr($res->body(), 0, 1000),
        ]);
    }
}
