<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('login', 100);
            $table->string('email', 254)->nullable();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('password', 255)->nullable();
            $table->string('state', 64);
            $table->boolean('password_reset_required');
            $table->unsignedInteger('auth_version');
            $table->dateTime('last_login_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['employee_id'], 'users_uq_1');
            $table->unique(['login'], 'users_uq_2');
            $table->unique(['email'], 'users_uq_3');
            $table->index(['state'], 'users_ix_1');
            $table->index(['email'], 'users_ix_2');
            $table->foreign(['employee_id'], 'users_fk_1')->references(['id'])->on('employees')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_ck_1 CHECK (state IN (\'pending\',\'active\',\'disabled\'))');
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_ck_2 CHECK (auth_version >= 1)');
        }

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64);
            $table->string('name', 160);
            $table->string('state', 64);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'roles_uq_1');

        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE roles ADD CONSTRAINT roles_ck_1 CHECK (state IN (\'active\',\'inactive\'))');
        }

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 120);
            $table->string('description', 255)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['code'], 'permissions_uq_1');

        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['role_id', 'permission_id'], 'role_permissions_uq_1');
            $table->index(['permission_id'], 'role_permissions_ix_1');
            $table->foreign(['role_id'], 'role_permissions_fk_1')->references(['id'])->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['permission_id'], 'role_permissions_fk_2')->references(['id'])->on('permissions')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('user_role_grants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->string('scope_type', 64);
            $table->unsignedBigInteger('org_unit_id')->nullable();
            $table->string('scope_key', 100);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_until', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'role_id', 'scope_key', 'valid_from'], 'user_role_grants_uq_1');
            $table->index(['user_id', 'revoked_at', 'valid_until'], 'user_role_grants_ix_1');
            $table->index(['role_id'], 'user_role_grants_ix_2');
            $table->index(['org_unit_id'], 'user_role_grants_ix_3');
            $table->foreign(['user_id'], 'user_role_grants_fk_1')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['role_id'], 'user_role_grants_fk_2')->references(['id'])->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['org_unit_id'], 'user_role_grants_fk_3')->references(['id'])->on('org_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['granted_by'], 'user_role_grants_fk_4')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE user_role_grants ADD CONSTRAINT user_role_grants_ck_1 CHECK (scope_type IN (\'self\',\'assigned\',\'supervised\',\'organization\'))');
            DB::statement('ALTER TABLE user_role_grants ADD CONSTRAINT user_role_grants_ck_2 CHECK (valid_until IS NULL OR valid_until > valid_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_role_grants');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
    }
};
