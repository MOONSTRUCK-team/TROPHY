<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentorship_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('mentor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('mentor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('support_type_id')->constrained()->restrictOnDelete();
            $table->text('message');
            $table->string('status')->default('pending');
            $table->timestampTz('reminder_due_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('reminder_reserved_at', 6)->nullable();
            $table->timestampTz('responded_at', 6)->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('decline_note')->nullable();
            $table->timestampTz('cancelled_at', 6)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('expired_at', 6)->nullable();
            $table->timestampsTz(6);
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'reminder_due_at']);
            $table->index(['requester_id', 'created_at', 'id']);
            $table->index(['mentor_user_id', 'created_at', 'id']);
        });
        DB::statement("ALTER TABLE mentorship_requests ADD CONSTRAINT mentorship_requests_state_check CHECK (status IN ('pending','accepted','declined','cancelled','expired'))");
        DB::statement('ALTER TABLE mentorship_requests ADD CONSTRAINT mentorship_requests_message_check CHECK (char_length(message) BETWEEN 1 AND 2000 AND char_length(btrim(message)) > 0)');
        DB::statement('ALTER TABLE mentorship_requests ADD CONSTRAINT mentorship_requests_deadline_check CHECK (reminder_due_at > created_at AND expires_at > reminder_due_at AND requester_id <> mentor_user_id)');
        DB::statement("CREATE UNIQUE INDEX mentorship_requests_one_pending_pair ON mentorship_requests (requester_id, mentor_profile_id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorship_requests');
    }
};
