<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_archives', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('run_id');
            $table->string('source_table', 64);
            $table->string('source_key', 180);
            $table->char('source_digest', 64);
            $table->string('protected_ref', 255);
            $table->string('reason_code', 64);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['run_id', 'source_table', 'source_key'], 'legacy_archives_uq_1');
            $table->foreign('run_id', 'legacy_archives_fk_1')->references('id')->on('migration_runs')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_archives');
    }
};
