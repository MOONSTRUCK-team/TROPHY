<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationBootTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_boots_with_an_english_layout(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('lang="en"', false)->assertSee('TROPHY');
    }

    public function test_database_is_real_postgresql(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertStringContainsString('PostgreSQL', DB::selectOne('select version() as version')->version);
        $this->assertSame('trophy_testing', DB::selectOne('select current_database() as name')->name);
    }

    public function test_admin_panel_requires_authentication(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }
}
