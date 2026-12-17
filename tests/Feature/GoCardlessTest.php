<?php

namespace Tests\Feature;

use App\Mail\DonationReceipt;
use App\Services\GoCardless;
use App\Support\DonationCart;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * GoCardless Direct Debit for the UK's regular gifts. DB-free: GoCardless is
 * faked over HTTP, and the donation-row save is best-effort (it logs and carries
 * on) exactly as in production.
 */
class GoCardlessTest extends TestCase
{
    private const SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gocardless.mode' => 'on',
            'services.gocardless.environment' => 'sandbox',
            'services.gocardless.token' => 'sandbox_test_token',
            'services.gocardless.webhook_secret' => self::SECRET,
            'crm.enabled' => false,
        ]);
    }

    private function basket(array $extra = []): array
    {
        return array_merge([
            ['id' => 'one', 'cause' => 'Zakat', 'amount' => 10, 'qty' => 1, 'frequency' => 'one-off', 'image' => 'x'],
            ['id' => 'm', 'cause' => 'Sadaqah', 'amount' => 5, 'qty' => 1, 'frequency' => 'monthly', 'image' => 'x'],
            ['id' => 'y', 'cause' => 'Water Well', 'amount' => 60, 'qty' => 1, 'frequency' => 'yearly', 'image' => 'x'],
        ], $extra);
    }

    private function sessionData(?array $basket = null, ?array $pending = null): array
    {
        return [
            'donation' => ($pending ? ['pending_gocardless' => $pending] : []) + [
                'reference' => 'NF-DD0000001',
                'donor' => 'Jane Doe',
                'details' => [
                    'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'phone' => '07000',
                    'billing_address' => '1 High St', 'city' => 'London', 'postcode' => 'N1 1AA', 'gift_aid' => false,
                ],
            ],
            DonationCart::SESSION_KEY => $basket ?? $this->basket(),
        ];
    }

    // ---------------------------------------------------------------- offered

    public function test_direct_debit_is_offered_for_uk_regular_gifts_when_switched_on(): void
    {
        $this->withSession($this->sessionData());

        $this->assertTrue(app(GoCardless::class)->offered());
    }

    public function test_it_is_off_by_default_and_needs_a_token(): void
    {
        $this->withSession($this->sessionData());

        config(['services.gocardless.mode' => 'off']);
        $this->assertFalse(app(GoCardless::class)->offered());

        config(['services.gocardless.mode' => 'on', 'services.gocardless.token' => '']);
        $this->assertFalse(app(GoCardless::class)->offered());
    }

    public function test_preview_mode_only_shows_to_a_browser_that_opted_in(): void
    {
        config(['services.gocardless.mode' => 'preview']);

        $this->withSession($this->sessionData());
        $this->assertFalse(app(GoCardless::class)->offered());

        session(['gocardless_preview' => true]);
        $this->assertTrue(app(GoCardless::class)->offered());
    }

    public function test_one_off_baskets_and_daily_gifts_stay_with_paypal(): void
    {
        $this->withSession($this->sessionData([$this->basket()[0]]));
        $this->assertFalse(app(GoCardless::class)->offered(), 'A one-off gift is not a Direct Debit.');

        session([DonationCart::SESSION_KEY => [
            ['id' => 'd', 'cause' => 'Sadaqah', 'amount' => 1, 'qty' => 1, 'frequency' => 'daily', 'image' => 'x'],
        ]]);
        $this->assertFalse(app(GoCardless::class)->offered(), 'GoCardless has no daily schedule.');
    }

    public function test_it_is_not_offered_on_the_canada_site(): void
    {
        $this->withSession($this->sessionData())
            ->get('https://naeemfoundation.ca/donate/payment')
            ->assertOk()
            ->assertDontSee('Set up Direct Debit');
    }

    // ----------------------------------------------------------- the service

    public function test_it_talks_to_the_right_gocardless_environment_with_the_token_and_version(): void
    {
        Http::fake(['*' => Http::response(['subscriptions' => ['id' => 'SB1']], 201)]);

        $gc = app(GoCardless::class);
        $this->assertSame('https://api-sandbox.gocardless.com', $gc->baseUrl());
        config(['services.gocardless.environment' => 'live']);
        $this->assertSame('https://api.gocardless.com', $gc->baseUrl());

        $gc->createSubscription('MD1', 12.5, 'monthly', 'Sadaqah', 'NF-1', 'key-1');

        Http::assertSent(function (HttpRequest $r) {
            return $r->url() === 'https://api.gocardless.com/subscriptions'
                && $r->hasHeader('Authorization', 'Bearer sandbox_test_token')
                && $r->hasHeader('GoCardless-Version', '2015-07-06')
                && $r->hasHeader('Idempotency-Key', 'key-1')
                && $r['subscriptions']['amount'] === 1250
                && $r['subscriptions']['currency'] === 'GBP'
                && $r['subscriptions']['interval_unit'] === 'monthly'
                && $r['subscriptions']['links']['mandate'] === 'MD1'
                && $r['subscriptions']['metadata']['reference'] === 'NF-1';
        });
    }

    public function test_pence_never_drift(): void
    {
        $gc = app(GoCardless::class);

        $this->assertSame(1015, $gc->pence(10.15));
        $this->assertSame(5, $gc->pence(0.05));
        $this->assertSame(6000, $gc->pence(60.0));
    }

    public function test_mandate_set_up_sends_the_donor_to_gocardless_with_their_details_prefilled(): void
    {
        Http::fake([
            '*/billing_requests' => Http::response(['billing_requests' => ['id' => 'BRQ1']], 201),
            '*/billing_request_flows' => Http::response(['billing_request_flows' => ['authorisation_url' => 'https://pay.gocardless.com/flow/X']], 201),
        ]);

        [$id, $url] = app(GoCardless::class)->startMandate(
            $this->sessionData()['donation']['details'], 'NF-DD0000001', 'https://naeemfoundation.co.uk/back', 'https://naeemfoundation.co.uk/exit',
        );

        $this->assertSame('BRQ1', $id);
        $this->assertSame('https://pay.gocardless.com/flow/X', $url);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/billing_request_flows')
            && $r['billing_request_flows']['redirect_uri'] === 'https://naeemfoundation.co.uk/back'
            && $r['billing_request_flows']['links']['billing_request'] === 'BRQ1'
            && $r['billing_request_flows']['prefilled_customer']['email'] === 'jane@example.com'
            && $r['billing_request_flows']['prefilled_customer']['country_code'] === 'GB');
    }

    public function test_an_unfinished_sign_up_has_no_mandate_yet(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['billing_requests' => ['status' => 'pending', 'links' => []]])
            ->push(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD9']]])]);

        $this->assertNull(app(GoCardless::class)->completedMandate('BRQ1'));
        $this->assertSame('MD9', app(GoCardless::class)->completedMandate('BRQ1'));
    }

    public function test_cancelling_a_regular_gift_works(): void
    {
        Http::fake(['*/actions/cancel' => Http::response(['subscriptions' => ['status' => 'cancelled']])]);

        $this->assertTrue(app(GoCardless::class)->cancelSubscription('SB1'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api-sandbox.gocardless.com/subscriptions/SB1/actions/cancel');
    }

    public function test_a_gift_that_is_already_stopped_counts_as_stopped(): void
    {
        Http::fake([
            '*/actions/cancel' => Http::response(['error' => ['errors' => [['reason' => 'x']]]], 422),
            '*/subscriptions/SB1' => Http::response(['subscriptions' => ['status' => 'cancelled']]),
        ]);

        $this->assertTrue(app(GoCardless::class)->cancelSubscription('SB1'));
    }

    public function test_a_failed_cancel_is_reported_as_failed(): void
    {
        Http::fake([
            '*/actions/cancel' => Http::response(['error' => []], 500),
            '*/subscriptions/SB1' => Http::response(['subscriptions' => ['status' => 'active']]),
        ]);

        $this->assertFalse(app(GoCardless::class)->cancelSubscription('SB1'));
    }

    // ----------------------------------------------------------------- webhook

    private function signed(array $body): array
    {
        $raw = json_encode($body);

        return [$raw, ['HTTP_Webhook-Signature' => hash_hmac('sha256', $raw, self::SECRET), 'CONTENT_TYPE' => 'application/json']];
    }

    public function test_webhook_with_a_bad_signature_is_refused(): void
    {
        $this->call('POST', route('gocardless.webhook'), [], [], [], ['HTTP_Webhook-Signature' => 'nope', 'CONTENT_TYPE' => 'application/json'], '{"events":[]}')
            ->assertStatus(498);
    }

    public function test_webhook_with_no_secret_configured_trusts_nobody(): void
    {
        config(['services.gocardless.webhook_secret' => '']);

        $this->call('POST', route('gocardless.webhook'), [], [], [], ['HTTP_Webhook-Signature' => hash_hmac('sha256', '{"events":[]}', ''), 'CONTENT_TYPE' => 'application/json'], '{"events":[]}')
            ->assertStatus(498);
    }

    public function test_webhook_with_the_right_signature_is_accepted(): void
    {
        [$raw, $server] = $this->signed(['events' => [['id' => 'EV1', 'resource_type' => 'mandates', 'action' => 'active', 'links' => ['mandate' => 'MD1']]]]);

        $this->call('POST', route('gocardless.webhook'), [], [], [], $server, $raw)->assertOk()->assertJson(['status' => 'ok']);
    }

    // ----------------------------------------------------------------- pages

    public function test_the_payment_page_shows_direct_debit_instead_of_paypal_for_regular_gifts(): void
    {
        $this->withSession($this->sessionData())
            ->get(route('donate.payment'))
            ->assertOk()
            ->assertSee('Set up Direct Debit')
            ->assertSee(route('donate.gocardless.start'), false)
            ->assertSee('Regular gifts by Direct Debit')
            ->assertDontSee('data-paypal-mode', false);
    }

    public function test_the_payment_page_keeps_paypal_when_direct_debit_is_off(): void
    {
        config(['services.gocardless.mode' => 'off']);

        $this->withSession($this->sessionData())
            ->get(route('donate.payment'))
            ->assertOk()
            ->assertDontSee('Set up Direct Debit');
    }

    public function test_the_preview_link_turns_it_on_for_that_browser_only(): void
    {
        config(['services.gocardless.mode' => 'preview']);

        $this->withSession($this->sessionData())->get(route('donate.payment'))->assertDontSee('Set up Direct Debit');
        $this->get(route('donate.payment', ['gc' => 'preview']))->assertSee('Set up Direct Debit');
    }

    public function test_start_sends_the_donor_to_gocardless(): void
    {
        Http::fake([
            '*/billing_requests' => Http::response(['billing_requests' => ['id' => 'BRQ1']], 201),
            '*/billing_request_flows' => Http::response(['billing_request_flows' => ['authorisation_url' => 'https://pay.gocardless.com/flow/X']], 201),
        ]);

        $this->withSession($this->sessionData())
            ->post(route('donate.gocardless.start'), ['cover_fee' => '1'])
            ->assertRedirect('https://pay.gocardless.com/flow/X')
            ->assertSessionHas('donation.pending_gocardless', ['billing_request' => 'BRQ1', 'cover_fee' => true]);
    }

    public function test_start_is_refused_when_direct_debit_is_off(): void
    {
        config(['services.gocardless.mode' => 'off']);

        $this->withSession($this->sessionData())
            ->post(route('donate.gocardless.start'))
            ->assertRedirect(route('donate.payment'))
            ->assertSessionHasErrors('payment');
    }

    // ------------------------------------------------------- coming back

    private function fakeCompletedFlow(): void
    {
        Http::fake([
            '*/billing_requests/BRQ1' => Http::response(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD1']]]),
            '*/subscriptions' => Http::sequence()
                ->push(['subscriptions' => ['id' => 'SB1', 'status' => 'pending_customer_approval', 'upcoming_payments' => [['charge_date' => '2026-12-22']]]], 201)
                ->push(['subscriptions' => ['id' => 'SB2', 'status' => 'active', 'start_date' => '2026-12-23']], 201),
            '*/payments' => Http::response(['payments' => ['id' => 'PM1']], 201),
        ]);
    }

    public function test_returning_from_gocardless_starts_one_subscription_per_regular_gift_and_one_payment_for_the_one_off(): void
    {
        Mail::fake();
        $this->fakeCompletedFlow();

        $this->withSession($this->sessionData(null, ['billing_request' => 'BRQ1', 'cover_fee' => false]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.thank-you'))
            ->assertSessionHas('donation_completed.gifts', 2)
            ->assertSessionHas('donation_completed.direct_debit', true)
            // 5 monthly + 60 yearly, plus the 10 one-off taken once.
            ->assertSessionHas('donation_completed.recurring_amount', 65.0)
            ->assertSessionHas('donation_completed.one_off', 10.0)
            ->assertSessionHas('donation_completed.mixed_frequencies', true)
            ->assertSessionMissing('donation');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') && $r['subscriptions']['amount'] === 500 && $r['subscriptions']['interval_unit'] === 'monthly');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') && $r['subscriptions']['amount'] === 6000 && $r['subscriptions']['interval_unit'] === 'yearly');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments') && $r['payments']['amount'] === 1000);
        Http::assertSentCount(4); // the sign-up check, 2 subscriptions, 1 payment - and nothing more
        Mail::assertSent(DonationReceipt::class, 2);
        Mail::assertSent(DonationReceipt::class, fn (DonationReceipt $m) => $m->paymentMethod === 'Direct Debit' && $m->hasTo('jane@example.com'));
    }

    public function test_the_fee_is_added_when_the_donor_covers_it(): void
    {
        Mail::fake();
        $this->fakeCompletedFlow();

        $this->withSession($this->sessionData([$this->basket()[1]], ['billing_request' => 'BRQ1', 'cover_fee' => true]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.thank-you'));

        // £5 + 1.4% = £5.07
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') && $r['subscriptions']['amount'] === 507);
    }

    public function test_an_unfinished_bank_form_takes_nothing_and_returns_to_payment(): void
    {
        Http::fake(['*' => Http::response(['billing_requests' => ['status' => 'pending', 'links' => []]])]);

        $this->withSession($this->sessionData(null, ['billing_request' => 'BRQ1', 'cover_fee' => false]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.payment'))
            ->assertSessionHasErrors('payment');

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') || str_ends_with($r->url(), '/payments'));
    }

    public function test_if_no_subscription_can_be_created_the_donor_is_told_and_the_basket_is_kept(): void
    {
        Http::fake([
            '*/billing_requests/BRQ1' => Http::response(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD1']]]),
            '*/subscriptions' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->withSession($this->sessionData(null, ['billing_request' => 'BRQ1', 'cover_fee' => false]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.payment'))
            ->assertSessionHasErrors('payment')
            ->assertSessionHas('donation');

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments'));
    }

    public function test_coming_back_with_no_session_goes_to_the_basket(): void
    {
        $this->get(route('donate.gocardless.return'))->assertRedirect(route('donate.checkout'));
    }

    public function test_the_uk_receipt_links_to_my_account_but_the_canada_one_does_not(): void
    {
        $items = [['cause' => 'Zakat', 'amount' => 10, 'qty' => 1, 'frequency' => 'monthly']];
        $receipt = fn () => (new DonationReceipt('NF-1', 'Jane', $items, 10.0, 0.0, 10.0, false))->render();

        $this->get('/');
        $uk = $receipt();
        $this->assertStringContainsString('Track your donation', $uk);
        $this->assertStringContainsString('href="https://naeemfoundation.co.uk/my-account/login"', $uk);

        $this->get('https://naeemfoundation.ca/');
        $this->assertStringNotContainsString('Track your donation', $receipt());
    }
}
