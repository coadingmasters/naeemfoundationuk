<?php

namespace Tests\Feature;

use App\Mail\DonorLoginLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Donor "My Account" (UK first): sign in by emailed single-use link, no password.
 * DB-free: only the sign-in gate is exercised here.
 */
class DonorAccountTest extends TestCase
{
    public function test_login_page_shows_on_the_uk_site_with_header_and_footer_links(): void
    {
        $this->get(route('account.login'))
            ->assertOk()
            ->assertSee('Email me a sign-in link');

        $this->get('/')->assertSee(route('account.login'), false);
    }

    public function test_any_valid_email_gets_a_sign_in_link(): void
    {
        Mail::fake();

        $this->post(route('account.send'), ['email' => 'Brand.New@Example.com'])
            ->assertSessionHas('sent', 'brand.new@example.com');

        Mail::assertSent(DonorLoginLink::class, fn ($m) => $m->hasTo('brand.new@example.com'));
    }

    public function test_a_bad_email_is_rejected(): void
    {
        Mail::fake();

        $this->post(route('account.send'), ['email' => 'nope'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }

    public function test_account_page_needs_signing_in(): void
    {
        $this->get(route('account.index'))->assertRedirect(route('account.login'));
        $this->post(route('account.cancel', 'NF-ANY'))->assertRedirect(route('account.login'));
    }

    public function test_a_valid_link_signs_in_once_only(): void
    {
        Cache::put('donor-login:'.hash('sha256', 'good-token'), 'jane@example.com', now()->addMinutes(30));

        $this->get(route('account.verify', 'good-token'))
            ->assertRedirect(route('account.index'))
            ->assertSessionHas('donor_email', 'jane@example.com');

        // Same link again (new browser session) is refused.
        $this->flushSession();
        $this->get(route('account.verify', 'good-token'))
            ->assertRedirect(route('account.login'))
            ->assertSessionMissing('donor_email');
    }

    public function test_a_wrong_link_is_refused(): void
    {
        $this->get(route('account.verify', 'nope'))
            ->assertRedirect(route('account.login'))
            ->assertSessionHasErrors('email');
    }

    public function test_signing_out_forgets_the_donor(): void
    {
        $this->withSession(['donor_email' => 'jane@example.com'])
            ->post(route('account.logout'))
            ->assertRedirect(route('account.login'))
            ->assertSessionMissing('donor_email');
    }

    public function test_canada_site_has_no_account_page_yet(): void
    {
        config(['countries.hosts' => ['ca.test' => 'CA']]);

        $this->get('http://ca.test/my-account/login')->assertNotFound();
    }
}
