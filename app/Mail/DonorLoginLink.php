<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** One-time sign-in link for the donor "My Account" page. */
class DonorLoginLink extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $link, public int $minutes = 30) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your sign-in link — '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.donor-login-link');
    }
}
