<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The one email layout: a greeting, a list of things with links, and a closing line. */
class Notice extends Mailable
{
    /** @param list<array{title: string, body?: ?string, url?: ?string}> $items */
    public function __construct(public string $heading, public string $hello, public array $items, public ?string $footnote = null, public bool $forClient = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: preg_replace('/\s+/', ' ', $this->heading));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.notice', text: 'mail.notice-text');
    }
}
