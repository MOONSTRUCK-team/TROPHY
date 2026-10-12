<?php

namespace Tests\Feature;

use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RecoveryConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function race(array $data): array
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $file = tempnam(sys_get_temp_dir(), 'trophy-race-');
        file_put_contents($file, json_encode($data));
        chmod($file, 0600);
        $workers = [];
        try {
            foreach ([1, 2] as $i) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/recovery-race-worker.php'), $file, (string) $i], base_path(), ['APP_ENV' => 'testing', 'DB_DATABASE' => 'trophy_testing', 'BCRYPT_ROUNDS' => '4']);
                $p->setTimeout(20);
                $p->start();
                $workers[] = $p;
            }$deadline = microtime(true) + 10;
            while (! file_exists($file.'.ready1') || ! file_exists($file.'.ready2')) {
                if (microtime(true) > $deadline) {
                    $this->fail('Workers not ready');
                }usleep(10000);
            }file_put_contents($file.'.go', 'go');
            $results = [];
            foreach ($workers as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(), $p->getOutput());
                $results[] = $p->getOutput();
            }sort($results);

            return $results;
        } finally {
            foreach ($workers as $p) {
                if ($p->isRunning()) {
                    $p->stop();
                }
            }foreach ([$file, $file.'.ready1', $file.'.ready2', $file.'.go'] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_two_consumers_cannot_redeem_one_token_twice(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $u = User::factory()->create();
        $this->actingAs($admin);
        $url = app(ManualPasswordRecovery::class)->issue($u, true);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(['denied', 'success'], $this->race(['mode' => 'recovery', 'email' => $u->email, 'token' => $token]));
        $this->assertSame(2, $u->fresh()->credential_version);
        $this->assertSame(1, AdminActionLog::where('action', 'password_recovery_completed')->count());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $u->email]);
    }

    public function test_concurrent_registration_creates_only_one_normalized_account(): void
    {
        $email = 'race-'.Str::uuid().'@example.test';
        $this->assertSame(['denied', 'success'], $this->race(['mode' => 'registration', 'email' => strtoupper($email)]));
        $this->assertSame(1, User::where('email', $email)->count());
    }

    public function test_registration_and_login_email_correction_share_database_uniqueness(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $target = User::factory()->create();
        // Mixed modes are assigned per worker; fixtures are committed, never inside RefreshDatabase.
        $email = 'collision-'.Str::uuid().'@example.test';
        $this->assertSame(['denied', 'success'], $this->race(['mode' => 'mixed', 'email' => $email, 'admin_id' => $admin->id, 'target_id' => $target->id]));
        $this->assertSame(1, User::where('email', $email)->count());
    }
}
