<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_invitations', function (Blueprint $t) {
            $t->id();
            $t->string('purpose');
            $t->string('email');
            $t->string('full_name');
            $t->text('internal_notes')->nullable();
            $t->foreignId('authorizing_admin_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('target_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('mentor_profile_id')->nullable()->constrained()->restrictOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->unsignedBigInteger('generation')->default(1);
            $t->timestampTz('expires_at');
            $t->timestampTz('accepted_at')->nullable();
            $t->timestampTz('activated_at')->nullable();
            $t->timestampTz('cancelled_at')->nullable();
            $t->timestampsTz();
        });
        DB::statement("ALTER TABLE mentor_invitations ADD CONSTRAINT mentor_invitations_purpose_check CHECK (purpose IN ('invitation', 'activation'))");
        DB::statement('ALTER TABLE mentor_invitations ADD CONSTRAINT mentor_invitations_identity_check CHECK (email = lower(trim(email)) AND generation > 0)');
        // Expiry is checked at use time. An expired open row must be explicitly regenerated or cancelled.
        DB::statement('CREATE UNIQUE INDEX mentor_invitations_open_recipient_unique ON mentor_invitations (email, purpose) WHERE accepted_at IS NULL AND activated_at IS NULL AND cancelled_at IS NULL');

        Schema::table('admin_action_logs', function (Blueprint $t) {
            $t->foreignId('invitation_id')->nullable()->constrained('mentor_invitations')->restrictOnDelete();
            $t->foreignId('performed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('reviewed_content_version')->nullable();
            $t->unsignedBigInteger('review_cycle')->nullable();
            $t->text('mentor_message')->nullable();
        });
        DB::statement('ALTER TABLE admin_action_logs ALTER COLUMN target_user_id DROP NOT NULL');
        // Keep every historic account/recovery subject and issuance reference intact.
        DB::statement("ALTER TABLE admin_action_logs ADD CONSTRAINT admin_action_logs_subject_check CHECK (target_user_id IS NOT NULL OR (invitation_id IS NOT NULL AND action LIKE 'mentor_%'))");

        Schema::create('mentor_mail_attempts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('mentor_profile_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('invitation_id')->nullable()->constrained('mentor_invitations')->restrictOnDelete();
            $t->foreignId('audit_id')->nullable()->constrained('admin_action_logs')->restrictOnDelete();
            $t->string('event_type');
            $t->string('event_key');
            $t->unsignedBigInteger('generation');
            $t->unsignedBigInteger('review_cycle')->nullable();
            $t->unsignedInteger('credential_version')->nullable();
            $t->string('recipient');
            $t->string('status')->default('queued');
            $t->timestampTz('submitted_at')->nullable();
            $t->timestampTz('failed_at')->nullable();
            $t->timestampTz('cancelled_at')->nullable();
            $t->timestampsTz();
            $t->unique(['event_key', 'recipient']);
            $t->index(['user_id', 'event_type', 'created_at']);
        });
        DB::statement("ALTER TABLE mentor_mail_attempts ADD CONSTRAINT mentor_mail_attempts_type_check CHECK (event_type IN ('approval', 'rejection', 'changes_requested', 'pending_review', 'invitation', 'activation'))");
        DB::statement("ALTER TABLE mentor_mail_attempts ADD CONSTRAINT mentor_mail_attempts_status_check CHECK (status IN ('queued', 'submitted', 'failed', 'cancelled'))");
        DB::statement('ALTER TABLE mentor_mail_attempts ADD CONSTRAINT mentor_mail_attempts_recipient_check CHECK (recipient = lower(trim(recipient)) AND generation > 0)');
        DB::statement("ALTER TABLE mentor_mail_attempts ADD CONSTRAINT mentor_mail_attempts_subject_check CHECK ((event_type IN ('invitation', 'activation') AND invitation_id IS NOT NULL) OR (event_type = 'pending_review' AND user_id IS NOT NULL AND mentor_profile_id IS NOT NULL AND review_cycle IS NOT NULL) OR (event_type IN ('approval', 'rejection', 'changes_requested') AND user_id IS NOT NULL AND mentor_profile_id IS NOT NULL AND audit_id IS NOT NULL AND review_cycle IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_mail_attempts');
        // Refuse rollback if invitation-only history exists; never delete audit history to make it fit.
        DB::statement('ALTER TABLE admin_action_logs ALTER COLUMN target_user_id SET NOT NULL');
        DB::statement('ALTER TABLE admin_action_logs DROP CONSTRAINT admin_action_logs_subject_check');
        Schema::table('admin_action_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('invitation_id');
            $t->dropConstrainedForeignId('performed_by');
            $t->dropColumn(['reviewed_content_version', 'review_cycle', 'mentor_message']);
        });
        Schema::dropIfExists('mentor_invitations');
    }
};
