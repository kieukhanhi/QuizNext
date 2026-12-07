<?php

namespace App\Modules\Identity\Application;

use App\Shared\Infrastructure\AuditWriter;
use App\Modules\Identity\Application\ProductionWebAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class BootstrapAdministrator
{
    public function allowsLocalMysql(): bool
    {
        return app()->environment('local')
            && config('quiznext.allow_local_mysql_uat') === true
            && config('database.default') === 'mysql'
            && config('database.connections.mysql.driver') === 'mysql'
            && config('database.connections.mysql.host') === '127.0.0.1'
            && config('database.connections.mysql.database') === 'quiznext_uat'
            && in_array(config('database.connections.mysql.port'), [3306, '3306'], true)
            && in_array(config('database.connections.mysql.username'), ['root', 'quiznext_uat'], true)
            && empty(config('database.connections.mysql.url'))
            && empty(config('database.connections.mysql.unix_socket'))
            && empty(config('database.connections.mysql.read'))
            && empty(config('database.connections.mysql.write'));
    }

    public function create(string $login, string $password): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $connection = config('database.default');
        $database = config('database.connections.'.$connection.'.database');
        $url = config('database.connections.'.$connection.'.url');
        $safe = $connection === 'sqlite' && ($database === ':memory:' || $database === database_path('database.sqlite'));
        $ci = app()->environment('testing') && $connection === 'mysql' && $database === 'quiznext_ci' && config('database.connections.mysql.host') === '127.0.0.1' && config('database.connections.mysql.username') === 'quiznext_ci' && getenv('QUIZNEXT_ALLOW_MYSQL_TESTS') === '1';
        $localMysql = $this->allowsLocalMysql();
        abort_unless(empty($url) && ($safe || $ci || $localMysql), 403, 'Refusing bootstrap on a non-isolated database.');
        if ($localMysql) {
            $server = DB::selectOne('SELECT DATABASE() AS db_name, VERSION() AS server_version');
            abort_unless($server !== null && $server->db_name === 'quiznext_uat'
                && is_string($server->server_version) && preg_match('/^8\.4\./', $server->server_version) === 1
                && ! str_contains(strtolower($server->server_version), 'mariadb'), 403, 'MySQL 8.4 local UAT only.');
        }
        $this->persistAdministrator($login, $password);
    }

    public function createProduction(string $login, string $password): void
    {
        abort_unless(app(ProductionWebAccess::class)->productionBootstrapAllowed(), 403, 'Production bootstrap is disabled.');
        $connection = config('database.default');
        abort_unless($connection === 'mariadb'
            && config('database.connections.mariadb.username') === 'u3_quiznext_db'
            && config('database.connections.mariadb.database') === 'u3_quiznext_db', 403, 'Unexpected production database target.');

        $actual = DB::selectOne('SELECT DATABASE() AS db_name, VERSION() AS server_version');
        abort_unless($actual !== null && (string) $actual->db_name === 'u3_quiznext_db'
            && str_contains(strtolower((string) $actual->server_version), 'mariadb'), 403, 'Production MariaDB target could not be verified.');
        $this->persistAdministrator($login, $password);
    }

    private function persistAdministrator(string $login, string $password): void
    {
        if (! preg_match('/^[a-z0-9._-]{3,100}$/D', $login) || mb_strlen($password) < 15 || mb_strlen($password) > 128) {
            throw ValidationException::withMessages(['login' => 'Tên đăng nhập hoặc mật khẩu chưa hợp lệ.']);
        }
        DB::transaction(function () use ($login, $password): void {
            app(RoleCatalog::class)->install();
            $role = DB::table('roles')->where('code', 'system_admin')->lockForUpdate()->first();
            abort_if(DB::table('users')->exists() || $role === null, 409, 'Bootstrap only on an empty identity store.');
            $now = now('UTC');
            $id = DB::table('users')->insertGetId(['login' => $login, 'employee_id' => null, 'email' => null, 'email_verified_at' => null, 'password' => Hash::make($password), 'state' => 'active', 'password_reset_required' => false, 'auth_version' => 1, 'last_login_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('user_role_grants')->insert(['user_id' => $id, 'role_id' => $role->id, 'scope_type' => 'organization', 'org_unit_id' => null, 'scope_key' => 'organization:all', 'granted_by' => null, 'valid_from' => $now, 'valid_until' => null, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now]);
            app(AuditWriter::class)->record(null, 'identity.bootstrap', 'user', (string) $id);
        });
    }
}