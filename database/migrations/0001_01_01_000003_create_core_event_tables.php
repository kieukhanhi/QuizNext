<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->char('event_uuid', 36)->unique();
            $table->dateTime('occurred_at', 6);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_kind', 64);
            $table->string('action', 120);
            $table->string('resource_type', 64);
            $table->string('resource_id', 100)->nullable();
            $table->unsignedBigInteger('cycle_id')->nullable();
            $table->string('outcome', 64);
            $table->string('reason_code', 64)->nullable();
            $table->char('correlation_id', 36)->index();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['actor_id', 'occurred_at']);
            $table->index(['resource_type', 'resource_id', 'occurred_at'], 'audit_resource_time');
            $table->index(['cycle_id', 'occurred_at']);
        });

        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->char('event_uuid', 36)->unique();
            $table->string('event_type', 120);
            $table->unsignedInteger('schema_version');
            $table->string('aggregate_type', 64);
            $table->string('aggregate_id', 100);
            $table->unsignedInteger('aggregate_revision')->nullable();
            $table->json('payload');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('available_at', 6);
            $table->dateTime('lease_until', 6)->nullable();
            $table->char('lease_token', 36)->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->unsignedInteger('attempt_count');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['published_at', 'available_at', 'lease_until'], 'outbox_pending');
            $table->index(['aggregate_type', 'aggregate_id']);
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE outbox_events ADD CONSTRAINT chk_outbox_schema_version CHECK (schema_version >= 1)');
        }

        Schema::create('processed_events', function (Blueprint $table) {
            $table->id();
            $table->char('event_uuid', 36);
            $table->string('handler', 120);
            $table->dateTime('processed_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['event_uuid', 'handler']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_events');
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('audit_logs');
    }
};
