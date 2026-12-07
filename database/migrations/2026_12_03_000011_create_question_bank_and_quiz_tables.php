<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->string('storage_key', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('byte_size');
            $table->char('sha256', 64);
            $table->string('state', 64);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['storage_key'], 'stored_files_uq_1');
            $table->index(['state', 'created_at'], 'stored_files_ix_1');
            $table->index(['sha256'], 'stored_files_ix_2');
            $table->foreign(['uploaded_by'], 'stored_files_fk_1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE stored_files ADD CONSTRAINT stored_files_ck_1 CHECK (state IN (\'quarantined\',\'ready\',\'rejected\',\'deleted\'))');
        }

        Schema::create('question_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'question_categories_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE question_categories ADD CONSTRAINT question_categories_ck_1 CHECK (state IN (\'active\',\'inactive\'))');
        }

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'questions_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_ck_1 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('question_id');
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('group_id')->nullable();
            $table->string('difficulty', 64);
            $table->string('question_type', 64);
            $table->mediumText('prompt');
            $table->mediumText('explanation')->nullable();
            $table->unsignedBigInteger('prompt_file_id')->nullable();
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['question_id', 'revision'], 'question_versions_uq_1');
            $table->index(['category_id', 'difficulty', 'state'], 'question_versions_ix_1');
            $table->index(['group_id'], 'question_versions_ix_2');
            $table->foreign(['question_id'], 'question_versions_fk_1')->references(['id'])->on('questions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['category_id'], 'question_versions_fk_2')->references(['id'])->on('question_categories')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'question_versions_fk_3')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['prompt_file_id'], 'question_versions_fk_4')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE question_versions ADD CONSTRAINT question_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE question_versions ADD CONSTRAINT question_versions_ck_2 CHECK (question_type = \'single_choice\')');
            DB::statement('ALTER TABLE question_versions ADD CONSTRAINT question_versions_ck_3 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedInteger('ordinal');
            $table->mediumText('label');
            $table->boolean('is_correct');
            $table->unsignedBigInteger('file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['question_version_id', 'ordinal'], 'question_options_uq_1');
            $table->foreign(['question_version_id'], 'question_options_fk_1')->references(['id'])->on('question_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'question_options_fk_2')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE question_options ADD CONSTRAINT question_options_ck_1 CHECK (ordinal >= 1)');
        }

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cycle_id');
            $table->string('code', 100);
            $table->string('name', 255);
            $table->mediumText('description')->nullable();
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['cycle_id', 'code'], 'exams_uq_1');
            $table->unique(['id', 'cycle_id'], 'exams_uq_2');
            $table->index(['cycle_id', 'state'], 'exams_ix_1');
            $table->foreign(['cycle_id'], 'exams_fk_1')->references(['id'])->on('evaluation_cycles')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE exams ADD CONSTRAINT exams_ck_1 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('exam_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('cycle_id');
            $table->unsignedInteger('revision');
            $table->unsignedInteger('duration_seconds');
            $table->dateTime('opens_at', 6)->nullable();
            $table->dateTime('closes_at', 6)->nullable();
            $table->json('policy');
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['exam_id', 'revision'], 'exam_versions_uq_1');
            $table->unique(['id', 'cycle_id'], 'exam_versions_uq_2');
            $table->index(['cycle_id', 'state', 'opens_at'], 'exam_versions_ix_1');
            $table->foreign(['exam_id', 'cycle_id'], 'exam_versions_fk_1')->references(['id', 'cycle_id'])->on('exams')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE exam_versions ADD CONSTRAINT exam_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE exam_versions ADD CONSTRAINT exam_versions_ck_2 CHECK (duration_seconds > 0)');
            DB::statement('ALTER TABLE exam_versions ADD CONSTRAINT exam_versions_ck_3 CHECK (closes_at IS NULL OR opens_at IS NULL OR closes_at > opens_at)');
            DB::statement('ALTER TABLE exam_versions ADD CONSTRAINT exam_versions_ck_4 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('exam_version_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('group_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['exam_version_id', 'group_id'], 'exam_version_groups_uq_1');
            $table->index(['group_id'], 'exam_version_groups_ix_1');
            $table->foreign(['exam_version_id'], 'exam_version_groups_fk_1')->references(['id'])->on('exam_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'exam_version_groups_fk_2')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('exam_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('category_id');
            $table->string('difficulty', 64);
            $table->unsignedInteger('question_count');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['exam_version_id', 'category_id', 'difficulty'], 'exam_rules_uq_1');
            $table->foreign(['exam_version_id'], 'exam_rules_fk_1')->references(['id'])->on('exam_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['category_id'], 'exam_rules_fk_2')->references(['id'])->on('question_categories')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE exam_rules ADD CONSTRAINT exam_rules_ck_1 CHECK (question_count > 0)');
        }

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('cycle_id');
            $table->unsignedBigInteger('exam_version_id')->nullable();
            $table->unsignedInteger('attempt_no');
            $table->string('state', 64);
            $table->string('origin', 64);
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('deadline_at', 6)->nullable();
            $table->dateTime('finalized_at', 6)->nullable();
            $table->dateTime('last_saved_at', 6)->nullable();
            $table->unsignedInteger('lock_version');
            $table->string('legacy_resolution', 64)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['participant_id', 'attempt_no'], 'exam_attempts_uq_1');
            $table->unique(['id', 'participant_id'], 'exam_attempts_uq_2');
            $table->unique(['id', 'cycle_id'], 'exam_attempts_uq_3');
            $table->index(['state', 'deadline_at'], 'exam_attempts_ix_1');
            $table->index(['participant_id', 'state'], 'exam_attempts_ix_2');
            $table->index(['cycle_id', 'state'], 'exam_attempts_ix_3');
            $table->foreign(['participant_id', 'cycle_id'], 'exam_attempts_fk_1')->references(['id', 'cycle_id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['exam_version_id', 'cycle_id'], 'exam_attempts_fk_2')->references(['id', 'cycle_id'])->on('exam_versions')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_1 CHECK (attempt_no >= 1)');
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_2 CHECK (lock_version >= 1)');
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_3 CHECK (state IN (\'in_progress\',\'submitted\',\'expired\',\'graded\',\'published\',\'legacy_archived\'))');
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_4 CHECK (origin IN (\'native\',\'legacy\'))');
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_5 CHECK (deadline_at IS NULL OR started_at IS NULL OR deadline_at >= started_at)');
            DB::statement('ALTER TABLE exam_attempts ADD CONSTRAINT exam_attempts_ck_6 CHECK (state <> \'legacy_archived\' OR origin = \'legacy\')');
        }

        Schema::create('attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('question_version_id')->nullable();
            $table->unsignedInteger('ordinal');
            $table->mediumText('prompt');
            $table->string('category_label', 255)->nullable();
            $table->string('difficulty', 64)->nullable();
            $table->string('question_type', 64);
            $table->unsignedBigInteger('prompt_file_id')->nullable();
            $table->decimal('max_points', 18, 6);
            $table->string('snapshot_quality', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['attempt_id', 'ordinal'], 'attempt_questions_uq_1');
            $table->unique(['id', 'attempt_id'], 'attempt_questions_uq_2');
            $table->foreign(['attempt_id'], 'attempt_questions_fk_1')->references(['id'])->on('exam_attempts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['question_version_id'], 'attempt_questions_fk_2')->references(['id'])->on('question_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['prompt_file_id'], 'attempt_questions_fk_3')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attempt_questions ADD CONSTRAINT attempt_questions_ck_1 CHECK (ordinal >= 1)');
            DB::statement('ALTER TABLE attempt_questions ADD CONSTRAINT attempt_questions_ck_2 CHECK (max_points >= 0)');
        }

        Schema::create('attempt_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attempt_question_id');
            $table->unsignedInteger('ordinal');
            $table->mediumText('label');
            $table->boolean('is_correct')->nullable();
            $table->unsignedBigInteger('file_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['attempt_question_id', 'ordinal'], 'attempt_options_uq_1');
            $table->unique(['id', 'attempt_question_id'], 'attempt_options_uq_2');
            $table->foreign(['attempt_question_id'], 'attempt_options_fk_1')->references(['id'])->on('attempt_questions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'attempt_options_fk_2')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attempt_options ADD CONSTRAINT attempt_options_ck_1 CHECK (ordinal >= 1)');
        }

        Schema::create('attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('attempt_question_id');
            $table->unsignedBigInteger('selected_option_id')->nullable();
            $table->dateTime('saved_at', 6)->nullable();
            $table->unsignedInteger('answer_version');
            $table->decimal('awarded_points', 18, 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['attempt_question_id'], 'attempt_answers_uq_1');
            $table->index(['attempt_id'], 'attempt_answers_ix_1');
            $table->foreign(['attempt_question_id', 'attempt_id'], 'attempt_answers_fk_1')->references(['id', 'attempt_id'])->on('attempt_questions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['selected_option_id', 'attempt_question_id'], 'attempt_answers_fk_2')->references(['id', 'attempt_question_id'])->on('attempt_options')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE attempt_answers ADD CONSTRAINT attempt_answers_ck_1 CHECK (answer_version >= 1)');
            DB::statement('ALTER TABLE attempt_answers ADD CONSTRAINT attempt_answers_ck_2 CHECK (awarded_points IS NULL OR awarded_points >= 0)');
        }

        Schema::create('knowledge_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedInteger('question_count')->nullable();
            $table->unsignedInteger('correct_count')->nullable();
            $table->decimal('raw_score', 18, 6)->nullable();
            $table->decimal('max_score', 18, 6)->nullable();
            $table->decimal('percentage', 18, 6)->nullable();
            $table->string('grading_version', 100)->nullable();
            $table->dateTime('computed_at', 6)->nullable();
            $table->string('origin', 64);
            $table->string('quality', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['attempt_id'], 'knowledge_results_uq_1');
            $table->foreign(['attempt_id'], 'knowledge_results_fk_1')->references(['id'])->on('exam_attempts')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE knowledge_results ADD CONSTRAINT knowledge_results_ck_1 CHECK (correct_count IS NULL OR question_count IS NULL OR correct_count <= question_count)');
            DB::statement('ALTER TABLE knowledge_results ADD CONSTRAINT knowledge_results_ck_2 CHECK (max_score IS NULL OR max_score >= 0)');
            DB::statement('ALTER TABLE knowledge_results ADD CONSTRAINT knowledge_results_ck_3 CHECK (origin IN (\'native\',\'legacy\'))');
        }

        Schema::create('retake_grants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('participant_id');
            $table->unsignedBigInteger('prior_attempt_id')->nullable();
            $table->unsignedBigInteger('granted_by');
            $table->text('reason');
            $table->string('state', 64);
            $table->dateTime('expires_at', 6)->nullable();
            $table->unsignedBigInteger('consumed_attempt_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['consumed_attempt_id'], 'retake_grants_uq_1');
            $table->index(['participant_id', 'state'], 'retake_grants_ix_1');
            $table->foreign(['participant_id'], 'retake_grants_fk_1')->references(['id'])->on('evaluation_participants')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['prior_attempt_id', 'participant_id'], 'retake_grants_fk_2')->references(['id', 'participant_id'])->on('exam_attempts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['consumed_attempt_id', 'participant_id'], 'retake_grants_fk_3')->references(['id', 'participant_id'])->on('exam_attempts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['granted_by'], 'retake_grants_fk_4')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE retake_grants ADD CONSTRAINT retake_grants_ck_1 CHECK (state IN (\'granted\',\'consumed\',\'revoked\',\'expired\'))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('retake_grants');
        Schema::dropIfExists('knowledge_results');
        Schema::dropIfExists('attempt_answers');
        Schema::dropIfExists('attempt_options');
        Schema::dropIfExists('attempt_questions');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_rules');
        Schema::dropIfExists('exam_version_groups');
        Schema::dropIfExists('exam_versions');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('question_categories');
        Schema::dropIfExists('stored_files');
    }
};
