<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['student_profiles', 'startup_profiles'] as $name) {
            Schema::table($name, function (Blueprint $t) {
                $t->string('contact_phone', 50)->nullable();
                $t->timestampTz('completed_at')->nullable();
            });
        }
        Schema::table('student_profiles', function (Blueprint $t) {
            $t->string('institution')->nullable();
            $t->string('field_of_interest')->nullable();
            $t->text('biography')->nullable();
            $t->text('goals')->nullable();
        });
        Schema::table('startup_profiles', function (Blueprint $t) {
            $t->string('role_in_startup')->nullable();
            $t->string('startup_name')->nullable();
            $t->text('description')->nullable();
            $t->string('development_stage')->nullable();
            $t->smallInteger('year_founded')->nullable();
            $t->integer('team_size')->nullable();
            $t->string('website', 2048)->nullable();
            $t->text('support_needed')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', fn (Blueprint $t) => $t->dropColumn(['institution', 'field_of_interest', 'biography', 'goals', 'contact_phone', 'completed_at']));
        Schema::table('startup_profiles', fn (Blueprint $t) => $t->dropColumn(['role_in_startup', 'startup_name', 'description', 'development_stage', 'year_founded', 'team_size', 'website', 'support_needed', 'contact_phone', 'completed_at']));
    }
};
