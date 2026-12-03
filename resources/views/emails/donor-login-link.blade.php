@extends('emails.layout')

@section('title', 'Your sign-in link')
@section('preheader', 'Use this link to see your donations and manage your monthly gifts.')

@section('content')
    <tr>
        <td style="padding-top:30px;">
            <h1 style="margin:0; font-size:22px; line-height:1.3; font-weight:700; color:#122d3c;">Sign in to your account</h1>
            <p style="margin:14px 0 0; font-size:14px; line-height:1.7; color:#374151;">
                Assalamu alaikum, you asked to see your donations with {{ config('app.name') }}. Press the button
                below to sign in. The link works once and expires in {{ $minutes }} minutes.
            </p>
        </td>
    </tr>
    <tr>
        <td style="padding-top:24px;" align="center">
            <a href="{{ $link }}" style="display:inline-block; background-color:#740a2e; color:#ffffff; text-decoration:none; font-size:15px; font-weight:700; padding:13px 28px; border-radius:999px;">Sign in to my account</a>
        </td>
    </tr>
    <tr>
        <td style="padding-top:22px;">
            <p style="margin:0; font-size:12px; line-height:1.7; color:#6b7280;">
                If you did not ask for this, you can ignore this email — nobody can sign in without it.
                Please do not forward it to anyone.
            </p>
        </td>
    </tr>
@endsection
