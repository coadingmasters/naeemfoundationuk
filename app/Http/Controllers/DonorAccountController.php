<?php

namespace App\Http\Controllers;

use App\Mail\DonorLoginLink;
use App\Models\Donation;
use App\Models\Order;
use App\Services\CrmDonations;
use App\Services\GoCardless;
use App\Services\PayPal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * "My Account" for donors. There are no passwords: the donor types the email
 * they gave when donating, we email a single-use link, and following it opens
 * their account for this browser session. They can see their gifts and stop a
 * monthly (or other regular) gift themselves.
 */
class DonorAccountController extends Controller
{
    private const MINUTES = 30;

    public function __construct()
    {
        // Only the sites that switch it on (UK first) have the page at all.
        abort_unless(region('donor_account', false), 404);
    }

    public function showLogin(Request $request)
    {
        if ($request->session()->has('donor_email')) {
            return redirect()->route('account.index');
        }

        return view('account.login');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190']]);
        $email = Str::lower(trim($data['email']));

        // At most 3 emails an hour to the same address (stops mail-bombing someone).
        $key = 'donor-link:'.sha1($email);

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 3600);

            // Always send: someone with no gifts yet still gets in and sees an empty account,
            // instead of waiting for an email that never comes.
            $token = Str::random(48);
            Cache::put('donor-login:'.hash('sha256', $token), $email, now()->addMinutes(self::MINUTES));

            try {
                Mail::to($email)->send(new DonorLoginLink(route('account.verify', $token), self::MINUTES));
            } catch (Throwable $e) {
                Log::error('Donor sign-in email failed', ['error' => $e->getMessage()]);

                return back()->withInput()->withErrors(['email' => 'Sorry, we could not send the email just now. Please try again in a few minutes.']);
            }
        } else {
            return back()->withInput()->withErrors(['email' => 'We have already sent you several links. Please check your inbox and junk folder, or try again in an hour.']);
        }

        return back()->with('sent', $email);
    }

    /** The link in the email. Works once. */
    public function verify(Request $request, string $token): RedirectResponse
    {
        $email = Cache::pull('donor-login:'.hash('sha256', $token));

        if (! $email) {
            return redirect()->route('account.login')
                ->withErrors(['email' => 'That sign-in link has expired or was already used. Please request a new one.']);
        }

        $request->session()->regenerate();
        $request->session()->put('donor_email', $email);

        return redirect()->route('account.index');
    }

    public function index(Request $request)
    {
        $email = $this->email($request);

        if (! $email) {
            return redirect()->route('account.login');
        }

        $donations = $this->mine($email)
            ->whereIn('status', ['paid', 'active', 'cancelled'])
            ->latest('id')
            ->get();

        // A regular gift = one that has a PayPal subscription behind it.
        $regular = $donations->filter(fn ($d) => $d->subscription_id);
        $active = $regular->filter(fn ($d) => $d->status === 'active');
        $others = $donations->reject(fn ($d) => $d->subscription_id);

        return view('account.index', [
            'email' => $email,
            'name' => trim((string) (optional($donations->first())->first_name ?: '')),
            'active' => $active,
            'ended' => $regular->reject(fn ($d) => $d->status === 'active'),
            'others' => $others,
            'orders' => $this->myOrders($email)->latest('id')->get(),
        ]);
    }

    public function cancel(Request $request, string $reference): RedirectResponse
    {
        $email = $this->email($request);

        if (! $email) {
            return redirect()->route('account.login');
        }

        // Only the donor's own gift, matched by the email they signed in with.
        $donation = $this->mine($email)
            ->where('reference', $reference)
            ->whereNotNull('subscription_id')
            ->first();

        abort_unless($donation, 404);

        if ($donation->status !== 'active') {
            return back()->with('error', 'This regular gift has already ended.');
        }

        $ok = $donation->payment_provider === 'gocardless'
            ? app(GoCardless::class)->cancelSubscription($donation->subscription_id)
            : app(PayPal::class)->cancelSubscription($donation->subscription_id, 'Cancelled by the donor.');

        if (! $ok) {
            return back()->with('error', 'Sorry, we could not stop this gift right now. Please try again, or contact us and we will do it for you.');
        }

        $donation->update(['subscription_status' => 'CANCELLED', 'status' => 'cancelled']);
        app(CrmDonations::class)->reportSubscriptionEnded($donation->fresh());

        return back()->with('success', 'Your regular gift has been stopped. No more payments will be taken. JazakAllahu khairan for your support.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('donor_email');
        $request->session()->regenerateToken();

        return redirect()->route('account.login');
    }

    /** This donor's gifts on this site (matched by email, case-insensitive). */
    private function mine(string $email)
    {
        return Donation::where('region', region('code'))->whereRaw('LOWER(email) = ?', [$email]);
    }

    /** This customer's shop orders on this site (matched by email, case-insensitive). */
    private function myOrders(string $email)
    {
        return Order::where('region', region('code'))->whereRaw('LOWER(email) = ?', [$email]);
    }

    private function email(Request $request): ?string
    {
        $email = $request->session()->get('donor_email');

        return is_string($email) && $email !== '' ? $email : null;
    }
}
