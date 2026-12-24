<?php

namespace App\Http\Controllers\Concerns;

use App\Mail\DonationReceipt;
use App\Mail\NewDonationAlert;
use App\Services\CrmDonations;
use App\Support\Country;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * What happens after a donation is paid or set up, whichever provider took it:
 * the donor's receipt, the charity's alert, and the CRM record. None of these may
 * ever fail the donor's checkout - the money (or mandate) is already in.
 */
trait RecordsDonationOutcome
{
    protected function sendDonationReceipt(array $donation, array $summary, string $currency, string $paymentMethod = 'PayPal'): void
    {
        $details = $donation['details'] ?? [];
        $email = $details['email'] ?? null;

        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new DonationReceipt(
                reference: $donation['reference'],
                name: trim(($details['first_name'] ?? '').' '.($details['last_name'] ?? '')),
                items: $summary['items'],
                subtotal: (float) $summary['subtotal'],
                fee: (float) $summary['fee'],
                total: (float) $summary['total'],
                giftAid: (bool) ($details['gift_aid'] ?? false),
                currencySymbol: ['GBP' => '£', 'USD' => '$', 'CAD' => 'CA$'][$currency] ?? '£',
                paymentMethod: $paymentMethod,
            ));
        } catch (Throwable $e) {
            // Mail transport unavailable — the donation still completes.
            Log::error('Donation receipt email failed', ['reference' => $donation['reference'], 'error' => $e->getMessage()]);
        }
    }

    /**
     * Report the PAID donation to the CRM ("Donation API"). The donor has already
     * paid, so this must never break their checkout: any failure is logged and
     * kept on the donation row, and `php artisan crm:record-donations` re-sends it.
     *
     * @param  array<string, mixed>  $donation  Session donation (reference + checkout details).
     * @param  array<string, mixed>  $summary
     */
    protected function recordInCrm(array $donation, array $summary, string $currency, string $paymentId): void
    {
        try {
            $crm = app(CrmDonations::class);

            if (! $crm->enabledFor($currency)) {
                return;
            }

            $payload = $crm->buildPayload(
                $donation['details'] ?? [],
                $summary['items'],
                $donation['reference'],
                (string) Country::get('name', 'United Kingdom'),
                $currency,
                $paymentId,
                null,
                (float) ($summary['fee'] ?? 0),
            );
            $crm->recordPaid($currency, $payload);

            $state = ['recorded_at' => now()->toDateTimeString(), 'record_error' => null];
        } catch (Throwable $e) {
            Log::error('CRM record failed', ['reference' => $donation['reference'], 'error' => $e->getMessage()]);

            $state = ['record_error' => mb_substr($e->getMessage(), 0, 300), 'record_failed_at' => now()->toDateTimeString()];
        }

        CrmDonations::saveRecordState($donation['reference'], $state);
    }

    /** Let the charity know a donation has come in (separate from the donor's receipt). */
    protected function notifyOwnerOfDonation(array $donation, array $summary, string $currency, string $paymentId, bool $recurring, string $paymentMethod = 'PayPal'): void
    {
        $notify = config('mail.notify');

        if (! $notify) {
            return;
        }

        try {
            Mail::to($notify)->send(new NewDonationAlert(
                reference: $donation['reference'],
                details: $donation['details'] ?? [],
                items: $summary['items'],
                subtotal: (float) $summary['subtotal'],
                fee: (float) $summary['fee'],
                total: (float) $summary['total'],
                currency: $currency,
                currencySymbol: ['GBP' => '£', 'USD' => '$', 'CAD' => 'CA$'][$currency] ?? '£',
                paymentId: $paymentId,
                recurring: $recurring,
                paymentMethod: $paymentMethod,
            ));
        } catch (Throwable $e) {
            Log::error('Donation owner notification failed', ['reference' => $donation['reference'], 'error' => $e->getMessage()]);
        }
    }
}
