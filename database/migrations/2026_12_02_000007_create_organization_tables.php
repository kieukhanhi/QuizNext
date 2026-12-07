<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'org_units_uq_1');
            $table->index(['parent_id', 'state'], 'org_units_ix_1');
            $table->foreign(['parent_id'], 'org_units_fk_1')->references(['id'])->on('org_units')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE org_units ADD CONSTRAINT org_units_ck_1 CHECK (state IN (\'active\',\'inactive\'))');
        }

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'positions_uq_1');

        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE positions ADD CONSTRAINT positions_ck_1 CHECK (state IN (\'active\',\'inactive\'))');
        }

        Schema::create('employee_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('name', 255);
            $table->unsignedInteger('level')->nullable();
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'employee_groups_uq_1');

        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE employee_groups ADD CONSTRAINT employee_groups_ck_1 CHECK (state IN (\'active\',\'inactive\'))');
        }

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('full_name', 255);
            $table->unsignedBigInteger('org_unit_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedBigInteger('group_id')->nullable();
            $table->string('location', 255)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('phone', 32)->nullable();
            $table->binary('identity_document', 1024)->nullable();
            $table->text('address')->nullable();
            $table->string('employment_status', 64);
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'employees_uq_1');
            $table->index(['org_unit_id', 'employment_status'], 'employees_ix_1');
            $table->index(['group_id', 'employment_status'], 'employees_ix_2');
            $table->index(['position_id'], 'employees_ix_3');
            $table->index(['full_name'], 'employees_ix_4');
            $table->foreign(['org_unit_id'], 'employees_fk_1')->references(['id'])->on('org_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['position_id'], 'employees_fk_2')->references(['id'])->on('positions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['group_id'], 'employees_fk_3')->references(['id'])->on('employee_groups')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_ck_1 CHECK (ended_on IS NULL OR started_on IS NULL OR ended_on >= started_on)');
        }

        Schema::create('employee_manager_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('manager_id');
            $table->string('relation_type', 64);
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_until', 6)->nullable();
            $table->string('source_quality', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['employee_id', 'relation_type', 'valid_from'], 'employee_manager_links_uq_1');
            $table->index(['manager_id', 'relation_type', 'valid_until'], 'employee_manager_links_ix_1');
            $table->index(['employee_id', 'valid_until'], 'employee_manager_links_ix_2');
            $table->foreign(['employee_id'], 'employee_manager_links_fk_1')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['manager_id'], 'employee_manager_links_fk_2')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE employee_manager_links ADD CONSTRAINT employee_manager_links_ck_1 CHECK (valid_until IS NULL OR valid_until > valid_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_manager_links');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('employee_groups');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('org_units');
    }
};
