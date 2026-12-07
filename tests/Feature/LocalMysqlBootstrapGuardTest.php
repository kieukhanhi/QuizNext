<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class LocalMysqlBootstrapGuardTest extends TestCase
{
    private function localConfiguration(): BootstrapAdministrator
    {
        $this->app->detectEnvironment(fn () => 'local');
        config([
            'quiznext.allow_local_mysql_uat' => true,
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.database' => 'quiznext_uat',
            'database.connections.mysql.username' => 'quiznext_uat',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.unix_socket' => '',
            'database.connections.mysql.read' => null,
            'database.connections.mysql.write' => null,
        ]);

        return app(BootstrapAdministrator::class);
    }

    public function test_local_configuration_requires_explicit_opt_in_and_exact_target(): void
    {
        $service = $this->localConfiguration();
        $this->assertTrue($service->allowsLocalMysql());
        config(['database.connections.mysql.username' => 'root']);
        $this->assertTrue($service->allowsLocalMysql());

        $cases = [
            'quiznext.allow_local_mysql_uat' => false,
            'database.connections.mysql.driver' => 'mariadb',
            'database.connections.mysql.host' => '192.0.2.1',
            'database.connections.mysql.port' => 3307,
            'database.connections.mysql.database' => 'quiznext_production',
            'database.connections.mysql.username' => 'other_user',
            'database.connections.mysql.url' => 'mysql://invalid.example/other',
            'database.connections.mysql.unix_socket' => '/tmp/other.sock',
            'database.connections.mysql.read' => ['host' => '192.0.2.2'],
            'database.connections.mysql.write' => ['host' => '192.0.2.3'],
        ];
        foreach ($cases as $key => $value) {
            $original = config($key);
            config([$key => $value]);
            $this->assertFalse($service->allowsLocalMysql(), $key);
            config([$key => $original]);
        }
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse($service->allowsLocalMysql());
    }

    public function test_wrong_target_is_rejected_before_database_access(): void
    {
        $service = $this->localConfiguration();
        config(['database.connections.mysql.database' => 'quiznext_production']);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Refusing bootstrap on a non-isolated database.');
        $service->create('test-admin', 'synthetic-passphrase-only');
    }
}
