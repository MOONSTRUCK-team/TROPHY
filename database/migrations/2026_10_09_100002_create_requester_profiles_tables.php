<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['student_profiles', 'startup_profiles'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
                $t->string('contact_email');
                $t->string('full_name')->nullable();
                $t->string('location')->nullable();
                $t->timestampsTz();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('startup_profiles');
        Schema::dropIfExists('student_profiles');
    }
};
