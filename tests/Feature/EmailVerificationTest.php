<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_registration_database_worker_smtp_mime_and_confirmation(): void
    {
        $sink = new Process(['/opt/homebrew/opt/node@22/bin/node', 'scripts/smtp-capture.cjs'], base_path());
        $sink->start();
        try {
            $sink->waitUntil(fn ($type, $output) => str_contains($output, 'Local SMTP capture'));
            config(['mail.default' => 'capture']);
            $before = glob(storage_path('app/private/mail-capture/*.eml')) ?: [];
            $this->post('/register', ['role' => 'student', 'email' => 'verification-tracer@example.test', 'password' => 'a-long-password-123', 'password_confirmation' => 'a-long-password-123', 'privacy' => '1'])->assertRedirect('/account/profile');
            $user = User::firstOrFail();
            $this->assertNull($user->email_verified_at);
            $this->assertNotNull($user->studentProfile);
            $payload = DB::table('jobs')->value('payload');
            $this->assertStringNotContainsString('signature=', $payload);
            Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true, '--sleep' => 0]);
            $this->assertDatabaseHas('account_mail_attempts', ['user_id' => $user->id, 'status' => 'submitted']);
            $files = array_values(array_diff(glob(storage_path('app/private/mail-capture/*.eml')) ?: [], $before));
            $this->assertCount(1, $files);
            $mime = quoted_printable_decode(file_get_contents($files[0]));
            preg_match('~https?://[^\s]+/email/verify/[^\s]+~', $mime, $matches);
            $this->assertNotEmpty($matches);
            $this->get($matches[0])->assertRedirect(route('verification.notice'));
            $this->assertNotNull($user->fresh()->email_verified_at);
            $this->get($matches[0])->assertRedirect(route('verification.notice'));
            unlink($files[0]);
        } finally {
            $sink->stop();
        }
    }

    public function test_wrong_owner_tampering_and_expiry_are_denied(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs(User::factory()->create())->withSession(['credential_version' => 1])->get($url)->assertForbidden();
        $this->actingAs($user)->withSession(['credential_version' => 1])->get($url.'tampered')->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }
}
