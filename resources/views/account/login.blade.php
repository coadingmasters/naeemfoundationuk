@extends('layouts.app')

@section('title', 'My Account — '.config('app.name'))
@section('header-solid', 'yes')

@section('content')
    <section class="bg-cream py-16 sm:py-24">
        <div class="nf-container px-4">
            <div class="mx-auto max-w-md">
                <h1 class="text-center text-3xl font-extrabold text-navy-dark">My <span class="text-brand">Account</span></h1>
                <p class="mt-3 text-center text-sm text-gray-600">
                    See your donations and shop orders, and stop a regular gift at any time. Enter the email you used when you donated or ordered and we will send you a sign-in link. No password needed.
                </p>

                <div class="mt-8 rounded-2xl border border-gray-100 bg-white p-6 shadow-xl shadow-navy/5 sm:p-8">
                    @if (session('sent'))
                        <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">
                            <strong>We have emailed a sign-in link to {{ session('sent') }}.</strong> It usually arrives within a minute. It works once and lasts 30 minutes. If you cannot see it, check your junk folder.
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
                    @endif

                    <form method="POST" action="{{ route('account.send') }}" class="space-y-5 {{ session('sent') ? 'mt-5' : '' }}">
                        @csrf
                        <div>
                            <label for="email" class="mb-1.5 block text-sm font-semibold text-navy-dark">Email address</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email"
                                   class="h-11 w-full rounded-lg border border-gray-300 bg-white px-3.5 text-sm text-navy-dark outline-none transition focus:border-brand focus:ring-2 focus:ring-brand/30">
                        </div>
                        <button type="submit" class="flex h-11 w-full items-center justify-center rounded-lg bg-brand text-sm font-semibold text-white transition-colors hover:bg-brand-dark">
                            Email me a sign-in link
                        </button>
                    </form>
                </div>

                <p class="mt-6 text-center text-xs text-gray-500">
                    Need help? Call {{ region('phone') }} or email <a href="mailto:{{ config('contact.email') }}" class="text-brand underline">{{ config('contact.email') }}</a>.
                </p>
            </div>
        </div>
    </section>
@endsection
