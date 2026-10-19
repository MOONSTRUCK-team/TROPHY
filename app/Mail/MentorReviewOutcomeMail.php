<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MentorReviewOutcomeMail extends Mailable
{
    public function __construct(public string $mentorName, public string $outcome, public string $profileUrl) {}

    public function build(): static
    {
        $subject = match ($this->outcome) {
            'approved' => 'Your TROPHY mentor profile is approved',
            default => throw new \InvalidArgumentException('Unsupported mentor review outcome.'),
        };

        return $this->subject($subject)->view('mail.mentor-review-outcome');
    }
}
