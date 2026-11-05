<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('startup_profile_industry_domain', function (Blueprint $table) {
            $table->foreignId('startup_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('industry_domain_id')->constrained()->restrictOnDelete();
            $table->primary(['startup_profile_id', 'industry_domain_id']);
        });
        DB::table('startup_profile_industry_domain')->insertUsing(
            ['startup_profile_id', 'industry_domain_id'],
            DB::table('startup_profiles')->select('id', 'industry_domain_id')->whereNotNull('industry_domain_id')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('startup_profile_industry_domain');
    }
};
