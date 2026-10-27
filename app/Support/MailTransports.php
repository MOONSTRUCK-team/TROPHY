<?php

namespace App\Support;

final class MailTransports
{
    public const DELIVERABLE = ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'];
}
