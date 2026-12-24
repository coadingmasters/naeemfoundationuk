@extends('layouts.app')

@section('title', 'Thank You — ' . config('app.name'))

{{-- No hero image here, so the header must be solid rather than
     transparent — otherwise this page's content sits under it. --}}
@section('header-solid', 'yes')

@section('content')

    <section class="nf-thankyou-bg relative overflow-hidden py-12 sm:py-16 lg:py-20">
        <div class="nf-container">

            {{-- ===== Card ===== --}}
            <div class="nf-reveal relative mx-auto max-w-3xl overflow-hidden rounded-3xl bg-[#fdfaf3] px-6 py-12 text-center shadow-2xl sm:px-10 sm:py-16">

                {{-- Decorative blobs --}}
                <span class="pointer-events-none absolute -left-16 -top-16 h-56 w-56 rounded-full bg-[#e6e9f5]" aria-hidden="true"></span>
                <span class="pointer-events-none absolute left-24 top-24 h-8 w-8 rounded-full bg-[#dfe4f2]" aria-hidden="true"></span>
                <span class="pointer-events-none absolute -right-20 -top-10 h-64 w-64 rounded-full bg-[#fdf1d8]" aria-hidden="true"></span>
                <span class="pointer-events-none absolute -bottom-20 -left-10 h-60 w-60 rounded-full bg-[#fbe9c6]" aria-hidden="true"></span>
                <span class="pointer-events-none absolute -bottom-16 -right-16 h-56 w-56 rounded-full bg-[#e6e9f5]" aria-hidden="true"></span>

                {{-- Content sits above the blobs --}}
                <div class="relative">

                    {{-- Illustration --}}
                    <div class="relative mx-auto h-36 w-40">
                        <svg class="nf-heart absolute left-1/2 top-0 h-9 w-9" viewBox="0 0 24 24" fill="#e9a380" aria-hidden="true">
                            <path d="M12 21s-7-4.35-9-8.5C1.5 9 3.5 6 6.5 6 9 6 12 9 12 9s3-3 5.5-3C20.5 6 22.5 9 21 12.5 19 16.65 12 21 12 21z"/>
                        </svg>

                        <div class="absolute bottom-0 left-1/2 grid h-28 w-36 -translate-x-1/2 place-items-center rounded-full bg-[#fbe3cf]">
                            <span class="text-5xl leading-none" role="img" aria-label="Helping hands">🤝</span>
                        </div>
                    </div>

                    {{-- Headline --}}
                    <h1 class="mt-7 text-3xl font-extrabold leading-tight text-navy-dark sm:text-4xl lg:text-5xl">
                        Thank You for Your Support <span role="img" aria-label="yellow heart">💛</span>
                    </h1>
                    @php
                        $recurring = $recurring ?? false;
                        $pending = $pending ?? false;   // CRM payment not yet confirmed as paid
                        $viaCrm = $viaCrm ?? false;
                        $frequency = $frequency ?? 'monthly';
                        $recurWord = match ($frequency) {
                            'daily' => 'day',
                            'weekly' => 'week',
                            'yearly' => 'year',
                            default => 'month',
                        };
                        $recurShort = match ($frequency) {
                            'daily' => '/day',
                            'weekly' => '/wk',
                            'yearly' => '/yr',
                            default => '/mo',
                        };
                    @endphp
                    <p class="mt-3 text-base text-gray-600 sm:text-lg">
                        @if ($pending)
                            We have received your donation and are confirming the payment. Thank you for your generosity.
                        @elseif ($recurring && ($gifts ?? 1) > 1)
                            Your {{ $gifts }} regular gifts are now set up — thank you for your ongoing support.
                        @elseif ($recurring)
                            Your {{ $frequency }} gift is now set up — thank you for your ongoing support.
                        @else
                            Your contribution is making a real difference.
                        @endif
                    </p>

                    @if ($direct_debit ?? false)
                        <p class="mx-auto mt-4 max-w-xl text-sm text-gray-600">
                            Your first Direct Debit payment is normally taken within 3 to 5 working days. GoCardless, who collect it for us,
                            will email you your Direct Debit confirmation. You can stop any regular gift at any time from My Account.
                        </p>
                    @endif
                    @if (($incomplete ?? 0) > 0)
                        <p class="mx-auto mt-4 max-w-xl rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
                            We could not set up {{ $incomplete }} of your regular gifts. Nothing has been taken for it &mdash;
                            please contact us and we will set it up for you.
                        </p>
                    @endif

                    {{-- Status pill --}}
                    <div class="mt-8 inline-flex flex-wrap items-center justify-center gap-x-4 gap-y-2 rounded-2xl bg-white px-6 py-4 shadow-lg shadow-black/5">
                        <span class="text-sm text-gray-600">
                            @if ($recurring && ($gifts ?? 1) > 1)
                                Regular gifts ({{ $gifts }}):
                                <span class="font-bold text-navy-dark">{{ money($recurring_amount ?? $total) }}{{ ($mixed_frequencies ?? false) ? ' in total' : $recurShort }}</span>
                            @else
                                {{ $recurring ? ucfirst($frequency).' gift:' : 'Donation:' }}
                                <span class="font-bold text-navy-dark">{{ money($recurring ? ($recurring_amount ?? $total) : $total) }}{{ $recurring ? $recurShort : '' }}</span>
                            @endif
                            @if ($recurring && ($one_off ?? 0) > 0)
                                <span class="text-gray-400">&middot;</span> One-off today: <span class="font-bold text-navy-dark">{{ money($one_off) }}</span>
                            @endif
                        </span>

                        <span class="hidden h-5 w-px bg-gray-200 sm:block" aria-hidden="true"></span>

                        <span class="text-sm text-gray-600">
                            Status:
                            <span class="ml-1 inline-flex items-center gap-1 rounded-md px-2 py-0.5 font-semibold {{ $pending ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}">
                                {{ $pending ? 'Processing' : ($recurring ? 'Active' : 'Successful') }}
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                    <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                        </span>
                    </div>

                    @if ($recurring && $viaCrm)
                        <p class="mx-auto mt-4 max-w-md text-xs leading-relaxed text-gray-500">
                            Your regular gift will be collected each {{ $recurWord }}. You can stop it at any time by contacting us.
                        </p>
                    @elseif ($recurring && ($gifts ?? 1) > 1)
                        <p class="mx-auto mt-4 max-w-md text-xs leading-relaxed text-gray-500">
                            Each regular gift is its own PayPal subscription and is taken on its own schedule. You can cancel any of them at any time from your PayPal account or by contacting us.
                        </p>
                    @elseif ($recurring)
                        <p class="mx-auto mt-4 max-w-md text-xs leading-relaxed text-gray-500">
                            PayPal will automatically take this amount each {{ $recurWord }}. You can cancel any time from your PayPal account or by contacting us.
                        </p>
                    @endif

                    <p class="mt-3 text-xs text-gray-500">
                        Reference: <span class="font-semibold text-navy-dark">{{ $reference }}</span>
                    </p>

                    {{-- Email confirmation note --}}
                    <p class="mx-auto mt-6 flex max-w-sm items-center justify-center gap-2 rounded-lg bg-white px-4 py-3 text-xs text-gray-600 shadow-sm">
                        <svg class="h-4 w-4 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16v12H4zM4 7l8 6 8-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        @if ($pending)
                            We&rsquo;ll email your receipt as soon as the payment is confirmed.
                        @else
                            A receipt has been emailed to you. Please keep it for your records.
                        @endif
                    </p>

                    {{-- Back to the homepage: a button, plus an automatic return after a few seconds
                         (not when something needs the donor's attention, and they can cancel it). --}}
                    @php $autoHome = ($incomplete ?? 0) === 0; @endphp
                    <div class="mt-7 flex flex-col items-center gap-3">
                        <a href="{{ route('home') }}" class="btn-brand w-full max-w-xs justify-center px-7 py-3 sm:w-auto">
                            Back to homepage
                        </a>
                        @if ($autoHome)
                            <p class="text-xs text-gray-500" data-home-countdown hidden>
                                Taking you back to the homepage in <span class="font-bold text-navy-dark" data-home-seconds>4</span>s &middot;
                                <button type="button" class="font-semibold text-brand underline underline-offset-2" data-home-stay>Stay on this page</button>
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($autoHome)
        @push('scripts')
        <script>
            (function () {
                const note = document.querySelector('[data-home-countdown]');
                const secs = document.querySelector('[data-home-seconds]');
                const stay = document.querySelector('[data-home-stay]');
                if (!note || !secs) return;

                let left = 4;
                note.hidden = false;

                const timer = setInterval(() => {
                    left -= 1;
                    secs.textContent = Math.max(left, 0);
                    if (left <= 0) {
                        clearInterval(timer);
                        window.location.href = @json(route('home'));
                    }
                }, 1000);

                stay?.addEventListener('click', () => {
                    clearInterval(timer);
                    note.hidden = true;
                });
            })();
        </script>
        @endpush
    @endif

@endsection
