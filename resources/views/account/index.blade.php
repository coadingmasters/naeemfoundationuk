@extends('layouts.app')

@section('title', 'My Account — '.config('app.name'))
@section('header-solid', 'yes')

@php
    $sym = fn ($d) => ['GBP' => '£', 'USD' => '$', 'CAD' => 'CA$'][$d->currency] ?? '£';
    $freq = ['daily' => 'every day', 'weekly' => 'every week', 'monthly' => 'every month', 'yearly' => 'every year'];
    $what = fn ($d) => collect($d->items ?? [])->map(fn ($i) => $i['cause'] ?? 'Donation')->unique()->implode(', ');
    $note = fn ($d) => collect($d->items ?? [])->pluck('schedule_note')->filter()->first();
    $when = fn ($d) => ($d->paid_at ?? $d->created_at)?->timezone(region('timezone', 'Europe/London'))->format('j M Y');
@endphp

@section('content')
    <section class="bg-cream py-12 sm:py-16">
        <div class="nf-container px-4">
            <div class="mx-auto max-w-3xl">

                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 class="text-3xl font-extrabold text-navy-dark">Assalamu alaikum{{ $name ? ', '.$name : '' }}</h1>
                        <p class="mt-1 text-sm text-gray-600">Signed in as <strong>{{ $email }}</strong></p>
                    </div>
                    <form method="POST" action="{{ route('account.logout') }}">
                        @csrf
                        <button class="rounded-full border border-brand/30 px-4 py-2 text-sm font-semibold text-brand hover:bg-brand hover:text-white">Sign out</button>
                    </form>
                </div>

                @if (session('success'))
                    <div class="mt-5 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ session('error') }}</div>
                @endif

                @if ($active->isEmpty() && $ended->isEmpty() && $others->isEmpty() && $orders->isEmpty())
                    <div class="mt-8 rounded-2xl border border-gray-100 bg-white p-6 text-center">
                        <p class="font-semibold text-navy-dark">We could not find any donations or orders for {{ $email }} yet.</p>
                        <p class="mt-1 text-sm text-gray-600">If you gave using a different email address, sign out and sign in with that one. You can also make a donation any time.</p>
                        <a href="{{ route('donate.make') }}" class="nf-donate mt-4 inline-flex justify-center">Donate</a>
                    </div>
                @endif

                {{-- Regular gifts that are still running --}}
                <h2 class="mt-10 text-lg font-bold text-navy-dark">My regular gifts</h2>
                @forelse ($active as $d)
                    <div class="mt-3 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-navy-dark">{{ $what($d) }}</div>
                                <div class="mt-1 text-sm text-gray-600">
                                    {{ $sym($d) }}{{ number_format((float) ($d->recurring_amount ?: $d->total), 2) }}
                                    {{ $freq[$d->frequency] ?? 'regularly' }}
                                </div>
                                @if ($note($d))
                                    <div class="mt-1 text-xs text-gray-500">{{ $note($d) }}</div>
                                @endif
                                <div class="mt-1 text-xs text-gray-500">
                                    Started {{ $when($d) }}
                                    @if ($d->next_billing_at) · Next payment {{ $d->next_billing_at->timezone(region('timezone', 'Europe/London'))->format('j M Y') }} @endif
                                    · Ref {{ $d->reference }}
                                </div>
                            </div>
                            <form method="POST" action="{{ route('account.cancel', $d->reference) }}"
                                  onsubmit="return confirm('Stop this regular gift? No more payments will be taken.');">
                                @csrf
                                <button class="rounded-full border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-600 hover:text-white">Cancel this gift</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="mt-3 rounded-2xl border border-dashed border-gray-300 bg-white p-5 text-sm text-gray-500">You have no regular gifts running.</p>
                @endforelse

                @if ($ended->isNotEmpty())
                    <h2 class="mt-10 text-lg font-bold text-navy-dark">Stopped and completed regular gifts</h2>
                    @foreach ($ended as $d)
                        <div class="mt-3 rounded-2xl border border-gray-100 bg-white p-5 text-sm text-gray-600">
                            <span class="font-semibold text-navy-dark">{{ $what($d) }}</span>
                            · {{ $sym($d) }}{{ number_format((float) ($d->recurring_amount ?: $d->total), 2) }} {{ $freq[$d->frequency] ?? '' }}
                            · @if ($d->subscription_status === 'COMPLETED')<span class="text-green-700">Completed</span>@else<span class="text-red-700">Stopped</span>@endif · Ref {{ $d->reference }}
                        </div>
                    @endforeach
                @endif

                {{-- One-off gifts --}}
                <h2 class="mt-10 text-lg font-bold text-navy-dark">My donations</h2>
                @forelse ($others as $d)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-gray-100 bg-white p-5 text-sm">
                        <div class="min-w-0">
                            <div class="font-semibold text-navy-dark">{{ $what($d) }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">{{ $when($d) }} · Ref {{ $d->reference }}@if ($d->gift_aid) · Gift Aid @endif</div>
                        </div>
                        <div class="font-bold text-brand">{{ $sym($d) }}{{ number_format((float) $d->total, 2) }}</div>
                    </div>
                @empty
                    <p class="mt-3 rounded-2xl border border-dashed border-gray-300 bg-white p-5 text-sm text-gray-500">No one-off donations yet.</p>
                @endforelse

                {{-- Shop orders --}}
                @if ($orders->isNotEmpty())
                    <h2 class="mt-10 text-lg font-bold text-navy-dark">My shop orders</h2>
                    @foreach ($orders as $o)
                        <div class="mt-3 rounded-2xl border border-gray-100 bg-white p-5 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-xs text-gray-500">{{ ($o->paid_at ?? $o->created_at)?->timezone(region('timezone', 'Europe/London'))->format('j M Y') }} · Ref {{ $o->reference }} · <span class="font-semibold capitalize text-navy-dark">{{ $o->status }}</span></div>
                                <div class="font-bold text-brand">{{ $o->currencySymbol() }}{{ number_format((float) $o->subtotal, 2) }}</div>
                            </div>
                            <ul class="mt-2 space-y-0.5 text-gray-700">
                                @foreach ((array) $o->items as $i)
                                    <li>{{ $i['qty'] ?? 1 }} × {{ $i['name'] ?? 'Item' }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                @endif

                <p class="mt-10 text-center text-xs text-gray-500">
                    Questions about a gift? Call {{ region('phone') }} or email <a class="text-brand underline" href="mailto:{{ config('contact.email') }}">{{ config('contact.email') }}</a>.
                </p>
            </div>
        </div>
    </section>
@endsection
