<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['expertise_areas', 'support_types'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name')->unique();
                $t->boolean('active')->default(true);
                $t->timestampsTz();
            });
        }

        Schema::create('mentor_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $t->string('full_name')->nullable();
            $t->string('organization')->nullable();
            $t->string('job_title')->nullable();
            $t->text('biography')->nullable();
            $t->string('contact_email');
            $t->string('contact_phone', 50)->nullable();
            $t->string('availability')->default('available');
            $t->string('approval_status')->default('draft')->index();
            $t->string('joining_path')->default('self_registration');
            $t->unsignedBigInteger('content_version')->default(1);
            $t->unsignedBigInteger('review_cycle')->default(0);
            $t->timestampTz('completed_at')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('authorizing_admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestampTz('mentor_checked_at')->nullable();
            $t->timestampTz('public_consent_at')->nullable();
            $t->timestampTz('consent_withdrawn_at')->nullable();
            $t->string('consent_text_version')->nullable();
            $t->unsignedBigInteger('consent_version')->default(0);
            $t->timestampTz('hidden_at')->nullable();
            $t->foreignId('hidden_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('hide_reason')->nullable();
            $t->text('review_message')->nullable();
            $t->text('internal_notes')->nullable();
            $t->timestampsTz();
        });

        foreach (['expertise_area' => 'expertise_areas', 'industry_domain' => 'industry_domains', 'support_type' => 'support_types'] as $key => $taxonomy) {
            Schema::create('mentor_profile_'.$key, function (Blueprint $t) use ($key, $taxonomy) {
                $t->foreignId('mentor_profile_id')->constrained()->cascadeOnDelete();
                $t->foreignId($key.'_id')->constrained($taxonomy)->restrictOnDelete();
                $t->primary(['mentor_profile_id', $key.'_id']);
            });
        }

        // Existing mentor accounts gain only a private draft, never approval or consent.
        DB::table('users')->where('role', 'mentor')->orderBy('id')->chunkById(100, function ($users) {
            foreach ($users as $user) {
                DB::table('mentor_profiles')->insert([
                    'user_id' => $user->id, 'full_name' => $user->name ?: null,
                    'contact_email' => $user->email, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        foreach (['expertise_area', 'industry_domain', 'support_type'] as $key) {
            Schema::dropIfExists('mentor_profile_'.$key);
        }
        Schema::dropIfExists('mentor_profiles');
        Schema::dropIfExists('support_types');
        Schema::dropIfExists('expertise_areas');
    }
};
