<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsDonationOutcome;
use App\Models\Donation;
use App\Services\CrmDonations;
use App\Services\GoCardless;
use App\Support\DonationCart;
use App\Support\Seasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Direct Debit (GoCardless) for the UK site's regular gifts.
 *
 *  1. start()   - the donor is sent to GoCardless' own page to give their bank details.
 *  2. return()  - they come back; we start one subscription per regular gift on their mandate.
 *  3. webhook() - GoCardless tells us about every payment / cancellation afterwards.
 *
 * The browser never sends an amount: everything is recalculated from the basket here.
 */
class GoCardlessController extends Controller
{
    use RecordsDonationOutcome;

    private const METHOD = 'Direct Debit';

    public function __construct(private GoCardless $gocardless) {}

    /** Send the donor to GoCardless to set up their Direct Debit. */
    public function start(Request $request): RedirectResponse
    {
        $donation = session('donation');

        if (! $donation || DonationCart::isEmpty()) {
            return redirect()->route('donate.checkout');
        }

        if (! $this->gocardless->offered()) {
            return redirect()->route('donate.payment')->withErrors(['payment' => 'Direct Debit is not available for this gift. Please use PayPal.']);
        }

        $coverFee = $request->boolean('cover_fee');

        try {
            [$requestId, $url] = $this->gocardless->startMandate(
                $donation['details'] ?? [],
                $donation['reference'],
                route('donate.gocardless.return'),
                route('donate.payment'),
            );
        } catch (Throwable $e) {
            return redirect()->route('donate.payment')->withErrors(['payment' => 'Could not reach our Direct Debit provider. Please try again, or use PayPal.']);
        }

        session(['donation.pending_gocardless' => [
            'billing_request' => $requestId,
            'cover_fee' => $coverFee,
        ]]);

        return redirect()->away($url);
    }

    /** The donor is back from GoCardless: create the regular gifts on their new mandate. */
    public function handleReturn(Request $request): RedirectResponse
    {
        $donation = session('donation');
        $pending = session('donation.pending_gocardless');

        if (! $donation || ! $pending || DonationCart::isEmpty()) {
            return redirect()->route('donate.checkout');
        }

        // One return at a time, so a double-click or refresh can never start a gift twice.
        $lock = Cache::lock('gocardless-return:'.$pending['billing_request'], 60);

        if (! $lock->get()) {
            return redirect()->route('donate.payment');
        }

        try {
            return $this->complete($donation, $pending);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, mixed>  $donation */
    private function complete(array $donation, array $pending): RedirectResponse
    {
        try {
            $mandate = $this->gocardless->completedMandate($pending['billing_request']);
        } catch (Throwable $e) {
            return redirect()->route('donate.payment')->withErrors(['payment' => 'We could not confirm your Direct Debit. Please try again, or use PayPal.']);
        }

        if (! $mandate) {
            return redirect()->route('donate.payment')->withErrors(['payment' => 'Your Direct Debit was not completed. Please try again, or use PayPal.']);
        }

        $coverFee = (bool) $pending['cover_fee'];
        $reference = (string) $donation['reference'];
        $lines = DonationCart::recurringLines();
        $oneOffItems = array_values(array_filter(
            DonationCart::items(),
            fn ($i) => ($i['frequency'] ?? 'one-off') === 'one-off',
        ));
        $oneOffAmount = DonationCart::oneOffAmount($coverFee);
        $created = [];
        $failed = 0;

        foreach ($lines as $index => $line) {
            $step = $index + 1;
            $rowReference = $step === 1 ? $reference : $reference.'-'.$step;
            $amount = DonationCart::lineRecurringAmount($line, $coverFee);

            try {
                $gift = ($line['frequency'] ?? '') === 'daily' && ! empty($line['schedule'])
                    ? $this->startSchedule($mandate, $line, $amount, $rowReference, $pending['billing_request'])
                    : $this->startSubscription($mandate, $line, $amount, $rowReference, $pending['billing_request']);
            } catch (Throwable $e) {
                $failed++;
                Log::error('GoCardless gift not created', ['reference' => $rowReference, 'error' => $e->getMessage()]);

                continue;
            }

            $subscription = $gift['resource'];

            if (! empty($gift['note'])) {
                $line['schedule_note'] = $gift['note'];
            }

            // The basket's one-off gifts are taken once, with the first regular gift that went through.
            $paymentId = null;
            $firstRow = $created === [];
            $oneOff = $firstRow ? $oneOffAmount : 0.0;

            if ($oneOff > 0) {
                try {
                    $payment = $this->gocardless->createPayment(
                        $mandate,
                        $oneOff,
                        'One-off donation '.$reference,
                        $reference,
                        'nf-pay-'.$pending['billing_request'],
                    );
                    $paymentId = (string) ($payment['id'] ?? '') ?: null;
                } catch (Throwable $e) {
                    Log::error('GoCardless one-off payment not created', ['reference' => $reference, 'error' => $e->getMessage()]);
                    $oneOff = 0.0;
                }
            }

            $rowItems = $oneOff > 0 ? array_merge($oneOffItems, [$line]) : [$line];
            // A dated schedule is charged once per night, so its line counts as many times as there are nights.
            $subtotal = round(array_sum(array_map(
                fn ($i) => DonationCart::lineSubtotal($i) * (($i['id'] ?? null) === $line['id'] ? $gift['units'] : 1),
                $rowItems,
            )), 2);
            $summary = [
                'items' => $rowItems,
                'subtotal' => $subtotal,
                'fee' => $coverFee ? round($subtotal * DonationCart::FEE_RATE, 2) : 0.0,
                // A dated schedule commits the donor to all its nights; a regular gift to one period.
                'total' => round($gift['total'] + $oneOff, 2),
            ];

            $nextCharge = $gift['next'];

            try {
                $this->saveRow($donation, $step, $rowReference, $summary, $amount, (string) $line['frequency'], $subscription, $nextCharge, $coverFee, $paymentId);
            } catch (Throwable $e) {
                Log::error('GoCardless donation save failed', ['reference' => $rowReference, 'error' => $e->getMessage()]);
            }

            $rowDonation = ['reference' => $rowReference] + $donation;
            $subscriptionId = (string) ($subscription['id'] ?? '');
            $this->sendDonationReceipt($rowDonation, $summary, 'GBP', self::METHOD);
            $this->notifyOwnerOfDonation($rowDonation, $summary, 'GBP', $subscriptionId, true, self::METHOD);
            $this->recordInCrm($rowDonation, $summary, 'GBP', $subscriptionId);

            $created[] = [
                'reference' => $rowReference,
                'total' => $summary['total'],
                'amount' => $amount,
                'setup_fee' => $oneOff,
                'frequency' => (string) $line['frequency'],
            ];
        }

        if ($created === []) {
            return redirect()->route('donate.payment')->withErrors(['payment' => 'We could not set up your Direct Debit. Nothing has been taken. Please try again, or use PayPal.']);
        }

        DonationCart::clear();
        session()->forget(['donation', 'donation_consent']);
        session(['donation_completed' => [
            'reference' => $reference,
            'total' => round(array_sum(array_column($created, 'total')), 2),
            'recurring_amount' => round(array_sum(array_column($created, 'amount')), 2),
            'one_off' => round(array_sum(array_column($created, 'setup_fee')), 2),
            'recurring' => true,
            'frequency' => $created[0]['frequency'],
            'gifts' => count($created),
            'mixed_frequencies' => count(array_unique(array_column($created, 'frequency'))) > 1,
            'direct_debit' => true,
            'incomplete' => $failed,
        ]]);

        return redirect()->route('donate.thank-you');
    }

    /**
     * A weekly / monthly / yearly gift: one GoCardless subscription.
     *
     * @param  array<string, mixed>  $line
     * @return array{resource: array<string, mixed>, next: ?string, total: float, note: ?string, units: int}
     */
    private function startSubscription(string $mandate, array $line, float $amount, string $rowReference, string $billingRequest): array
    {
        $subscription = $this->gocardless->createSubscription(
            $mandate,
            $amount,
            (string) $line['frequency'],
            (string) $line['cause'],
            $rowReference,
            'nf-sub-'.$billingRequest.'-'.$line['id'],
        );

        return [
            'resource' => $subscription,
            'next' => $subscription['upcoming_payments'][0]['charge_date'] ?? ($subscription['start_date'] ?? null),
            'total' => $amount,
            'note' => null,
            'units' => 1,
        ];
    }

    /**
     * A Ramadan / Dhul Hijjah gift: one payment per night on the dates the admin set, and nothing after the
     * last one. The dates come from the server's season settings, never from the browser.
     *
     * @param  array<string, mixed>  $line
     * @return array{resource: array<string, mixed>, next: ?string, total: float, note: ?string, units: int}
     */
    private function startSchedule(string $mandate, array $line, float $perNight, string $rowReference, string $billingRequest): array
    {
        [$season, $duration] = Seasons::parseSchedule($line['schedule']) ?? throw new \RuntimeException('Unknown giving schedule.');

        // Never charge for a season that has already finished (nights that are only partly gone are collected with the first payment).
        if (! Seasons::usable($line['schedule'])) {
            throw new \RuntimeException('That giving period has already ended.');
        }

        $earliest = Carbon::parse($this->gocardless->nextPossibleChargeDate($mandate) ?? Carbon::today()->addDays(5)->toDateString());
        $instalments = Seasons::instalments(Seasons::dates($season, $duration), $this->gocardless->pence($perNight), $earliest);

        if ($instalments === []) {
            throw new \RuntimeException('That giving period has already ended.');
        }

        $schedule = $this->gocardless->createInstalmentSchedule(
            $mandate,
            (string) $line['cause'],
            $instalments,
            $rowReference,
            'nf-sched-'.$billingRequest.'-'.$line['id'],
        );

        if (empty($schedule['id'])) {
            throw new \RuntimeException('GoCardless did not create the schedule.');
        }

        return [
            'resource' => ['id' => $schedule['id'], 'status' => 'active'],
            'next' => $instalments[0]['date'],
            'total' => round(array_sum(array_column($instalments, 'pence')) / 100, 2),
            'note' => trim(Seasons::note($line['schedule']).'. '.Seasons::paymentPlanNote($instalments, $this->gocardless->pence($perNight))),
            'units' => (int) round(array_sum(array_column($instalments, 'pence')) / max(1, $this->gocardless->pence($perNight))),
        ];
    }

    /** The first gift fills the donation row made at checkout; later ones get a row of their own. */
    private function saveRow(array $donation, int $step, string $reference, array $summary, float $amount, string $frequency, array $subscription, ?string $nextCharge, bool $coverFee, ?string $paymentId): void
    {
        if (! Schema::hasTable('donations')) {
            return;
        }

        $fields = [
            'items' => $summary['items'],
            'subtotal' => $summary['subtotal'],
            'fee' => $summary['fee'],
            'total' => $summary['total'],
            'recurring_amount' => $amount,
            'cover_fee' => $coverFee,
            'frequency' => $frequency,
            'status' => 'active',
            'payment_provider' => 'gocardless',
            'payment_id' => $paymentId,
            'subscription_id' => (string) ($subscription['id'] ?? ''),
            'subscription_status' => strtoupper((string) ($subscription['status'] ?? 'ACTIVE')),
            'next_billing_at' => $nextCharge ? Carbon::parse($nextCharge) : null,
            'paid_at' => now(),
        ];

        $base = Donation::withoutGlobalScope('region')->where('reference', $donation['reference'])->first();

        if (! $base) {
            return;
        }

        if ($step === 1) {
            $base->fill($fields)->save();

            return;
        }

        Donation::create($base->only([
            'region', 'first_name', 'last_name', 'email', 'phone', 'billing_address', 'city', 'postcode',
            'gift_aid', 'contact_consent', 'on_behalf_of_organisation', 'organisation_name', 'currency',
        ]) + ['reference' => $reference] + $fields);
    }

    // ---------------------------------------------------------------- webhook

    /**
     * GoCardless server-to-server notifications: payments collected or failed,
     * regular gifts cancelled (by the donor at their bank, or by us).
     */
    public function webhook(Request $request): JsonResponse
    {
        if (! $this->gocardless->verifyWebhook($request->getContent(), $request->header('Webhook-Signature'))) {
            Log::warning('GoCardless webhook rejected (signature not verified)');

            // GoCardless asks for 498 when the signature is wrong.
            return response()->json(['status' => 'invalid signature'], 498);
        }

        foreach ((array) $request->input('events', []) as $event) {
            try {
                $this->handleEvent((array) $event);
            } catch (Throwable $e) {
                Log::error('GoCardless webhook event failed', ['event' => $event['id'] ?? null, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    /** @param  array<string, mixed>  $event */
    private function handleEvent(array $event): void
    {
        $type = (string) ($event['resource_type'] ?? '');
        $action = (string) ($event['action'] ?? '');
        $subscriptionId = (string) ($event['links']['subscription'] ?? $event['links']['instalment_schedule'] ?? '');

        if ($subscriptionId === '') {
            return;
        }

        if ($type === 'payments' && $action === 'failed') {
            Log::warning('GoCardless payment failed', ['subscription' => $subscriptionId, 'cause' => $event['details']['cause'] ?? null]);
        }

        if (! in_array($type, ['subscriptions', 'payments', 'instalment_schedules'], true)) {
            return;
        }

        $donation = Donation::withoutGlobalScope('region')->where('subscription_id', $subscriptionId)->first();

        if (! $donation) {
            return;
        }

        // A dated schedule that has run to its last night simply finished: keep it as a completed gift.
        if ($type === 'instalment_schedules' && $action === 'completed') {
            $donation->fill(['subscription_status' => 'COMPLETED', 'status' => 'paid'])->save();

            return;
        }

        $status = match (true) {
            $type === 'subscriptions' && in_array($action, ['cancelled', 'finished', 'customer_approval_denied'], true) => strtoupper($action),
            $type === 'instalment_schedules' && in_array($action, ['cancelled', 'errored', 'creation_failed'], true) => strtoupper($action),
            default => null,
        };

        if ($status) {
            $wasActive = $donation->status !== 'cancelled';

            $donation->fill(['subscription_status' => $status, 'status' => 'cancelled'])->save();

            // Tell the CRM once (it never controls the billing).
            if ($wasActive) {
                app(CrmDonations::class)->reportSubscriptionEnded($donation->fresh());
            }

            return;
        }

        // Anything else (a payment collected, one created, approval granted): refresh the next payment date.
        if (str_starts_with($subscriptionId, 'IS') || $type === 'instalment_schedules') {
            return;
        }

        $subscription = $this->gocardless->getSubscription($subscriptionId);
        $next = $subscription['upcoming_payments'][0]['charge_date'] ?? null;

        $donation->fill([
            'subscription_status' => strtoupper((string) ($subscription['status'] ?? $donation->subscription_status)),
            'next_billing_at' => $next ? Carbon::parse($next) : $donation->next_billing_at,
        ])->save();
    }
}
