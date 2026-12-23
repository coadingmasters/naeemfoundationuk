<?php

namespace Tests\Feature;

use App\Mail\DonationReceipt;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\GoCardless;
use App\Services\PayPal;
use App\Support\DonationCart;
use App\Support\Seasons;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Ramadan / Dhul Hijjah: admin-set dates, and daily gifts that are collected on the right
 * nights and then stop. DB-free: settings are preloaded and GoCardless is faked.
 */
class SeasonScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SiteSetting::preload([]);
        // Config defaults: Ramadan 8 Mar 2027 (30 nights), Dhul Hijjah 5 Jun 2027 (10 nights).
        Carbon::setTestNow('2027-03-01 10:00:00');
        config([
            'services.gocardless.mode' => 'on',
            'services.gocardless.token' => 'gc_token',
            'crm.enabled' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        SiteSetting::flush();

        parent::tearDown();
    }

    private function ymd(array $dates): array
    {
        return array_map(fn (Carbon $d) => $d->toDateString(), $dates);
    }

    // ------------------------------------------------------------ the dates

    public function test_ramadan_durations_come_from_the_start_date(): void
    {
        $this->assertCount(30, Seasons::dates('ramadan', '30'));
        $this->assertSame('2027-03-08', Seasons::dates('ramadan', '30')[0]->toDateString());
        $this->assertSame('2027-04-06', Seasons::window('ramadan')['ends']->toDateString());

        $last10 = $this->ymd(Seasons::dates('ramadan', 'last10'));
        $this->assertCount(10, $last10);
        $this->assertSame(['2027-03-28', '2027-04-06'], [$last10[0], $last10[9]]);

        // Nights 21, 23, 25, 27, 29.
        $this->assertSame(['2027-03-28', '2027-03-30', '2027-04-01', '2027-04-03', '2027-04-05'], $this->ymd(Seasons::dates('ramadan', 'odd')));
    }

    public function test_the_admin_can_move_the_dates(): void
    {
        SiteSetting::preload(['ramadan_starts_at' => '2027-02-08', 'ramadan_nights' => '29', 'dhul_hajj_starts_at' => '2027-05-07', 'dhul_hajj_nights' => '10']);

        $this->assertSame('2027-03-08', Seasons::window('ramadan')['ends']->toDateString(), '29 nights from 8 Feb');
        $this->assertSame('2027-02-28', Seasons::dates('ramadan', 'odd')[0]->toDateString());
        $this->assertSame('2027-03-08', Seasons::dates('ramadan', 'odd')[4]->toDateString(), 'The 29th night is the last night.');
        $this->assertSame('2027-05-16', Seasons::window('dhul-hajj')['ends']->toDateString());
    }

    public function test_remaining_nights_start_today_and_the_season_can_be_over(): void
    {
        Carbon::setTestNow('2027-03-20');
        $remaining = $this->ymd(Seasons::dates('ramadan', 'remaining'));
        $this->assertSame('2027-03-20', $remaining[0]);
        $this->assertSame('2027-04-06', end($remaining));
        $this->assertTrue(Seasons::usable('ramadan:remaining'));

        Carbon::setTestNow('2027-04-10');
        $this->assertSame([], Seasons::dates('ramadan', 'remaining'));
        $this->assertFalse(Seasons::usable('ramadan:remaining'), 'Nothing is taken once the season has finished.');
        $this->assertFalse(Seasons::usable('ramadan:odd'));
    }

    public function test_only_known_schedules_are_accepted(): void
    {
        $this->assertNull(Seasons::parseSchedule('ramadan:nonsense'));
        $this->assertNull(Seasons::parseSchedule('eid:odd'));
        $this->assertNull(Seasons::parseSchedule('ramadan'));
        $this->assertSame(['dhul-hajj', '10'], Seasons::parseSchedule('dhul-hajj:10'));
    }

    public function test_payments_skip_weekends_and_early_nights_are_collected_with_the_first(): void
    {
        $dates = Seasons::dates('ramadan', 'odd'); // Sun 28 Mar, Tue 30 Mar, Thu 1 Apr, Sat 3 Apr, Mon 5 Apr

        $plan = Seasons::instalments($dates, 1000, Carbon::parse('2027-03-29'));

        $this->assertSame([
            ['date' => '2027-03-30', 'pence' => 2000], // Sunday night -> Easter Monday (bank holiday) -> Tuesday, with Tuesday's night
            ['date' => '2027-04-01', 'pence' => 1000],
            ['date' => '2027-04-05', 'pence' => 2000], // Saturday night + Monday night
        ], $plan);
        $this->assertSame(5000, array_sum(array_column($plan, 'pence')), 'Every night is still collected.');

        // Signing up late: nights already gone land on the first possible day.
        $late = Seasons::instalments($dates, 1000, Carbon::parse('2027-04-02'));
        $this->assertSame(['2027-04-02', '2027-04-05'], array_column($late, 'date'));
        $this->assertSame([3000, 2000], array_column($late, 'pence'));
    }

    // ------------------------------------------------------------ the basket

    private function dailyBasket(string $schedule = 'ramadan:odd'): array
    {
        return [['id' => 'r', 'cause' => 'Zakat (Ramadan Daily Giving)', 'amount' => 10, 'qty' => 1, 'frequency' => 'daily', 'schedule' => $schedule, 'image' => 'x']];
    }

    private function sessionFor(array $basket, array $extra = []): array
    {
        return [
            'donation' => $extra + [
                'reference' => 'NF-RAM000001',
                'donor' => 'Jane Doe',
                'details' => ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'phone' => '07000', 'billing_address' => '1 High St', 'city' => 'London', 'postcode' => 'N1 1AA', 'gift_aid' => false],
            ],
            DonationCart::SESSION_KEY => $basket,
        ];
    }

    public function test_the_schedule_is_kept_only_for_valid_daily_gifts(): void
    {
        $this->post(route('donate.add'), ['cause' => 'Zakat', 'amount' => 10, 'frequency' => 'daily', 'schedule' => 'ramadan:odd']);
        $this->assertSame('ramadan:odd', DonationCart::items()[0]['schedule']);

        DonationCart::clear();
        $this->post(route('donate.add'), ['cause' => 'Zakat', 'amount' => 10, 'frequency' => 'one-off', 'schedule' => 'ramadan:odd']);
        $this->assertArrayNotHasKey('schedule', DonationCart::items()[0]);

        DonationCart::clear();
        $this->post(route('donate.add'), ['cause' => 'Zakat', 'amount' => 10, 'frequency' => 'daily', 'schedule' => 'ramadan:forever']);
        $this->assertArrayNotHasKey('schedule', DonationCart::items()[0]);
    }

    public function test_direct_debit_is_offered_for_scheduled_daily_gifts_only(): void
    {
        $this->withSession($this->sessionFor($this->dailyBasket()));
        $this->assertTrue(app(GoCardless::class)->offered());

        session([DonationCart::SESSION_KEY => $this->dailyBasket('')]);
        $this->assertFalse(app(GoCardless::class)->offered(), 'A daily gift with no dates stays with PayPal.');

        Carbon::setTestNow('2027-04-10');
        session([DonationCart::SESSION_KEY => $this->dailyBasket('ramadan:odd')]);
        $this->assertFalse(app(GoCardless::class)->offered(), 'Once the nights are over nothing can be set up.');
    }

    public function test_the_payment_page_describes_the_nights(): void
    {
        $this->withSession($this->sessionFor($this->dailyBasket()))
            ->get(route('donate.payment'))
            ->assertOk()
            ->assertSee('Set up Direct Debit')
            ->assertSee('a night')
            ->assertSee('5 nights (Ramadan odd nights): 28 Mar to 5 Apr 2027, then it stops by itself');
    }

    // ------------------------------------------------------ coming back from the bank

    public function test_returning_from_the_bank_creates_one_dated_schedule_and_nothing_after_the_last_night(): void
    {
        Mail::fake();
        Http::fake([
            '*/billing_requests/BRQ1' => Http::response(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD1']]]),
            '*/mandates/MD1' => Http::response(['mandates' => ['next_possible_charge_date' => '2027-03-04']]),
            '*/instalment_schedules/create_with_dates' => Http::response(['instalment_schedules' => ['id' => 'IS1', 'status' => 'pending']], 201),
        ]);

        $this->withSession($this->sessionFor($this->dailyBasket(), ['pending_gocardless' => ['billing_request' => 'BRQ1', 'cover_fee' => false]]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.thank-you'))
            ->assertSessionHas('donation_completed.total', 50.0)
            ->assertSessionHas('donation_completed.gifts', 1);

        Http::assertSent(function (HttpRequest $r) {
            if (! str_ends_with($r->url(), '/instalment_schedules/create_with_dates')) {
                return false;
            }

            $s = $r['instalment_schedules'];

            return $s['total_amount'] === 5000
                && $s['currency'] === 'GBP'
                && $s['links']['mandate'] === 'MD1'
                && array_column($s['instalments'], 'charge_date') === ['2027-03-30', '2027-04-01', '2027-04-05']
                && array_column($s['instalments'], 'amount') === [2000, 1000, 2000];
        });
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions'));

        Mail::assertSent(DonationReceipt::class, function (DonationReceipt $m) {
            return $m->total === 50.0
                && str_contains($m->items[0]['schedule_note'] ?? '', '5 nights (Ramadan odd nights)')
                && str_contains($m->render(), 'nothing is taken after the last night');
        });
    }

    public function test_bank_holidays_are_skipped_like_weekends(): void
    {
        // Fri 1 Jan 2027 is a bank holiday; Sat/Sun follow, so Thu 31 Dec is the last day before Mon 4 Jan.
        $dates = [Carbon::parse('2026-12-31'), Carbon::parse('2027-01-01'), Carbon::parse('2027-01-02'), Carbon::parse('2027-01-04')];

        $plan = Seasons::instalments($dates, 100, Carbon::parse('2026-12-30'));

        $this->assertSame([['date' => '2026-12-31', 'pence' => 100], ['date' => '2027-01-04', 'pence' => 300]], $plan);
    }

    public function test_the_plan_note_says_what_is_really_collected_and_when(): void
    {
        $plan = [['date' => '2026-12-30', 'pence' => 1010], ['date' => '2026-12-31', 'pence' => 101], ['date' => '2027-01-19', 'pence' => 101]];
        $note = Seasons::paymentPlanNote($plan, 101);

        $this->assertStringContainsString('3 payments, one on each working day', $note);
        $this->assertStringContainsString('£10.10 on 30 Dec', $note);
        $this->assertStringContainsString('Last payment 19 Jan 2027', $note);
    }

    public function test_the_fee_is_added_to_every_night(): void
    {
        Mail::fake();
        Http::fake([
            '*/billing_requests/BRQ1' => Http::response(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD1']]]),
            '*/mandates/MD1' => Http::response(['mandates' => ['next_possible_charge_date' => '2027-03-04']]),
            '*/instalment_schedules/create_with_dates' => Http::response(['instalment_schedules' => ['id' => 'IS1']], 201),
        ]);

        $this->withSession($this->sessionFor($this->dailyBasket('dhul-hajj:10'), ['pending_gocardless' => ['billing_request' => 'BRQ1', 'cover_fee' => true]]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.thank-you'));

        // £10 + 1.4% = £10.14 a night, for the 10 nights (weekend nights merged into Mondays).
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create_with_dates') && $r['instalment_schedules']['total_amount'] === 10140);
    }

    public function test_when_the_dates_are_over_nothing_is_set_up(): void
    {
        Carbon::setTestNow('2027-06-30');
        Http::fake([
            '*/billing_requests/BRQ1' => Http::response(['billing_requests' => ['status' => 'fulfilled', 'links' => ['mandate_request_mandate' => 'MD1']]]),
            '*/mandates/MD1' => Http::response(['mandates' => ['next_possible_charge_date' => '2027-07-02']]),
        ]);

        $this->withSession($this->sessionFor($this->dailyBasket('dhul-hajj:10'), ['pending_gocardless' => ['billing_request' => 'BRQ1', 'cover_fee' => false]]))
            ->get(route('donate.gocardless.return'))
            ->assertRedirect(route('donate.payment'))
            ->assertSessionHasErrors('payment');

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'instalment_schedules'));
    }

    // ------------------------------------------------------------ cancelling

    public function test_a_dated_schedule_is_cancelled_at_gocardless_by_its_own_id(): void
    {
        config(['services.gocardless.environment' => 'live']);
        Http::fake(['*' => Http::response(['instalment_schedules' => ['status' => 'cancelled']])]);

        $this->assertTrue(app(GoCardless::class)->cancelSubscription('IS123'));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.gocardless.com/instalment_schedules/IS123/actions/cancel');
    }

    // ------------------------------------------------------------ the admin page

    public function test_the_admin_page_shows_the_worked_out_dates(): void
    {
        $admin = new User;
        $admin->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'a@example.com', 'is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('admin.seasons.edit'))
            ->assertOk()
            ->assertSee('Ramadan &amp; Dhul Hijjah dates', false)
            ->assertSee('Night 27')
            ->assertSee('Sun 28 Mar 2027')
            ->assertSee('Last 10 nights start')
            ->assertSee('Remaining nights from today');
    }

    // ------------------------------------------------- PayPal (US / Canada, or UK if Direct Debit is off)

    public function test_a_paypal_daily_gift_starts_on_the_first_night_and_stops_after_the_last(): void
    {
        config(['services.gocardless.mode' => 'off']);
        $this->mock(PayPal::class)
            ->shouldReceive('ensureRecurringPlan')
            // Ramadan 8 Mar - 6 Apr 2027: 30 billings, nothing after.
            ->once()->with(10.0, 'GBP', 'DAY', 0.0, 30)->andReturn('P-RAMADAN');

        $this->withSession($this->sessionFor($this->dailyBasket('ramadan:30')))
            ->postJson(route('paypal.subscription.plan'))
            ->assertOk()
            ->assertJson(['plan_id' => 'P-RAMADAN', 'start_time' => '2027-03-08T06:00:00Z']);
    }

    public function test_a_paypal_daily_gift_made_mid_season_starts_now_and_covers_only_what_is_left(): void
    {
        config(['services.gocardless.mode' => 'off']);
        Carbon::setTestNow('2027-03-30 09:00:00');
        $this->mock(PayPal::class)
            ->shouldReceive('ensureRecurringPlan')
            // 30 Mar to 5 Apr (the last odd night) = 7 billings.
            ->once()->with(10.0, 'GBP', 'DAY', 0.0, 7)->andReturn('P-ODD');

        $response = $this->withSession($this->sessionFor($this->dailyBasket('ramadan:odd')))->postJson(route('paypal.subscription.plan'));

        $response->assertOk()->assertJson(['plan_id' => 'P-ODD']);
        $this->assertNull($response->json('start_time'), 'Already under way: start straight away.');
    }

    public function test_paypal_refuses_a_daily_gift_once_the_season_is_over(): void
    {
        Carbon::setTestNow('2027-04-10');
        $this->mock(PayPal::class)->shouldNotReceive('ensureRecurringPlan');

        $this->withSession($this->sessionFor($this->dailyBasket('ramadan:30')))
            ->postJson(route('paypal.subscription.plan'))
            ->assertStatus(422);
    }

    public function test_a_daily_gift_with_no_season_is_unchanged(): void
    {
        $this->mock(PayPal::class)
            ->shouldReceive('ensureRecurringPlan')->once()->with(10.0, 'GBP', 'DAY', 0.0, 0)->andReturn('P-DAILY');

        $this->withSession($this->sessionFor($this->dailyBasket('')))
            ->postJson(route('paypal.subscription.plan'))
            ->assertOk()
            ->assertJson(['plan_id' => 'P-DAILY']);
    }
}
