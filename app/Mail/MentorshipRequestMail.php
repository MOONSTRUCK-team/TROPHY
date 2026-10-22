<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MentorshipRequestMail extends Mailable
{
    public function __construct(public string $event, public string $requesterName, public string $supportType,
        public ?string $originalMessage, public string $requestUrl, public string $expiry, public ?array $contactCard = null) {}

    public function build(): self
    {
        return $this->subject(match ($this->event) {
            'new_request' => 'New TROPHY mentorship request',
            'accepted' => 'Your TROPHY mentorship request was accepted',
            'declined' => 'Your TROPHY mentorship request was declined',
            'reminder' => 'Reminder: unanswered TROPHY mentorship request',
            'expired' => 'Your TROPHY mentorship request expired',
        })->view('mail.mentorship-request');
    }
}
