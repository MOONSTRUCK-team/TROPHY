<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class AccountPasswordResetMail extends Mailable
{
    public function __construct(public string $resetUrl) {}

    public function build(): static
    {
        return $this->subject('Reset your TROPHY password')->text('mail.account-password-reset');
    }
}
