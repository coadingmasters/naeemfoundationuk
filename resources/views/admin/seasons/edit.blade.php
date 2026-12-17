@extends('admin.layouts.app')

@section('title', 'Ramadan & Dhul Hijjah dates')
@section('heading', 'Ramadan & Dhul Hijjah dates')
@section('subheading', 'Set the dates after the moon is sighted. The giving pages, and the days Direct Debit payments are taken on, follow these dates.')

@php
    $input = 'h-11 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-sm text-navy-dark outline-none transition focus:border-brand focus:ring-2 focus:ring-brand/30';
    $today = \Illuminate\Support\Carbon::today();
    $fmt = fn ($d) => $d->format('D j M Y');
    $night = fn ($w, int $n) => $w['starts']->copy()->addDays($n - 1);
@endphp

@section('content')
    <form method="POST" action="{{ route('admin.seasons.update') }}">
        @csrf
        @method('PUT')

        <div class="grid gap-6 lg:grid-cols-2">

            {{-- Ramadan --}}
            <div class="rounded-2xl border border-gray-100 bg-white p-6 shadow-sm">
                <h3 class="text-base font-bold text-navy-dark">Ramadan</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="ramadan_starts_at" class="mb-1.5 block text-sm font-semibold text-navy-dark">First day of Ramadan</label>
                        <input id="ramadan_starts_at" name="ramadan_starts_at" type="date" required
                               value="{{ old('ramadan_starts_at', $ramadan['starts']->toDateString()) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="ramadan_nights" class="mb-1.5 block text-sm font-semibold text-navy-dark">Number of nights</label>
                        <select id="ramadan_nights" name="ramadan_nights" class="{{ $input }}">
                            @foreach ([29, 30] as $n)
                                <option value="{{ $n }}" @selected((int) old('ramadan_nights', $ramadan['nights']) === $n)>{{ $n }} nights</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <dl class="mt-5 divide-y divide-gray-100 rounded-xl bg-gray-50 px-4 text-sm">
                    <div class="flex justify-between gap-3 py-2.5"><dt class="text-gray-500">Last day</dt><dd class="font-semibold text-navy-dark">{{ $fmt($ramadan['ends']) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2.5"><dt class="text-gray-500">Last 10 nights start</dt><dd class="font-semibold text-navy-dark">{{ $fmt($ramadan['ends']->copy()->subDays(9)) }}</dd></div>
                    <div class="py-2.5">
                        <dt class="text-gray-500">Odd nights</dt>
                        <dd class="mt-1 space-y-0.5 font-semibold text-navy-dark">
                            @foreach (\App\Support\Seasons::ODD_NIGHTS as $n)
                                @if ($n <= $ramadan['nights'])
                                    <div>Night {{ $n }} &mdash; {{ $fmt($night($ramadan, $n)) }}</div>
                                @endif
                            @endforeach
                        </dd>
                    </div>
                    @php $left = count(\App\Support\Seasons::dates('ramadan', 'remaining')); @endphp
                    <div class="flex justify-between gap-3 py-2.5"><dt class="text-gray-500">Remaining nights from today</dt><dd class="font-semibold text-navy-dark">{{ $left }}</dd></div>
                </dl>
            </div>

            {{-- Dhul Hijjah --}}
            <div class="rounded-2xl border border-gray-100 bg-white p-6 shadow-sm">
                <h3 class="text-base font-bold text-navy-dark">Dhul Hijjah</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="dhul_hajj_starts_at" class="mb-1.5 block text-sm font-semibold text-navy-dark">First day of Dhul Hijjah</label>
                        <input id="dhul_hajj_starts_at" name="dhul_hajj_starts_at" type="date" required
                               value="{{ old('dhul_hajj_starts_at', $dhulHajj['starts']->toDateString()) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="dhul_hajj_nights" class="mb-1.5 block text-sm font-semibold text-navy-dark">Number of nights</label>
                        <input id="dhul_hajj_nights" name="dhul_hajj_nights" type="number" min="1" max="13" required
                               value="{{ old('dhul_hajj_nights', $dhulHajj['nights']) }}" class="{{ $input }}">
                        <p class="mt-1 text-xs text-gray-400">Usually 10 (up to Eid al-Adha).</p>
                    </div>
                </div>

                <dl class="mt-5 divide-y divide-gray-100 rounded-xl bg-gray-50 px-4 text-sm">
                    <div class="flex justify-between gap-3 py-2.5"><dt class="text-gray-500">Last day</dt><dd class="font-semibold text-navy-dark">{{ $fmt($dhulHajj['ends']) }}</dd></div>
                    @php $leftH = count(\App\Support\Seasons::dates('dhul-hajj', 'remaining')); @endphp
                    <div class="flex justify-between gap-3 py-2.5"><dt class="text-gray-500">Remaining nights from today</dt><dd class="font-semibold text-navy-dark">{{ $leftH }}</dd></div>
                </dl>
            </div>
        </div>

        <div class="mt-6 rounded-2xl border border-gray-100 bg-white p-5 text-sm text-gray-600 shadow-sm">
            <p class="font-semibold text-navy-dark">How it works</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                <li>UK Direct Debit gifts are taken once for <strong>each night</strong> of the period the donor chose, on that night&rsquo;s date, and <strong>nothing is taken after the last night</strong>.</li>
                <li>Nights that fall on a weekend are collected on the next working day. Nights already gone when someone signs up are collected with their first payment.</li>
                <li>Changing a date only affects <strong>new</strong> gifts. Gifts already set up keep the dates they were created with.</li>
            </ul>
        </div>

        <div class="mt-6">
            <button type="submit" class="btn-brand px-6 py-3">Save dates</button>
        </div>
    </form>
@endsection
