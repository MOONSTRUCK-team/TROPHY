<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('industry_domains', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->boolean('active')->default(true);
            $t->timestampsTz();
        });
        Schema::table('startup_profiles', fn (Blueprint $t) => $t->foreignId('industry_domain_id')->nullable()->constrained()->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('startup_profiles', fn (Blueprint $t) => $t->dropConstrainedForeignId('industry_domain_id'));
        Schema::dropIfExists('industry_domains');
    }
};
