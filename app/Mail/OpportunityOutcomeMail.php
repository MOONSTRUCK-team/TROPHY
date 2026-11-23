<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class OpportunityOutcomeMail extends Mailable
{
    public function __construct(public string $opportunityTitle, public string $outcome, public ?string $mentorMessage) {}

    public function build(): static
    {
        return $this->subject('Your TROPHY opportunity was '.$this->outcome)->view('mail.opportunity-outcome');
    }
}
