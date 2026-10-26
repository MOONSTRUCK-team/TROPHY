<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OpportunityLifecycleTest extends TestCase
{
    use DatabaseMigrations;

    public function test_opportunities_have_durable_lifecycle_and_activity_storage(): void
    {
        $this->assertSame('trophy_testing', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasTable('opportunities'), 'Opportunities must have persisted lifecycle storage.');
        $this->assertTrue(Schema::hasColumns('opportunities', ['status', 'occurs_at', 'published_at', 'archived_from_status', 'content_version']));
        $this->assertTrue(Schema::hasColumns('admin_action_logs', ['target_type', 'target_id', 'target_label', 'target_snapshot']));
    }
}
