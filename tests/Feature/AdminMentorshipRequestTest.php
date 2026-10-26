<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\MentorshipFixtures;
use Tests\TestCase;

class AdminMentorshipRequestTest extends TestCase
{
    use DatabaseMigrations, MentorshipFixtures;

    public function test_administrator_has_a_dedicated_read_only_request_list(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $this->signIn($admin);
        $this->get('/admin/mentorship-requests')->assertOk()->assertSee('Mentorship requests')->assertSee('No requests found');
    }
}
