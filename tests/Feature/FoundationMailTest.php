<?php

namespace Tests\Feature;

use App\Mail\FoundationProbeMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FoundationMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_invalid_or_unapproved_recipients_do_not_queue(): void
    {
        Mail::fake();
        $this->artisan('trophy:mail-probe')->assertFailed();
        $this->artisan('trophy:mail-probe', ['--recipient' => 'invalid', '--authorized' => true])->assertFailed();
        $this->artisan('trophy:mail-probe', ['--recipient' => 'probe@example.test'])->assertFailed();
        $this->artisan('trophy:mail-probe', ['--recipient' => 'person@example.com', '--authorized' => true])->assertFailed();
        Mail::assertNothingQueued();
    }

    public function test_probe_is_persisted_to_database_queue_without_synchronous_delivery(): void
    {
        $this->artisan('trophy:mail-probe', ['--recipient' => 'probe@example.test', '--authorized' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'foundation-probes']);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_mail_has_english_content_and_configurable_sender(): void
    {
        config(['mail.from.address' => 'sender@trophy.test', 'mail.from.name' => 'TROPHY']);
        $mail = new FoundationProbeMail;
        $sent = Mail::mailer('array')->to('recipient@example.test')->sendNow($mail);
        $sender = $sent->getOriginalMessage()->getFrom()[0];
        $this->assertSame('sender@trophy.test', $sender->getAddress());
        $this->assertSame('TROPHY', $sender->getName());
        $mail->assertHasSubject('TROPHY delivery check');
        $mail->assertSeeInText('This is an authorized TROPHY email delivery check.');
    }

    public function test_resend_transport_resolves_without_sending_mail(): void
    {
        config(['services.resend.key' => 're_local_transport_check']);

        $this->assertInstanceOf(ResendTransport::class, Mail::mailer('resend')->getSymfonyTransport());
    }

    public function test_public_routes_have_no_mail_sender(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('mail-probe', $route->uri());
        }
        $this->get('/mail-probe')->assertNotFound();
    }

    public function test_composite_mailers_can_deliver_through_named_offline_transports(): void
    {
        config([
            'mail.mailers.smtp' => ['transport' => 'array'],
            'mail.mailers.ses' => ['transport' => 'array'],
            'mail.mailers.postmark' => ['transport' => 'array'],
        ]);

        foreach (['failover', 'roundrobin'] as $mailer) {
            $sent = Mail::mailer($mailer)->to('recipient@example.test')
                ->sendNow(new FoundationProbeMail);

            $this->assertSame('TROPHY delivery check', $sent->getOriginalMessage()->getSubject());
            $this->assertSame('recipient@example.test', $sent->getOriginalMessage()->getTo()[0]->getAddress());
        }
    }

    public function test_capture_probe_is_disabled_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('trophy:mail-probe', ['--recipient' => 'probe@example.test', '--authorized' => true])->assertFailed();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_scheduled_probe_enqueues_only_when_explicitly_enabled_locally(): void
    {
        config(['mail.foundation_probe.enabled' => true, 'mail.foundation_probe.recipient' => 'scheduled@example.test']);
        $this->artisan('trophy:scheduled-mail-probe')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_disabled_and_production_scheduled_probes_do_nothing(): void
    {
        config(['mail.foundation_probe.enabled' => false, 'mail.foundation_probe.recipient' => 'scheduled@example.test']);
        $this->artisan('trophy:scheduled-mail-probe')->assertSuccessful();
        $this->app['env'] = 'production';
        config(['mail.foundation_probe.enabled' => true]);
        $this->artisan('trophy:scheduled-mail-probe')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_schedule_event_is_restricted_to_local_and_testing(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'trophy:scheduled-mail-probe'));
        $this->assertCount(1, $events);
        $this->assertSame(['local', 'testing'], $events->first()->environments);
    }
}
