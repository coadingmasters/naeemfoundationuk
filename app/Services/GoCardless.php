<?php

namespace App\Services;

use App\Support\DonationCart;
use App\Support\Seasons;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * GoCardless Direct Debit for the UK site's regular (recurring) gifts.
 *
 * The donor types their bank details on GoCardless' own hosted page (a "billing
 * request flow"), never on ours. That gives us one mandate; each regular gift
 * is then its own GoCardless subscription on it, so every gift can be stopped
 * on its own. Amounts are always recalculated from the server-side basket.
 *
 * The token lives only in the server's .env (GOCARDLESS_TOKEN) and is never logged.
 */
class GoCardless
{
    /** Frequencies GoCardless can collect (it has no daily schedule). */
    public const INTERVALS = ['weekly' => 'weekly', 'monthly' => 'monthly', 'yearly' => 'yearly'];

    public function isConfigured(): bool
    {
        return (string) config('services.gocardless.token') !== '';
    }

    public function baseUrl(): string
    {
        return config('services.gocardless.environment') === 'live'
            ? 'https://api.gocardless.com'
            : 'https://api-sandbox.gocardless.com';
    }

    /**
     * Should the Direct Debit option be shown for this basket right now?
     *
     * Only the UK site, only when switched on (or previewed by the team), only
     * when the basket has regular gifts and every one is weekly/monthly/yearly.
     */
    public function offered(): bool
    {
        $mode = (string) config('services.gocardless.mode', 'off');

        if (! $this->isConfigured() || ! in_array($mode, ['preview', 'on'], true)) {
            return false;
        }

        if ($mode === 'preview' && ! session('gocardless_preview')) {
            return false;
        }

        if (region('code') !== 'GB' || ! DonationCart::isRecurring()) {
            return false;
        }

        foreach (DonationCart::recurringLines() as $line) {
            $supported = isset(self::INTERVALS[$line['frequency'] ?? ''])
                // A Ramadan / Dhul Hijjah daily gift is a dated schedule of payments, which GoCardless can do.
                || (($line['frequency'] ?? '') === 'daily' && Seasons::usable($line['schedule'] ?? null));

            if (! $supported) {
                return false;
            }
        }

        return true;
    }

    // ----------------------------------------------------------- sign-up flow

    /**
     * Start a mandate set-up and return [billing request id, the GoCardless page to send the donor to].
     *
     * @param  array<string, mixed>  $details  Donor details from checkout.
     * @return array{0: string, 1: string}
     */
    public function startMandate(array $details, string $reference, string $returnUrl, string $exitUrl): array
    {
        $request = $this->post('/billing_requests', ['billing_requests' => [
            'mandate_request' => ['scheme' => 'bacs', 'currency' => 'GBP'],
            'metadata' => ['reference' => $reference],
        ]], 'nf-br-'.$reference.'-'.bin2hex(random_bytes(4)));

        $requestId = (string) ($request['billing_requests']['id'] ?? '');

        $flow = $this->post('/billing_request_flows', ['billing_request_flows' => [
            'redirect_uri' => $returnUrl,
            'exit_uri' => $exitUrl,
            'prefilled_customer' => array_filter([
                'given_name' => mb_substr((string) ($details['first_name'] ?? ''), 0, 100),
                'family_name' => mb_substr((string) ($details['last_name'] ?? ''), 0, 100),
                'email' => (string) ($details['email'] ?? ''),
                'address_line1' => mb_substr((string) ($details['billing_address'] ?? ''), 0, 100),
                'city' => mb_substr((string) ($details['city'] ?? ''), 0, 100),
                'postal_code' => mb_substr((string) ($details['postcode'] ?? ''), 0, 20),
                'country_code' => 'GB',
            ]),
            'links' => ['billing_request' => $requestId],
        ]]);

        $url = (string) ($flow['billing_request_flows']['authorisation_url'] ?? '');

        if ($requestId === '' || $url === '') {
            throw new RuntimeException('GoCardless did not return a sign-up page.');
        }

        return [$requestId, $url];
    }

    /**
     * The mandate id once the donor has finished on GoCardless' page, or null if they have not.
     */
    public function completedMandate(string $billingRequestId): ?string
    {
        $res = $this->get('/billing_requests/'.rawurlencode($billingRequestId));
        $br = $res['billing_requests'] ?? [];

        if (($br['status'] ?? '') !== 'fulfilled') {
            return null;
        }

        $mandate = $br['links']['mandate_request_mandate'] ?? null;

        return is_string($mandate) && $mandate !== '' ? $mandate : null;
    }

    // ----------------------------------------------------------- collecting money

    /**
     * Start a regular gift on the mandate. $key makes a retry safe (no double subscription).
     *
     * @return array<string, mixed> The GoCardless subscription.
     */
    public function createSubscription(string $mandateId, float $amount, string $frequency, string $name, string $reference, string $key): array
    {
        $res = $this->post('/subscriptions', ['subscriptions' => [
            'amount' => $this->pence($amount),
            'currency' => 'GBP',
            'name' => mb_substr($name, 0, 255),
            'interval_unit' => self::INTERVALS[$frequency] ?? 'monthly',
            'interval' => 1,
            'links' => ['mandate' => $mandateId],
            'metadata' => ['reference' => $reference],
        ]], $key);

        return $res['subscriptions'] ?? [];
    }

    /**
     * Take a single payment on the mandate (the basket's one-off gifts).
     *
     * @return array<string, mixed> The GoCardless payment.
     */
    public function createPayment(string $mandateId, float $amount, string $description, string $reference, string $key): array
    {
        $res = $this->post('/payments', ['payments' => [
            'amount' => $this->pence($amount),
            'currency' => 'GBP',
            'description' => mb_substr($description, 0, 255),
            'links' => ['mandate' => $mandateId],
            'metadata' => ['reference' => $reference],
        ]], $key);

        return $res['payments'] ?? [];
    }

    /**
     * Dated payments on the mandate (Ramadan / Dhul Hijjah nights): one payment per charge date,
     * and nothing after the last one. $key makes a retry safe.
     *
     * @param  array<int, array{date: string, pence: int}>  $instalments
     * @return array<string, mixed> The GoCardless instalment schedule.
     */
    public function createInstalmentSchedule(string $mandateId, string $name, array $instalments, string $reference, string $key): array
    {
        $res = $this->post('/instalment_schedules/create_with_dates', ['instalment_schedules' => [
            'name' => mb_substr($name, 0, 100),
            'total_amount' => array_sum(array_column($instalments, 'pence')),
            'currency' => 'GBP',
            'instalments' => array_map(fn ($i) => ['charge_date' => $i['date'], 'amount' => $i['pence']], $instalments),
            'links' => ['mandate' => $mandateId],
            'metadata' => ['reference' => $reference],
        ]], $key);

        return $res['instalment_schedules'] ?? [];
    }

    /** The earliest date a payment on this mandate can be collected (YYYY-MM-DD), or null if unknown. */
    public function nextPossibleChargeDate(string $mandateId): ?string
    {
        try {
            $date = $this->get('/mandates/'.rawurlencode($mandateId))['mandates']['next_possible_charge_date'] ?? null;
        } catch (\Throwable) {
            return null;
        }

        return is_string($date) && $date !== '' ? $date : null;
    }

    /** @return array<string, mixed> */
    public function getSubscription(string $subscriptionId): array
    {
        return $this->get('/subscriptions/'.rawurlencode($subscriptionId))['subscriptions'] ?? [];
    }

    /** Stop a regular gift. A subscription that is already stopped counts as success. */
    public function cancelSubscription(string $subscriptionId): bool
    {
        try {
            $res = $this->client()->post($this->baseUrl().$this->resourcePath($subscriptionId).'/actions/cancel', ['data' => new \stdClass]);
        } catch (\Throwable $e) {
            Log::error('GoCardless cancel subscription failed', ['subscription' => $subscriptionId, 'error' => $e->getMessage()]);

            return false;
        }

        if ($res->successful()) {
            return true;
        }

        // GoCardless refuses to cancel one that is already cancelled/finished: nothing left to stop.
        if ($this->alreadyEnded($subscriptionId)) {
            return true;
        }

        $this->logFailure('cancel subscription', $res);

        return false;
    }

    // ---------------------------------------------------------------- webhooks

    /** Was this webhook really sent by GoCardless? (HMAC-SHA256 of the raw body with our secret.) */
    public function verifyWebhook(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.gocardless.webhook_secret');

        if ($secret === '' || ! $signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    // ----------------------------------------------------------------- helpers

    /** Pounds to pence, without float drift. */
    public function pence(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /** A dated schedule has an id starting "IS", a regular gift "SB". */
    private function resourcePath(string $id): string
    {
        return (str_starts_with($id, 'IS') ? '/instalment_schedules/' : '/subscriptions/').rawurlencode($id);
    }

    private function alreadyEnded(string $subscriptionId): bool
    {
        try {
            if (str_starts_with($subscriptionId, 'IS')) {
                return in_array($this->get($this->resourcePath($subscriptionId))['instalment_schedules']['status'] ?? '', ['cancelled', 'completed'], true);
            }

            return in_array($this->getSubscription($subscriptionId)['status'] ?? '', ['cancelled', 'finished'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $body, ?string $idempotencyKey = null): array
    {
        $client = $this->client();

        if ($idempotencyKey) {
            $client = $client->withHeaders(['Idempotency-Key' => mb_substr($idempotencyKey, 0, 128)]);
        }

        $res = $client->post($this->baseUrl().$path, $body);

        return $this->parse($res, 'POST '.$path);
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        return $this->parse($this->client()->get($this->baseUrl().$path), 'GET '.$path);
    }

    /** @return array<string, mixed> */
    private function parse(Response $res, string $step): array
    {
        if (! $res->successful()) {
            $this->logFailure($step, $res);

            throw new RuntimeException('GoCardless request failed: '.$step);
        }

        return $res->json() ?? [];
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('GoCardless is not configured.');
        }

        return Http::withToken((string) config('services.gocardless.token'))
            ->withHeaders(['GoCardless-Version' => '2015-07-06'])
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }

    /** Log the failure without ever writing the token into the log. */
    private function logFailure(string $step, Response $res): void
    {
        Log::error("GoCardless {$step} failed", [
            'status' => $res->status(),
            'body' => mb_substr($res->body(), 0, 1000),
        ]);
    }
}
