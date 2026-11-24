<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->timestampTz('occurs_at', 6)->nullable()->change();
            $table->string('resource_type')->nullable()->index();
            $table->string('thematic_area')->nullable()->index();
            $table->jsonb('type_tags')->default('[]');
            $table->jsonb('eligible_regions')->default('[]');
            $table->string('organisation')->nullable();
            $table->text('summary')->nullable();
            $table->text('status_notes')->nullable();
            $table->string('availability_status')->default('unverified');
            $table->string('submitted_by')->nullable();
            $table->date('source_date')->nullable();
            $table->timestampTz('last_verified_at')->nullable();
            $table->string('import_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('opportunities', 'resource_type')) {
            return;
        }
        // Undated resources cannot be represented by the old schema without inventing dates.
        if (\Illuminate\Support\Facades\DB::table('opportunities')->whereNull('occurs_at')->exists()) {
            throw new RuntimeException('Remove or export undated resources before rolling back the resource hub schema.');
        }
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropColumn(['resource_type', 'thematic_area', 'type_tags', 'eligible_regions', 'organisation', 'summary', 'status_notes', 'availability_status', 'submitted_by', 'source_date', 'last_verified_at', 'import_key']);
            $table->timestampTz('occurs_at', 6)->nullable(false)->change();
        });
    }
};
