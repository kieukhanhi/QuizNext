<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scoring_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'scoring_rules_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE scoring_rules ADD CONSTRAINT scoring_rules_ck_1 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('scoring_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rule_id');
            $table->unsignedInteger('revision');
            $table->string('formula_kind', 64);
            $table->json('config');
            $table->json('rounding_policy');
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['rule_id', 'revision'], 'scoring_rule_versions_uq_1');
            $table->foreign(['rule_id'], 'scoring_rule_versions_fk_1')->references(['id'])->on('scoring_rules')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE scoring_rule_versions ADD CONSTRAINT scoring_rule_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE scoring_rule_versions ADD CONSTRAINT scoring_rule_versions_ck_2 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('rating_bands', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rule_version_id');
            $table->unsignedInteger('ordinal');
            $table->string('rating_code', 64);
            $table->string('label', 160);
            $table->decimal('lower_bound', 18, 6)->nullable();
            $table->decimal('upper_bound', 18, 6)->nullable();
            $table->boolean('lower_inclusive');
            $table->boolean('upper_inclusive');
            $table->json('condition_config')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['rule_version_id', 'ordinal'], 'rating_bands_uq_1');
            $table->foreign(['rule_version_id'], 'rating_bands_fk_1')->references(['id'])->on('scoring_rule_versions')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE rating_bands ADD CONSTRAINT rating_bands_ck_1 CHECK (ordinal >= 1)');
            DB::statement('ALTER TABLE rating_bands ADD CONSTRAINT rating_bands_ck_2 CHECK (upper_bound IS NULL OR lower_bound IS NULL OR upper_bound >= lower_bound)');
        }

        Schema::create('evaluation_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('rule_version_id')->nullable();
            $table->unsignedBigInteger('knowledge_result_id')->nullable();
            $table->unsignedBigInteger('assessment_id')->nullable();
            $table->unsignedBigInteger('performance_result_id')->nullable();
            $table->json('input_snapshot');
            $table->json('intermediate_values')->nullable();
            $table->decimal('final_score', 18, 6)->nullable();
            $table->string('rating_code', 64)->nullable();
            $table->string('state', 64);
            $table->string('origin', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->unsignedInteger('lock_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['participant_id', 'revision'], 'evaluation_results_uq_1');
            $table->unique(['id', 'participant_id'], 'evaluation_results_uq_2');
            $table->index(['participant_id', 'state'], 'evaluation_results_ix_1');
            $table->index(['published_at'], 'evaluation_results_ix_2');
            $table->foreign(['participant_id'], 'evaluation_results_fk_1')->references(['id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['rule_version_id'], 'evaluation_results_fk_2')->references(['id'])->on('scoring_rule_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['knowledge_result_id'], 'evaluation_results_fk_3')->references(['id'])->on('knowledge_results')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assessment_id'], 'evaluation_results_fk_4')->references(['id'])->on('assessments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['performance_result_id'], 'evaluation_results_fk_5')->references(['id'])->on('performance_results')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE evaluation_results ADD CONSTRAINT evaluation_results_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE evaluation_results ADD CONSTRAINT evaluation_results_ck_2 CHECK (lock_version >= 1)');
            DB::statement('ALTER TABLE evaluation_results ADD CONSTRAINT evaluation_results_ck_3 CHECK (origin IN (\'native\',\'legacy\'))');
            DB::statement('ALTER TABLE evaluation_results ADD CONSTRAINT evaluation_results_ck_4 CHECK (state IN (\'incomplete\',\'draft\',\'approved\',\'published\',\'superseded\',\'legacy_archived\'))');
        }

        Schema::create('published_result_pointers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('result_id');
            $table->dateTime('published_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['participant_id'], 'published_result_pointers_uq_1');
            $table->unique(['result_id'], 'published_result_pointers_uq_2');
            $table->foreign(['participant_id'], 'published_result_pointers_fk_1')->references(['id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['result_id', 'participant_id'], 'published_result_pointers_fk_2')->references(['id', 'participant_id'])->on('evaluation_results')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('workflow_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'workflow_templates_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE workflow_templates ADD CONSTRAINT workflow_templates_ck_1 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('template_id');
            $table->unsignedInteger('revision');
            $table->json('definition');
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['template_id', 'revision'], 'workflow_versions_uq_1');
            $table->foreign(['template_id'], 'workflow_versions_fk_1')->references(['id'])->on('workflow_templates')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE workflow_versions ADD CONSTRAINT workflow_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE workflow_versions ADD CONSTRAINT workflow_versions_ck_2 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('workflow_instances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workflow_version_id');
            $table->string('resource_type', 64);
            $table->unsignedBigInteger('resource_id');
            $table->unsignedInteger('resource_revision');
            $table->unsignedBigInteger('cycle_id')->nullable();
            $table->string('state', 64);
            $table->unsignedInteger('current_step')->nullable();
            $table->unsignedInteger('lock_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['resource_type', 'resource_id', 'resource_revision'], 'workflow_instances_uq_1');
            $table->index(['state', 'current_step'], 'workflow_instances_ix_1');
            $table->index(['cycle_id'], 'workflow_instances_ix_2');
            $table->foreign(['workflow_version_id'], 'workflow_instances_fk_1')->references(['id'])->on('workflow_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['cycle_id'], 'workflow_instances_fk_2')->references(['id'])->on('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE workflow_instances ADD CONSTRAINT workflow_instances_ck_1 CHECK (lock_version >= 1)');
            DB::statement('ALTER TABLE workflow_instances ADD CONSTRAINT workflow_instances_ck_2 CHECK (state IN (\'pending\',\'approved\',\'rejected\',\'cancelled\'))');
        }

        Schema::create('workflow_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('instance_id');
            $table->unsignedInteger('sequence_no');
            $table->unsignedInteger('step_no');
            $table->unsignedBigInteger('actor_id');
            $table->string('decision', 64);
            $table->text('reason')->nullable();
            $table->dateTime('acted_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['instance_id', 'sequence_no'], 'workflow_actions_uq_1');
            $table->foreign(['instance_id'], 'workflow_actions_fk_1')->references(['id'])->on('workflow_instances')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['actor_id'], 'workflow_actions_fk_2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE workflow_actions ADD CONSTRAINT workflow_actions_ck_1 CHECK (sequence_no >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_actions');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflow_templates');
        Schema::dropIfExists('published_result_pointers');
        Schema::dropIfExists('evaluation_results');
        Schema::dropIfExists('rating_bands');
        Schema::dropIfExists('scoring_rule_versions');
        Schema::dropIfExists('scoring_rules');
    }
};
