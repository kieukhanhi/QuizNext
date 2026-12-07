<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->dateTime('locked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'evaluation_cycles_uq_1');
            $table->index(['state', 'starts_at'], 'evaluation_cycles_ix_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE evaluation_cycles ADD CONSTRAINT evaluation_cycles_ck_1 CHECK (state IN (\'draft\',\'scheduled\',\'active\',\'reviewing\',\'completed\',\'archived\'))');
            DB::statement('ALTER TABLE evaluation_cycles ADD CONSTRAINT evaluation_cycles_ck_2 CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)');
        }

        Schema::create('cycle_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cycle_id');
            $table->unsignedInteger('revision');
            $table->json('config');
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['cycle_id', 'revision'], 'cycle_versions_uq_1');
            $table->unique(['id', 'cycle_id'], 'cycle_versions_uq_2');
            $table->foreign(['cycle_id'], 'cycle_versions_fk_1')->references(['id'])->on('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE cycle_versions ADD CONSTRAINT cycle_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE cycle_versions ADD CONSTRAINT cycle_versions_ck_2 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('evaluation_participants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cycle_id');
            $table->unsignedBigInteger('cycle_version_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('group_id')->nullable();
            $table->json('scope_snapshot');
            $table->string('eligibility_state', 64);
            $table->string('eligibility_reason', 255)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['cycle_id', 'employee_id'], 'evaluation_participants_uq_1');
            $table->unique(['id', 'cycle_id'], 'evaluation_participants_uq_2');
            $table->index(['employee_id', 'cycle_id'], 'evaluation_participants_ix_1');
            $table->index(['cycle_id', 'group_id', 'eligibility_state'], 'evaluation_participants_ix_2');
            $table->foreign(['cycle_id'], 'evaluation_participants_fk_1')->references(['id'])->on('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['cycle_version_id', 'cycle_id'], 'evaluation_participants_fk_2')->references(['id', 'cycle_id'])->on('cycle_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['employee_id'], 'evaluation_participants_fk_3')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'evaluation_participants_fk_4')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE evaluation_participants ADD CONSTRAINT evaluation_participants_ck_1 CHECK (eligibility_state IN (\'pending\',\'eligible\',\'exempt\',\'ineligible\',\'unknown\'))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_participants');
        Schema::dropIfExists('cycle_versions');
        Schema::dropIfExists('evaluation_cycles');
    }
};
