<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('student');
            $t->string('status')->default('active');
            $t->timestampTz('privacy_accepted_at')->nullable();
            $t->string('privacy_terms_version')->nullable();
            $t->unsignedInteger('credential_version')->default(1);
        });
        DB::statement('CREATE UNIQUE INDEX users_normalized_email_unique ON users (lower(trim(email)))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_normalized_email_unique');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'status', 'privacy_accepted_at', 'privacy_terms_version', 'credential_version']));
    }
};
