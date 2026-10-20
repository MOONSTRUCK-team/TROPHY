<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MentorActivationMail extends Mailable
{
    public function __construct(public string $mentorName, public string $recipientEmail, public string $activationUrl, public string $expiresAt) {}

    public function build(): static
    {
        return $this->subject('Activate your TROPHY mentor account')->view('mail.mentor-activation');
    }
}
