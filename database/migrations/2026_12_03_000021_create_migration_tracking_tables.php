<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64);
            $table->char('snapshot_digest', 64);
            $table->string('mapping_version', 64);
            $table->string('state', 64);
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('finished_at', 6)->nullable();
            $table->json('stats')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['source_system', 'snapshot_digest', 'mapping_version'], 'migration_runs_uq_1');
            $table->index('state', 'migration_runs_ix_1');
        });

        Schema::create('legacy_id_maps', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64);
            $table->string('source_table', 64);
            $table->string('source_key', 180);
            $table->string('target_table', 64);
            $table->string('target_slot', 100);
            $table->unsignedBigInteger('target_id');
            $table->char('source_digest', 64);
            $table->unsignedBigInteger('run_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['source_system', 'source_table', 'source_key', 'target_table', 'target_slot'], 'legacy_id_maps_uq_1');
            $table->index(['target_table', 'target_id'], 'legacy_id_maps_ix_1');
            $table->index('run_id', 'legacy_id_maps_ix_2');
            $table->foreign('run_id', 'legacy_id_maps_fk_1')->references('id')->on('migration_runs')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_id_maps');
        Schema::dropIfExists('migration_runs');
    }
};
