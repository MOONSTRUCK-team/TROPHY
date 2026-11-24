<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class AccountPasswordResetMail extends Mailable
{
    public function __construct(public string $resetUrl) {}

    public function build(): static
    {
        return $this->subject('Reset your TROPHY password')->view('mail.account-password-reset-html')->text('mail.account-password-reset');
    }
}
