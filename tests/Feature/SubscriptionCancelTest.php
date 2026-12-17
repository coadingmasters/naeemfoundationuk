<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Services\SubscriptionCanceller;
use App\Support\DonationCart;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Stopping a regular gift works for BOTH providers, from My Account and from admin
 * (they share SubscriptionCanceller). DB-free: the provider APIs are faked.
 */
class SubscriptionCancelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.gocardless.token' => 'gc_token',
            'services.gocardless.environment' => 'live',
            'paypal.mode' => 'live',
            'paypal.live.client_id' => 'pp_id',
            'paypal.live.client_secret' => 'pp_secret',
        ]);
    }

    private function gift(string $provider, string $subscriptionId): Donation
    {
        return new Donation(['payment_provider' => $provider, 'subscription_id' => $subscriptionId, 'status' => 'active']);
    }

    public function test_a_direct_debit_gift_is_stopped_at_gocardless_only(): void
    {
        Http::fake(['*' => Http::response(['subscriptions' => ['status' => 'cancelled']])]);

        $this->assertTrue(app(SubscriptionCanceller::class)->cancelAtProvider($this->gift('gocardless', 'SB123'), 'Cancelled by the donor.'));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.gocardless.com/subscriptions/SB123/actions/cancel');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'paypal'));
    }

    public function test_a_paypal_gift_is_stopped_at_paypal_only(): void
    {
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
            '*/cancel' => Http::response('', 204),
        ]);

        $this->assertTrue(app(SubscriptionCanceller::class)->cancelAtProvider($this->gift('paypal', 'I-ABC'), 'Cancelled by the donor.'));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api-m.paypal.com/v1/billing/subscriptions/I-ABC/cancel');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'gocardless'));
    }

    public function test_every_regular_gift_can_be_stopped_one_after_another(): void
    {
        // A basket with several regular gifts makes several subscriptions: each must stop on its own.
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
            '*/cancel' => Http::response('', 204),
            '*/actions/cancel' => Http::response(['subscriptions' => ['status' => 'cancelled']]),
        ]);
        $canceller = app(SubscriptionCanceller::class);

        $this->assertTrue($canceller->cancelAtProvider($this->gift('paypal', 'I-ONE'), 'x'));
        $this->assertTrue($canceller->cancelAtProvider($this->gift('paypal', 'I-TWO'), 'x'));
        $this->assertTrue($canceller->cancelAtProvider($this->gift('gocardless', 'SB1'), 'x'));
        $this->assertTrue($canceller->cancelAtProvider($this->gift('gocardless', 'SB2'), 'x'));

        Http::assertSentCount(5); // one PayPal token (cached), two PayPal cancels, two GoCardless cancels
    }

    public function test_a_paypal_gift_that_is_already_cancelled_counts_as_stopped(): void
    {
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
            '*/I-GONE/cancel' => Http::response(['name' => 'SUBSCRIPTION_STATUS_INVALID'], 422),
            '*/v1/billing/subscriptions/I-GONE' => Http::response(['status' => 'CANCELLED']),
        ]);

        $this->assertTrue(app(SubscriptionCanceller::class)->cancelAtProvider($this->gift('paypal', 'I-GONE'), 'x'));
    }

    public function test_a_provider_that_refuses_means_nothing_is_changed(): void
    {
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);
        $gift = $this->gift('gocardless', 'SB9');

        // stop() returns before touching the database (this test has none) or the CRM.
        $this->assertFalse(app(SubscriptionCanceller::class)->stop($gift, 'x'));
        $this->assertSame('active', $gift->status);
    }

    public function test_it_never_throws_when_the_provider_is_not_configured_or_the_id_is_missing(): void
    {
        config(['paypal.live.client_id' => null, 'services.gocardless.token' => '']);

        $canceller = app(SubscriptionCanceller::class);

        $this->assertFalse($canceller->cancelAtProvider($this->gift('paypal', 'I-1'), 'x'));
        $this->assertFalse($canceller->cancelAtProvider($this->gift('gocardless', 'SB1'), 'x'));
        $this->assertFalse($canceller->cancelAtProvider(new Donation(['payment_provider' => 'paypal']), 'x'));
    }

    // ----------------------------------------------- checkout form changes

    public function test_the_fee_box_is_ticked_by_default_on_the_payment_page(): void
    {
        $this->withSession([
            'donation' => ['reference' => 'NF-1', 'donor' => 'J', 'details' => ['first_name' => 'J', 'last_name' => 'D', 'email' => 'j@example.com']],
            DonationCart::SESSION_KEY => [['id' => 'a', 'cause' => 'Zakat', 'amount' => 100, 'qty' => 1, 'frequency' => 'one-off', 'image' => 'x']],
        ])->get(route('donate.payment'))
            ->assertOk()
            ->assertSeeInOrder(['name="cover_fee"', 'data-cover-fee', 'checked'], false)
            ->assertSee('£101.40'); // £100 + 1.4% already in the total
    }

    public function test_the_gift_aid_box_is_large_on_the_checkout_form(): void
    {
        $this->withSession([
            DonationCart::SESSION_KEY => [['id' => 'a', 'cause' => 'Zakat', 'amount' => 100, 'qty' => 1, 'frequency' => 'one-off', 'image' => 'x']],
        ])->get(route('donate.checkout'))
            ->assertOk()
            ->assertSee('name="gift_aid"', false)
            ->assertSee('h-8 w-8', false);
    }
}
