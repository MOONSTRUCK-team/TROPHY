<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->foreignId('issuance_id')->nullable()->constrained('admin_action_logs');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_password_reset_tokens');
    }
};
