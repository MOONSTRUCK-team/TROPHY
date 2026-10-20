<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MentorInvitationMail extends Mailable
{
    public function __construct(public string $mentorName, public string $recipientEmail, public string $invitationUrl, public string $expiresAt) {}

    public function build(): static
    {
        return $this->subject('Your TROPHY mentor invitation')->view('mail.mentor-invitation');
    }
}
