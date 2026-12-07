<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('period_no');
            $table->string('name', 255);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->json('completion_policy')->nullable();
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['year', 'period_no'], 'passport_periods_uq_1');
            $table->index(['state', 'starts_at'], 'passport_periods_ix_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE passport_periods ADD CONSTRAINT passport_periods_ck_1 CHECK (period_no >= 1)');
            DB::statement('ALTER TABLE passport_periods ADD CONSTRAINT passport_periods_ck_2 CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)');
            DB::statement('ALTER TABLE passport_periods ADD CONSTRAINT passport_periods_ck_3 CHECK (state IN (\'draft\',\'active\',\'closed\',\'archived\'))');
        }

        Schema::create('passport_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'passport_tasks_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE passport_tasks ADD CONSTRAINT passport_tasks_ck_1 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('passport_task_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->unsignedInteger('revision');
            $table->string('name', 255);
            $table->mediumText('description')->nullable();
            $table->text('note')->nullable();
            $table->boolean('feedback_required')->nullable();
            $table->unsignedBigInteger('assigned_admin_id')->nullable();
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['task_id', 'revision'], 'passport_task_versions_uq_1');
            $table->foreign(['task_id'], 'passport_task_versions_fk_1')->references(['id'])->on('passport_tasks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['assigned_admin_id'], 'passport_task_versions_fk_2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE passport_task_versions ADD CONSTRAINT passport_task_versions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE passport_task_versions ADD CONSTRAINT passport_task_versions_ck_2 CHECK (state IN (\'draft\',\'published\',\'retired\'))');
        }

        Schema::create('passport_period_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('period_id');
            $table->unsignedBigInteger('task_version_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['period_id', 'task_version_id'], 'passport_period_tasks_uq_1');
            $table->index(['task_version_id'], 'passport_period_tasks_ix_1');
            $table->foreign(['period_id'], 'passport_period_tasks_fk_1')->references(['id'])->on('passport_periods')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['task_version_id'], 'passport_period_tasks_fk_2')->references(['id'])->on('passport_task_versions')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('passport_task_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_version_id');
            $table->unsignedBigInteger('group_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['task_version_id', 'group_id'], 'passport_task_groups_uq_1');
            $table->index(['group_id'], 'passport_task_groups_ix_1');
            $table->foreign(['task_version_id'], 'passport_task_groups_fk_1')->references(['id'])->on('passport_task_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'passport_task_groups_fk_2')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('passport_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('period_task_id');
            $table->unsignedInteger('revision');
            $table->string('task_name', 255);
            $table->mediumText('comment')->nullable();
            $table->date('completed_on')->nullable();
            $table->string('state', 64);
            $table->dateTime('submitted_at', 6)->nullable();
            $table->string('origin', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['employee_id', 'period_task_id', 'revision'], 'passport_submissions_uq_1');
            $table->index(['period_task_id', 'state'], 'passport_submissions_ix_1');
            $table->index(['employee_id', 'state'], 'passport_submissions_ix_2');
            $table->foreign(['employee_id'], 'passport_submissions_fk_1')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['period_task_id'], 'passport_submissions_fk_2')->references(['id'])->on('passport_period_tasks')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE passport_submissions ADD CONSTRAINT passport_submissions_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE passport_submissions ADD CONSTRAINT passport_submissions_ck_2 CHECK (state IN (\'draft\',\'submitted\',\'confirmed\',\'rejected\',\'legacy_archived\'))');
            DB::statement('ALTER TABLE passport_submissions ADD CONSTRAINT passport_submissions_ck_3 CHECK (origin IN (\'native\',\'legacy\'))');
        }

        Schema::create('passport_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('submission_id');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->text('body');
            $table->dateTime('posted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['submission_id', 'posted_at'], 'passport_feedback_ix_1');
            $table->foreign(['submission_id'], 'passport_feedback_fk_1')->references(['id'])->on('passport_submissions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['author_id'], 'passport_feedback_fk_2')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('passport_submission_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('submission_id');
            $table->unsignedBigInteger('file_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['submission_id', 'file_id'], 'passport_submission_files_uq_1');
            $table->foreign(['submission_id'], 'passport_submission_files_fk_1')->references(['id'])->on('passport_submissions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['file_id'], 'passport_submission_files_fk_2')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->unsignedInteger('revision');
            $table->string('subject', 255);
            $table->mediumText('body');
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code', 'revision'], 'notification_templates_uq_1');
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE notification_templates ADD CONSTRAINT notification_templates_ck_1 CHECK (revision >= 1)');
            DB::statement('ALTER TABLE notification_templates ADD CONSTRAINT notification_templates_ck_2 CHECK (state IN (\'draft\',\'active\',\'retired\'))');
        }

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('event_key', 180);
            $table->json('payload');
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'event_key'], 'notifications_uq_1');
            $table->index(['user_id', 'read_at', 'created_at'], 'notifications_ix_1');
            $table->foreign(['user_id'], 'notifications_fk_1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['template_id'], 'notifications_fk_2')->references(['id'])->on('notification_templates')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('notification_id');
            $table->string('channel', 64);
            $table->string('dedupe_key', 180);
            $table->string('state', 64);
            $table->unsignedInteger('attempt_count');
            $table->dateTime('sent_at', 6)->nullable();
            $table->string('provider_ref', 255)->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['dedupe_key'], 'notification_deliveries_uq_1');
            $table->index(['state', 'created_at'], 'notification_deliveries_ix_1');
            $table->index(['notification_id'], 'notification_deliveries_ix_2');
            $table->foreign(['notification_id'], 'notification_deliveries_fk_1')->references(['id'])->on('notifications')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE notification_deliveries ADD CONSTRAINT notification_deliveries_ck_1 CHECK (state IN (\'queued\',\'sending\',\'sent\',\'failed\',\'unknown\'))');
        }

        Schema::create('support_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('group_id')->nullable();
            $table->json('sender_snapshot')->nullable();
            $table->text('body');
            $table->string('state', 64);
            $table->dateTime('submitted_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['state', 'submitted_at'], 'support_feedback_ix_1');
            $table->index(['employee_id'], 'support_feedback_ix_2');
            $table->foreign(['employee_id'], 'support_feedback_fk_1')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'support_feedback_fk_2')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->mediumText('body')->nullable();
            $table->unsignedBigInteger('video_file_id')->nullable();
            $table->string('state', 64);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['state', 'published_at'], 'help_articles_ix_1');
            $table->foreign(['video_file_id'], 'help_articles_fk_1')->references(['id'])->on('stored_files')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE help_articles ADD CONSTRAINT help_articles_ck_1 CHECK (state IN (\'draft\',\'published\',\'archived\'))');
        }

        Schema::create('help_article_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('group_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['article_id', 'group_id'], 'help_article_groups_uq_1');
            $table->index(['group_id'], 'help_article_groups_ix_1');
            $table->foreign(['article_id'], 'help_article_groups_fk_1')->references(['id'])->on('help_articles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'help_article_groups_fk_2')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_article_groups');
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('support_feedback');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('passport_submission_files');
        Schema::dropIfExists('passport_feedback');
        Schema::dropIfExists('passport_submissions');
        Schema::dropIfExists('passport_task_groups');
        Schema::dropIfExists('passport_period_tasks');
        Schema::dropIfExists('passport_task_versions');
        Schema::dropIfExists('passport_tasks');
        Schema::dropIfExists('passport_periods');
    }
};
