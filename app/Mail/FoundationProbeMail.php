<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FoundationProbeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct()
    {
        $this->onConnection('database')->onQueue('foundation-probes');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'TROPHY delivery check');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.foundation-probe-html', text: 'mail.foundation-probe');
    }
}
