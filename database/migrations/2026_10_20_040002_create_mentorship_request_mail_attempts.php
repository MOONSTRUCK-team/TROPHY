<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_request_mail_attempts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('request_id')->constrained('mentorship_requests')->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('event_type');
            $t->string('event_key');
            $t->unsignedInteger('generation')->default(1);
            $t->unsignedInteger('credential_version');
            $t->string('recipient');
            $t->string('status')->default('queued');
            $t->unsignedInteger('enqueue_attempts')->default(0);
            $t->timestampTz('next_enqueue_at')->nullable();
            $t->string('failure_stage')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->timestampTz('failed_at')->nullable();
            $t->timestampTz('cancelled_at')->nullable();
            $t->timestampsTz();
            $t->unique(['event_key', 'recipient']);
            $t->index(['status', 'failure_stage', 'next_enqueue_at']);
        });
        DB::statement("ALTER TABLE mentorship_request_mail_attempts ADD CONSTRAINT mentorship_mail_type CHECK (event_type IN ('new_request','accepted','declined','reminder','expired'))");
        DB::statement("ALTER TABLE mentorship_request_mail_attempts ADD CONSTRAINT mentorship_mail_status CHECK (status IN ('queued','submitted','failed','cancelled'))");
        DB::statement("ALTER TABLE mentorship_request_mail_attempts ADD CONSTRAINT mentorship_mail_identity CHECK (generation = 1 AND credential_version > 0 AND recipient = lower(trim(recipient)) AND enqueue_attempts BETWEEN 0 AND 3)");
        DB::statement("ALTER TABLE mentorship_request_mail_attempts ADD CONSTRAINT mentorship_mail_state CHECK ((status = 'queued' AND submitted_at IS NULL AND failed_at IS NULL AND cancelled_at IS NULL AND failure_stage IS NULL) OR (status = 'submitted' AND submitted_at IS NOT NULL AND failed_at IS NULL AND cancelled_at IS NULL AND failure_stage IS NULL) OR (status = 'cancelled' AND cancelled_at IS NOT NULL AND submitted_at IS NULL AND failed_at IS NULL AND failure_stage IS NULL) OR (status = 'failed' AND failed_at IS NOT NULL AND submitted_at IS NULL AND cancelled_at IS NULL AND failure_stage IN ('enqueue','submission')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_request_mail_attempts');
    }
};
