<?php

namespace App\Services;

use App\Models\Donation;

/**
 * Stops a regular gift at whichever provider collects it (GoCardless or PayPal),
 * marks it cancelled on our side and tells the CRM. Used by the donor's My Account
 * and by the admin, so both behave identically.
 */
class SubscriptionCanceller
{
    /** Stop it with the provider only. Never throws. */
    public function cancelAtProvider(Donation $donation, string $reason): bool
    {
        if (empty($donation->subscription_id)) {
            return false;
        }

        try {
            return $donation->payment_provider === 'gocardless'
                ? app(GoCardless::class)->cancelSubscription($donation->subscription_id)
                : app(PayPal::class)->cancelSubscription($donation->subscription_id, $reason);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Stop it everywhere: provider, our record, CRM. False (and nothing changed) if the provider refused. */
    public function stop(Donation $donation, string $reason): bool
    {
        if (! $this->cancelAtProvider($donation, $reason)) {
            return false;
        }

        $donation->update(['subscription_status' => 'CANCELLED', 'status' => 'cancelled']);
        app(CrmDonations::class)->reportSubscriptionEnded($donation->fresh());

        return true;
    }
}
