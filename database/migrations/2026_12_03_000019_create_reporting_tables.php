<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_projections', function (Blueprint $table) {
            $table->id();
            $table->string('projection_type', 64);
            $table->string('resource_key', 160);
            $table->foreignId('cycle_id')->nullable()->constrained('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedInteger('source_revision');
            $table->json('payload');
            $table->dateTime('projected_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['projection_type', 'resource_key']);
            $table->index(['projection_type', 'cycle_id', 'projected_at'], 'report_projection_lookup');
        });
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('cycle_id')->nullable()->constrained('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
            $table->string('report_type', 64);
            $table->json('filters');
            $table->json('snapshot_ref');
            $table->string('state', 64);
            $table->foreignId('file_id')->nullable()->constrained('stored_files')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['requested_by', 'state']);
            $table->index(['state', 'expires_at']);
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_state_ck CHECK (state IN ('queued','running','ready','failed','expired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('report_projections');
    }
};
