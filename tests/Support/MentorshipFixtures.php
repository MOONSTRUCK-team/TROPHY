<?php

namespace Tests\Support;

use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\MentorProfileCompleteness;
use Illuminate\Support\Facades\DB;

trait MentorshipFixtures
{
    protected function requestMentor(array $attributes = []): MentorProfile
    {
        $user = User::factory()->create(['role' => 'mentor', 'email_verified_at' => now()]);
        $profile = new MentorProfile;
        $profile->forceFill(array_replace([
            'user_id' => $user->id, 'full_name' => 'Request Mentor '.$user->id, 'organization' => 'Research lab',
            'job_title' => 'Research lead', 'biography' => 'Helping founders build useful products.',
            'contact_email' => 'mentor-private@example.test', 'contact_phone' => '+381 1111',
            'approval_status' => 'approved', 'public_consent_at' => now(),
            'consent_text_version' => MentorProfileCompleteness::CONSENT_TEXT_VERSION,
        ], $attributes))->save();
        foreach (MentorProfileCompleteness::TAXONOMIES as $table => $relation) {
            $id = DB::table($table)->insertGetId(['name' => 'Request '.$table.' '.$user->id, 'active' => true]);
            $profile->$relation()->attach($id);
        }

        return $profile;
    }

    protected function requester(string $role = 'student'): User
    {
        $user = User::factory()->create(['role' => $role, 'email_verified_at' => now()]);
        $data = ['full_name' => 'Requester '.$user->id, 'contact_email' => 'requester-private@example.test', 'contact_phone' => '+381 2222', 'location' => 'Belgrade'];
        if ($role === 'student') {
            $user->studentProfile()->create($data + ['institution' => 'Faculty', 'field_of_interest' => 'Research', 'goals' => 'Learn']);
        } else {
            $id = DB::table('industry_domains')->insertGetId(['name' => 'Startup domain '.$user->id, 'active' => true]);
            $user->startupProfile()->create($data + ['role_in_startup' => 'Founder', 'startup_name' => 'Startup', 'description' => 'Useful products', 'industry_domain_id' => $id, 'development_stage' => 'idea', 'year_founded' => 2026, 'team_size' => 2, 'support_needed' => 'Research']);
        }

        return $user;
    }

    protected function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['credential_version' => $user->credential_version]);
    }

    protected function requestData(MentorProfile $mentor, string $message = 'Help me build a prototype.'): array
    {
        return ['support_type_id' => $mentor->supportTypes()->value('support_types.id'), 'message' => $message];
    }
}
