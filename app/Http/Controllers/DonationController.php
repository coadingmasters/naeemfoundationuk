<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Services\GoCardless;
use App\Support\Country;
use App\Support\DonationCart;
use App\Support\ProductCart;
use App\Support\Seasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class DonationController extends Controller
{
    /** Optional extras offered on the checkout page. */
    public const ADDONS = [
        ['cause' => 'Clothes for an Orphan', 'amount' => 5],
        ['cause' => 'Three Meals for an Orphan', 'amount' => 5],
        ['cause' => 'Books for an Orphan', 'amount' => 5],
        ['cause' => 'Stationery for an Orphan', 'amount' => 5],
        ['cause' => 'Help Buy School Shoes for an Orphan', 'amount' => 5],
        ['cause' => 'School Bag for an Orphan', 'amount' => 5],
        ['cause' => 'Winter Blanket for a Widow or an Orphan', 'amount' => 10],
        ['cause' => 'Eid Gift for a Child or a Widow', 'amount' => 10],
        ['cause' => 'Support a Widow', 'amount' => 5],
        ['cause' => 'Food Bag for a Family in Need', 'amount' => 20],
        ['cause' => 'Sadaqah', 'amount' => 5],
        ['cause' => 'Lillah', 'amount' => 5],
    ];

    /**
     * Add a donation line to the basket.
     *
     * AJAX callers get the refreshed basket back so the header mini-cart can
     * update in place; everyone else is redirected to checkout as before.
     */
    public function add(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'cause' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'frequency' => ['nullable', 'in:one-off,daily,weekly,monthly,yearly'],
            'currency' => ['nullable', 'string', 'max:8'],
            'image' => ['nullable', 'string', 'max:255'],
            // Set when donating from an orphan's profile — tags the line so admins
            // can see which child received the money.
            'orphan_id' => ['nullable', 'integer'],
            // The page's own cause when the donor also picks a giving type (Sadaqah, Zakat…).
            'campaign' => ['nullable', 'string', 'max:120'],
            // Ramadan / Dhul Hijjah daily gifts: "ramadan:odd", "dhul-hajj:10"... (dates are worked out on the server).
            'schedule' => ['nullable', 'string', 'max:40'],
        ]);

        $frequency = $data['frequency'] ?? 'one-off';
        $schedule = $frequency === 'daily' && Seasons::parseSchedule($data['schedule'] ?? null) ? $data['schedule'] : null;

        DonationCart::add(array_filter([
            'cause' => $data['cause'],
            'amount' => round((float) $data['amount'], 2),
            'qty' => 1,
            'frequency' => $frequency,
            'schedule' => $schedule,
            'image' => $data['image'] ?? 'images/changinslives1.jpg',
            'orphan_id' => $data['orphan_id'] ?? null,
            'campaign' => $data['campaign'] ?? null,
        ], fn ($v) => $v !== null));

        // "Keep in touch" consent from the donation wizard is donor-level, so it
        // is kept in the session (separate from the basket) until the donation is
        // saved at checkout. Only overwrite when the wizard actually sent it.
        if ($request->hasAny(['contact_email', 'contact_phone', 'contact_sms'])) {
            session(['donation_consent' => [
                'email' => $request->boolean('contact_email'),
                'phone' => $request->boolean('contact_phone'),
                'sms' => $request->boolean('contact_sms'),
            ]]);
        }

        if ($request->expectsJson()) {
            return $this->cartJson($data['cause'].' added to your basket.');
        }

        // Add-ons on the payment page ask to return there; everyone else goes to checkout.
        $toPayment = $request->input('redirect') === 'payment';
        $target = $toPayment ? 'donate.payment' : 'donate.checkout';

        return redirect()
            ->route($target)
            ->with('success', $data['cause'].' added to your contribution.')
            // Re-open the add-ons popup so the donor can keep adding.
            ->with('addons_open', $toPayment);
    }

    public function remove(Request $request, string $id): RedirectResponse|JsonResponse
    {
        DonationCart::remove($id);

        if ($request->expectsJson()) {
            return $this->cartJson('Item removed from your basket.');
        }

        return redirect()->route('donate.checkout');
    }

    /** Increase / decrease a basket line. Dropping below 1 removes the line. */
    public function quantity(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:0', 'max:'.DonationCart::MAX_QTY],
        ]);

        DonationCart::setQty($id, (int) $data['qty']);

        if ($request->expectsJson()) {
            return $this->cartJson('Basket updated.');
        }

        return redirect()->route('donate.checkout');
    }

    /** The basket state the header mini-cart needs after every change. */
    private function cartJson(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'count' => DonationCart::count() + ProductCart::count(),
            'product_count' => ProductCart::count(),
            'subtotal' => DonationCart::subtotal(),
            'html' => view('partials.cart-body')->render(),
        ]);
    }

    /** The "Complete Contribution" page. */
    public function checkout()
    {
        return view('donate.checkout', [
            'items' => DonationCart::items(),
            'subtotal' => DonationCart::subtotal(),
            // Pre-fill the form if the donor has already entered details this session.
            'details' => session('donation.details', []),
        ]);
    }

    /** Validate donor details, persist the donation, then continue to payment. */
    public function store(Request $request): RedirectResponse
    {
        if (DonationCart::isEmpty()) {
            return redirect()
                ->route('donate.checkout')
                ->withErrors(['cart' => 'Your contribution is empty. Please add a donation first.']);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'billing_address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:120'],
            'postcode' => ['required', 'string', 'max:20'],
            'gift_aid' => ['nullable', 'boolean'],
            'on_behalf_of_organisation' => ['nullable', 'boolean'],
            // Required only when donating on behalf of an organisation.
            'organisation_name' => ['nullable', 'required_if:on_behalf_of_organisation,1', 'string', 'max:255'],
        ]);

        $onBehalf = $request->boolean('on_behalf_of_organisation');

        // Reuse the reference if the donor stepped back to edit their basket,
        // so we update the pending donation rather than creating duplicates.
        $reference = session('donation.reference') ?? 'NF-'.strtoupper(Str::random(10));

        $payload = [
            'reference' => $reference,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'billing_address' => $data['billing_address'],
            'city' => $data['city'],
            'postcode' => $data['postcode'],
            'gift_aid' => $request->boolean('gift_aid'),
            // "Keep in touch" consent gathered on the donation wizard (may be null).
            'contact_consent' => session('donation_consent'),
            'on_behalf_of_organisation' => $onBehalf,
            'organisation_name' => $onBehalf ? $data['organisation_name'] : null,
            // The transaction fee is decided on the payment step, so start without it.
            'cover_fee' => false,
            'frequency' => DonationCart::frequency(),
            'items' => DonationCart::items(),
            'currency' => Country::get('currency', 'GBP'),
            // The domain's region (not the shared content region), so each
            // country's donations can be told apart in the admin.
            'region' => Country::code(),
            'subtotal' => DonationCart::subtotal(),
            'fee' => 0,
            'total' => DonationCart::subtotal(),
            'status' => 'pending',
        ];

        try {
            if (Schema::hasTable('donations')) {
                Donation::withoutGlobalScope('region')->updateOrCreate(['reference' => $reference], $payload);
            }
        } catch (Throwable $e) {
            // Never block the donor if persistence fails; the payment step still runs.
        }

        // Carry the donor's identity forward, and keep their full details so the
        // checkout form is pre-filled if they step back to edit the basket. The
        // basket stays intact and remains the source of truth for the amount charged.
        session(['donation' => [
            'reference' => $reference,
            'donor' => $data['first_name'].' '.$data['last_name'],
            'details' => [
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'billing_address' => $data['billing_address'],
                'city' => $data['city'],
                'postcode' => $data['postcode'],
                'gift_aid' => $request->boolean('gift_aid'),
                'on_behalf_of_organisation' => $onBehalf,
                'organisation_name' => $onBehalf ? $data['organisation_name'] : null,
            ],
        ]]);

        return redirect()->route('donate.payment');
    }

    /** Payment screen: live basket summary, fee option, add-ons + card details. */
    public function payment(Request $request)
    {
        // The team can test Direct Debit before it goes live: open /donate/payment?gc=preview once.
        if ($request->query('gc') === 'preview') {
            session(['gocardless_preview' => true]);
        }

        $donation = session('donation');

        if (! $donation) {
            return redirect()->route('donate.checkout');
        }

        if (DonationCart::isEmpty()) {
            return redirect()
                ->route('donate.checkout')
                ->withErrors(['cart' => 'Your contribution is empty. Please add a donation first.']);
        }

        $subtotal = DonationCart::subtotal();
        $feeAmount = DonationCart::fee();
        // Default to covering the fee; preserve the donor's choice across validation errors.
        // Ticked by default (the donor can untick it); keep their choice across validation errors.
        $coverFee = old('cover_fee_present') ? (bool) old('cover_fee') : true;

        return view('donate.payment', [
            'reference' => $donation['reference'],
            'items' => DonationCart::items(),
            'subtotal' => $subtotal,
            'feeAmount' => $feeAmount,
            'coverFee' => $coverFee,
            'total' => $subtotal + ($coverFee ? $feeAmount : 0),
            'addons' => self::ADDONS,
            // Recurring gifts (monthly/weekly) become a PayPal subscription.
            'isRecurring' => DonationCart::isRecurring(),
            'recurFrequency' => DonationCart::frequency(), // 'monthly' | 'weekly' | 'one-off'
            // Mixed baskets: only the recurring lines repeat; one-off lines are charged once.
            'recurringPart' => DonationCart::recurringSubtotal(),
            'oneOffPart' => round($subtotal - DonationCart::recurringSubtotal(), 2),
            // Two or more regular gifts on PayPal: each is its own subscription, set up one at a time.
            'splitLine' => DonationCart::splitRecurring() ? DonationCart::nextSplitLine() : null,
            'splitStep' => count((array) session('donation.subscribed_lines', [])) + 1,
            'splitOf' => count(DonationCart::recurringLines()),
            // With one subscription per gift there is no "different schedules" problem any more.
            'mixedSchedules' => ! DonationCart::splitRecurring() && count(DonationCart::recurringFrequencies()) > 1,
            // UK regular gifts are collected by Direct Debit (GoCardless) when it is switched on.
            'directDebit' => app(GoCardless::class)->offered(),
            'directDebitLines' => DonationCart::recurringLines(),
        ]);
    }

    /** Final confirmation screen. */
    public function thankYou(Request $request)
    {
        $completed = session('donation_completed');

        if (! $completed) {
            return redirect()->route('donate.checkout');
        }

        return view('donate.thank-you', $completed);
    }
}
