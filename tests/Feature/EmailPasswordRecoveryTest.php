<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EmailPasswordRecoveryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_database_worker_smtp_reset_and_session_revocation(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['email' => 'reset-tracer@example.test']);
        DB::table('sessions')->insert(['id' => 'old-reset-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $sink = new Process(['/opt/homebrew/opt/node@22/bin/node', 'scripts/smtp-capture.cjs'], base_path());
        $sink->start();
        try {
            $sink->waitUntil(fn ($type, $output) => str_contains($output, 'Local SMTP capture'));
            config(['mail.default' => 'capture']);
            $before = glob(storage_path('app/private/mail-capture/*.eml')) ?: [];
            $this->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');
            $this->assertDatabaseCount('jobs', 1);
            Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'account-mail', '--once' => true]);
            $this->assertDatabaseHas('account_mail_attempts', ['user_id' => $user->id, 'kind' => 'recovery', 'status' => 'submitted']);
            $files = array_values(array_diff(glob(storage_path('app/private/mail-capture/*.eml')) ?: [], $before));
            $this->assertCount(1, $files);
            $mime = quoted_printable_decode(file_get_contents($files[0]));
            preg_match('~https?://[^\s]+/reset-password/[^\s]+~', $mime, $match);
            $this->assertNotEmpty($match);
            $this->get($match[0])->assertOk()->assertSee('60 minutes');
            $token = basename(parse_url($match[0], PHP_URL_PATH));
            $data = ['email' => $user->email, 'token' => $token, 'password' => 'Reset-password-123', 'password_confirmation' => 'Reset-password-123'];
            $this->post('/account-assistance/reset-password', $data)->assertSessionHasErrors('token');
            $this->post('/reset-password', $data)->assertRedirect('/login');
            $this->assertTrue(Hash::check('Reset-password-123', $user->fresh()->password));
            $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
            $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
            $this->assertDatabaseMissing('manual_password_reset_tokens', ['email' => $user->email]);
            $this->assertGuest();
            unlink($files[0]);
        } finally {
            $sink->stop();
        }
    }
}
