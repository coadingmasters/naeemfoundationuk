<?php

namespace Tests\Feature;

use App\Services\PayPal;
use App\Support\DonationCart;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Paying a one-off donation: the order that is captured must be one this donation made.
 * Several pay buttons (Apple Pay, Google Pay, PayPal, card) each create an order, so more than
 * one order can exist in a session. DB-free: PayPal is mocked and the row save is best-effort.
 */
class DonationCaptureTest extends TestCase
{
    private function sessionFor(array $extra = []): array
    {
        return [
            'donation' => $extra + [
                'reference' => 'NF-CAP00001',
                'donor' => 'Jane Doe',
                'details' => ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'gift_aid' => false],
            ],
            DonationCart::SESSION_KEY => [['id' => 'a', 'cause' => 'Zakat', 'amount' => 10, 'qty' => 1, 'frequency' => 'one-off', 'image' => 'x']],
        ];
    }

    private function asked(string $id, float $total, bool $fee = false): array
    {
        return ['order_id' => $id, 'cover_fee' => $fee, 'total' => $total, 'currency' => 'GBP'];
    }

    private function paypalCaptures(string $id, float $amount): void
    {
        $this->mock(PayPal::class, function (MockInterface $m) use ($id, $amount) {
            $m->shouldReceive('captureOrder')->once()->with($id)->andReturn(['status' => 'COMPLETED', 'capture_id' => 'CAP1', 'amount' => number_format($amount, 2, '.', ''), 'currency' => 'GBP', 'payer_email' => null]);
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.record.enabled' => false]);
        Mail::fake();
    }

    public function test_an_earlier_order_of_the_same_session_can_still_be_paid(): void
    {
        $this->paypalCaptures('ORDER-A', 10.00);

        $this->withSession($this->sessionFor([
            'pending_payment' => $this->asked('ORDER-B', 10.14, true),
            'orders' => ['ORDER-A' => $this->asked('ORDER-A', 10.00), 'ORDER-B' => $this->asked('ORDER-B', 10.14, true)],
        ]))
            ->postJson(route('paypal.donation.capture'), ['order_id' => 'ORDER-A'])
            ->assertOk()
            ->assertJsonStructure(['redirect']);
    }

    public function test_an_order_the_session_lost_is_accepted_when_paypal_says_it_is_this_donations(): void
    {
        $this->mock(PayPal::class, function (MockInterface $m) {
            $m->shouldReceive('getOrder')->with('ORDER-X')->andReturn([
                'status' => 'APPROVED',
                'purchase_units' => [['custom_id' => 'NF-CAP00001', 'amount' => ['currency_code' => 'GBP', 'value' => '10.14']]],
            ]);
            $m->shouldReceive('captureOrder')->once()->with('ORDER-X')->andReturn(['status' => 'COMPLETED', 'capture_id' => 'CAP1', 'amount' => '10.14', 'currency' => 'GBP', 'payer_email' => null]);
        });

        $this->withSession($this->sessionFor(['pending_payment' => $this->asked('ORDER-OTHER', 10.00)]))
            ->postJson(route('paypal.donation.capture'), ['order_id' => 'ORDER-X'])
            ->assertOk();
    }

    public function test_someone_elses_order_is_refused(): void
    {
        $this->mock(PayPal::class, function (MockInterface $m) {
            $m->shouldReceive('getOrder')->with('ORDER-Y')->andReturn([
                'status' => 'APPROVED',
                'purchase_units' => [['custom_id' => 'NF-SOMEONE-ELSE', 'amount' => ['currency_code' => 'GBP', 'value' => '10.00']]],
            ]);
            $m->shouldReceive('captureOrder')->never();
        });

        $this->withSession($this->sessionFor(['pending_payment' => $this->asked('ORDER-OTHER', 10.00)]))
            ->postJson(route('paypal.donation.capture'), ['order_id' => 'ORDER-Y'])
            ->assertStatus(422)
            ->assertJson(['error' => 'This payment could not be verified.']);
    }

    public function test_an_order_with_the_wrong_amount_is_refused(): void
    {
        $this->mock(PayPal::class, function (MockInterface $m) {
            $m->shouldReceive('getOrder')->with('ORDER-Z')->andReturn([
                'status' => 'APPROVED',
                'purchase_units' => [['custom_id' => 'NF-CAP00001', 'amount' => ['currency_code' => 'GBP', 'value' => '1.00']]],
            ]);
            $m->shouldReceive('captureOrder')->never();
        });

        $this->withSession($this->sessionFor())
            ->postJson(route('paypal.donation.capture'), ['order_id' => 'ORDER-Z'])
            ->assertStatus(422);
    }

    public function test_the_thank_you_page_takes_the_donor_back_to_the_homepage(): void
    {
        $this->withSession(['donation_completed' => ['reference' => 'NF-DONE0001', 'total' => 5.0]])
            ->get(route('donate.thank-you'))
            ->assertOk()
            ->assertSee('Back to homepage')
            ->assertSee('data-home-countdown', false)
            ->assertSee('Stay on this page');
    }

    public function test_no_automatic_return_when_a_regular_gift_needs_attention(): void
    {
        $this->withSession(['donation_completed' => ['reference' => 'NF-DONE0002', 'total' => 5.0, 'incomplete' => 1]])
            ->get(route('donate.thank-you'))
            ->assertOk()
            ->assertSee('Back to homepage')
            ->assertDontSee('data-home-countdown', false);
    }
}
