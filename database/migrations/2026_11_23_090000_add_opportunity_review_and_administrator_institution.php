<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('institution')->nullable());
        Schema::table('opportunities', function (Blueprint $t) {
            $t->timestampTz('submitted_at')->nullable();
            $t->timestampTz('reviewed_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('review_message')->nullable();
        });
        DB::statement('ALTER TABLE opportunities DROP CONSTRAINT opportunities_status_check');
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_status_check CHECK (status IN ('draft', 'pending', 'rejected', 'published', 'archived') AND content_version > 0)");
        DB::statement('ALTER TABLE opportunities DROP CONSTRAINT opportunities_lifecycle_check');
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_lifecycle_check CHECK (
            (status IN ('draft', 'pending', 'rejected') AND published_at IS NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'published' AND published_at IS NOT NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'archived' AND archived_at IS NOT NULL AND archive_reason IS NOT NULL AND length(trim(archive_reason)) > 0
                AND ((archived_from_status = 'draft' AND published_at IS NULL) OR (archived_from_status = 'published' AND published_at IS NOT NULL)))
        )");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_review_check CHECK (
            (status NOT IN ('pending', 'rejected') OR submitted_at IS NOT NULL)
            AND (status <> 'pending' OR (reviewed_at IS NULL AND reviewed_by IS NULL))
            AND (status <> 'rejected' OR (reviewed_at IS NOT NULL AND reviewed_by IS NOT NULL AND review_message IS NOT NULL AND length(trim(review_message)) > 0))
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE opportunities DROP CONSTRAINT opportunities_review_check');
        DB::statement('ALTER TABLE opportunities DROP CONSTRAINT opportunities_lifecycle_check');
        DB::statement('ALTER TABLE opportunities DROP CONSTRAINT opportunities_status_check');
        DB::table('opportunities')->whereIn('status', ['pending', 'rejected'])->update(['status' => 'draft']);
        DB::statement("UPDATE opportunities SET archived_by = created_by WHERE status = 'archived' AND archived_by IS NULL");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_status_check CHECK (status IN ('draft', 'published', 'archived') AND content_version > 0)");
        DB::statement("ALTER TABLE opportunities ADD CONSTRAINT opportunities_lifecycle_check CHECK (
            (status = 'draft' AND published_at IS NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'published' AND published_at IS NOT NULL AND archived_at IS NULL AND archived_by IS NULL AND archived_from_status IS NULL AND archive_reason IS NULL)
            OR (status = 'archived' AND archived_at IS NOT NULL AND archived_by IS NOT NULL AND archive_reason IS NOT NULL AND length(trim(archive_reason)) > 0 AND archived_from_status IS NOT NULL
                AND ((archived_from_status = 'draft' AND published_at IS NULL) OR (archived_from_status = 'published' AND published_at IS NOT NULL)))
        )");
        Schema::table('opportunities', function (Blueprint $t) {
            $t->dropForeign(['reviewed_by']);
            $t->dropColumn(['submitted_at', 'reviewed_at', 'reviewed_by', 'review_message']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('institution'));
    }
};
