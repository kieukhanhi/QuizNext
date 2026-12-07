<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'assessment_templates_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assessment_templates ADD CONSTRAINT assessment_templates_ck_1 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('assessment_template_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('template_id');
            $table->unsignedInteger('revision');
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['template_id', 'revision'], 'assessment_template_versions_uq_1');
            $table->foreign(['template_id'], 'assessment_template_versions_fk_1')->references(['id'])->on('assessment_templates')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assessment_template_versions ADD CONSTRAINT assessment_template_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE assessment_template_versions ADD CONSTRAINT assessment_template_versions_ck_2 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('assessment_criteria', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('template_version_id');
            $table->unsignedInteger('ordinal');
            $table->text('prompt');
            $table->json('scale');
            $table->decimal('weight', 18, 6)->nullable();
            $table->decimal('max_points', 18, 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['template_version_id', 'ordinal'], 'assessment_criteria_uq_1');
            $table->unique(['id', 'template_version_id'], 'assessment_criteria_uq_2');
            $table->foreign(['template_version_id'], 'assessment_criteria_fk_1')->references(['id'])->on('assessment_template_versions')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assessment_criteria ADD CONSTRAINT assessment_criteria_ck_1 CHECK (ordinal >= 1)');
            DB::statement('ALTER TABLE assessment_criteria ADD CONSTRAINT assessment_criteria_ck_2 CHECK (max_points IS NULL OR max_points >= 0)');
            DB::statement('ALTER TABLE assessment_criteria ADD CONSTRAINT assessment_criteria_ck_3 CHECK (weight IS NULL OR weight >= 0)');
        }

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('template_version_id')->nullable();
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->string('state', 64);
            $table->decimal('score', 18, 6)->nullable();
            $table->dateTime('submitted_at', 6)->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->mediumText('reviewer_comment')->nullable();
            $table->mediumText('approver_comment')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('origin', 64);
            $table->unsignedInteger('lock_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['participant_id', 'revision'], 'assessments_uq_1');
            $table->unique(['id', 'template_version_id'], 'assessments_uq_2');
            $table->index(['participant_id', 'state'], 'assessments_ix_1');
            $table->index(['reviewer_id', 'state'], 'assessments_ix_2');
            $table->foreign(['participant_id'], 'assessments_fk_1')->references(['id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['template_version_id'], 'assessments_fk_2')->references(['id'])->on('assessment_template_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['reviewer_id'], 'assessments_fk_3')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_ck_2 CHECK (lock_version >= 1)');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_ck_3 CHECK (origin IN (\'native\',\'legacy\'))');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_ck_4 CHECK (state IN (\'draft\',\'submitted\',\'approved\',\'rejected\',\'legacy_archived\'))');
        }

        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('template_version_id')->nullable();
            $table->unsignedBigInteger('criterion_id')->nullable();
            $table->unsignedInteger('ordinal');
            $table->text('prompt_snapshot');
            $table->decimal('points', 18, 6)->nullable();
            $table->text('comment')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['assessment_id', 'ordinal'], 'assessment_answers_uq_1');
            $table->foreign(['assessment_id'], 'assessment_answers_fk_1')->references(['id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assessment_id', 'template_version_id'], 'assessment_answers_fk_2')->references(['id', 'template_version_id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['criterion_id', 'template_version_id'], 'assessment_answers_fk_3')->references(['id', 'template_version_id'])->on('assessment_criteria')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE assessment_answers ADD CONSTRAINT assessment_answers_ck_1 CHECK (ordinal >= 1)');
        }

        Schema::create('performance_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedInteger('revision');
            $table->decimal('score', 18, 6);
            $table->string('state', 64);
            $table->string('source_kind', 64);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->dateTime('recorded_at', 6)->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['participant_id', 'revision'], 'performance_results_uq_1');
            $table->index(['participant_id', 'state'], 'performance_results_ix_1');
            $table->foreign(['participant_id'], 'performance_results_fk_1')->references(['id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['recorded_by'], 'performance_results_fk_2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE performance_results ADD CONSTRAINT performance_results_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE performance_results ADD CONSTRAINT performance_results_ck_2 CHECK (state IN (\'draft\',\'approved\',\'superseded\',\'legacy_archived\'))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_results');
        Schema::dropIfExists('assessment_answers');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('assessment_criteria');
        Schema::dropIfExists('assessment_template_versions');
        Schema::dropIfExists('assessment_templates');
    }
};
