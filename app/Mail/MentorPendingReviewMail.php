<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MentorPendingReviewMail extends Mailable
{
    public function __construct(public string $mentorName, public string $reviewUrl) {}

    public function build(): static
    {
        return $this->subject('A TROPHY mentor profile awaits review')->view('mail.mentor-pending-review');
    }
}
