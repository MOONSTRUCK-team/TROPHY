<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->string('category');
            $t->text('description');
            $t->string('source');
            $t->text('external_link');
            $t->timestampTz('occurs_at', 6);
            $t->string('status')->default('draft');
            $t->unsignedBigInteger('content_version')->default(1);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('published_at', 6)->nullable();
            $t->timestampTz('archived_at', 6)->nullable();
            $t->foreignId('archived_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('archived_from_status')->nullable();
            $t->text('archive_reason')->nullable();
            $t->timestampsTz(6);
            $t->index(['status', 'occurs_at', 'id']);
            $t->index(['status', 'category', 'occurs_at', 'id']);
        });
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_category_check CHECK (category IN ('funding', 'event', 'program'))");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_status_check CHECK (status IN ('draft', 'published', 'archived') AND content_version > 0)");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_lifecycle_check CHECK (
            (status = 'draft' AND published_at IS NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'published' AND published_at IS NOT NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'archived' AND archived_at IS NOT NULL AND archived_by IS NOT NULL AND archive_reason IS NOT NULL AND length(trim(archive_reason)) > 0 AND archived_from_status IS NOT NULL
                AND ((archived_from_status = 'draft' AND published_at IS NULL) OR (archived_from_status = 'published' AND published_at IS NOT NULL)))
        )");
        Schema::table('admin_action_logs', function (Blueprint $t) {
            $t->string('target_type')->nullable();
            // Deliberately no content FK: history survives permanent deletion.
            $t->unsignedBigInteger('target_id')->nullable();
            $t->string('target_label', 200)->nullable();
            $t->jsonb('target_snapshot')->nullable();
            $t->index(['target_type', 'target_id', 'created_at']);
        });
        DB::statement('ALTER TABLE admin_action_logs DROP CONSTRAINT admin_action_logs_subject_check');
        DB::statement("ALTER TABLE admin_action_logs ADD CONSTRAINT admin_action_logs_subject_check CHECK (
            (target_type IS NULL AND target_id IS NULL AND target_label IS NULL AND target_snapshot IS NULL
                AND (target_user_id IS NOT NULL OR (invitation_id IS NOT NULL AND action LIKE 'mentor_%')))
            OR (target_type IS NOT NULL AND target_type = 'opportunity' AND target_id IS NOT NULL AND target_id > 0
                AND target_label IS NOT NULL AND length(trim(target_label)) > 0
                AND target_snapshot IS NOT NULL AND jsonb_typeof(target_snapshot) = 'object'
                AND target_user_id IS NULL AND invitation_id IS NULL)
        )");
    }

    public function down(): void
    {
        // Refuse a lossy rollback while durable opportunity history exists.
        DB::statement('ALTER TABLE admin_action_logs DROP CONSTRAINT admin_action_logs_subject_check');
        DB::statement("ALTER TABLE admin_action_logs ADD CONSTRAINT admin_action_logs_subject_check CHECK (target_user_id IS NOT NULL OR (invitation_id IS NOT NULL AND action LIKE 'mentor_%'))");
        Schema::table('admin_action_logs', function (Blueprint $t) {
            $t->dropIndex(['target_type', 'target_id', 'created_at']);
            $t->dropColumn(['target_type', 'target_id', 'target_label', 'target_snapshot']);
        });
        Schema::dropIfExists('opportunities');
    }
};
