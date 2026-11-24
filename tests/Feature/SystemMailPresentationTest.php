<?php

namespace Tests\Feature;

use App\Mail\AccountPasswordResetMail;
use App\Mail\AccountVerificationMail;
use App\Mail\FoundationProbeMail;
use App\Mail\MentorActivationMail;
use App\Mail\MentorInvitationMail;
use App\Mail\MentorPendingReviewMail;
use App\Mail\MentorReviewOutcomeMail;
use App\Mail\MentorshipRequestMail;
use App\Mail\OpportunityOutcomeMail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SystemMailPresentationTest extends TestCase
{
    public function test_every_system_mail_has_the_same_contact_signature_site_link_and_embedded_logo(): void
    {
        config(['app.url' => 'https://trophy.example.test']);
        app('url')->forceRootUrl('https://trophy.example.test');
        $mails = [new AccountVerificationMail('https://trophy.example.test/email/verify/1?signature=fixture'),
            new AccountPasswordResetMail('https://trophy.example.test/reset-password/fixture'),
            new MentorInvitationMail('Mentor', 'mentor@example.test', 'https://trophy.example.test/invitation', '10 December 2026'),
            new MentorActivationMail('Mentor', 'mentor@example.test', 'https://trophy.example.test/activation', '10 December 2026'),
            new MentorPendingReviewMail('Mentor', 'https://trophy.example.test/admin/mentor-reviews'), new FoundationProbeMail];
        foreach (['approved', 'changes_requested', 'rejected'] as $outcome) {
            $mails[] = new MentorReviewOutcomeMail('Mentor', $outcome, 'https://trophy.example.test/account/mentor', 'Review message');
        }
        foreach (['new_request', 'accepted', 'declined', 'reminder', 'expired'] as $event) {
            $mails[] = new MentorshipRequestMail($event, 'Requester', 'Business support', 'Original request message',
                'https://trophy.example.test/requests/1', '10 December 2026', ['name' => 'Counterpart', 'contact_email' => 'counterpart@example.test', 'contact_phone' => null]);
        }
        foreach (['approved', 'rejected'] as $outcome) {
            $mails[] = new OpportunityOutcomeMail('An opportunity', $outcome, 'Review message');
        }
        $this->assertCount(16, $mails);
        foreach ($mails as $mail) {
            $sent = Mail::mailer('array')->to('owned@example.test')->sendNow($mail);
            $mime = $sent->getOriginalMessage();
            $html = $mime->getHtmlBody();
            $this->assertStringContainsString('<html lang="en">', $html);
            $this->assertSame(1, substr_count($html, 'Kind regards,'));
            foreach (['TROPHY Platform', 'Zorica Bogdanović', 'Faculty of Organizational Sciences', 'Jove Ilića 154, 11010 Belgrade, Serbia',
                '+381 11 3950 800', 'mailto:zorica.bogdanovic@fon.bg.ac.rs', 'href="https://trophy.example.test"', 'alt="TROPHY logo"', 'src="cid:'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            $this->assertCount(1, $mime->getAttachments());
            $headers = $mime->getAttachments()[0]->getPreparedHeaders()->toString();
            $this->assertStringContainsString('image/png', $headers);
            $this->assertStringContainsString('inline', $headers);
            if ($mime->getTextBody() !== null) {
                $this->assertStringContainsString('zorica.bogdanovic@fon.bg.ac.rs', $mime->getTextBody());
                $this->assertStringContainsString('https://trophy.example.test', $mime->getTextBody());
            }
        }
    }

    public function test_account_mail_plain_text_keeps_credential_urls_intact_and_html_escapes_them(): void
    {
        foreach ([new AccountVerificationMail('https://example.test/email/verify/1?expires=123&signature=fixture'),
            new AccountPasswordResetMail('https://example.test/reset-password/fixture?email=user%40example.test&value=one')] as $mail) {
            $url = $mail instanceof AccountVerificationMail ? $mail->verificationUrl : $mail->resetUrl;
            $sent = Mail::mailer('array')->to('owned@example.test')->sendNow($mail)->getOriginalMessage();
            $this->assertStringContainsString($url, $sent->getTextBody());
            $this->assertStringContainsString(e($url), $sent->getHtmlBody());
            $this->assertStringContainsString('60 minutes', $sent->getHtmlBody());
        }
    }
}
