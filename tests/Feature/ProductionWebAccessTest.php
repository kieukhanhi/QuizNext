<?php

namespace Tests\Feature;

use App\Modules\Identity\Application\BootstrapAdministrator;
use App\Modules\Identity\Application\ProductionWebAccess;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ProductionWebAccessTest extends TestCase
{
    private function enableProductionConfig(): ProductionWebAccess
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'quiznext.production_ui_enabled' => true,
            'quiznext.production_database' => 'u3_quiznext_db',
            'quiznext.allow_production_bootstrap' => false,
            'app.debug' => false,
            'app.url' => 'https://quiznext.sitehosting.io.vn',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'session.secure' => true,
            'session.encrypt' => true,
            'session.http_only' => true,
            'session.driver' => 'database',
            'database.default' => 'mariadb',
            'database.connections.mariadb.host' => 'mariadb-host.internal',
            'database.connections.mariadb.database' => 'u3_quiznext_db',
            'database.connections.mariadb.username' => 'u3_quiznext_db',
            'database.connections.mariadb.url' => null,
        ]);

        return app(ProductionWebAccess::class);
    }

    public function test_production_ui_is_opt_in_and_never_uses_local_environment(): void
    {
        $gate = $this->enableProductionConfig();
        $this->assertTrue($gate->enabled());
        $this->assertFalse($gate->productionBootstrapAllowed());
        config(['quiznext.production_ui_enabled' => false]);
        $this->assertFalse($gate->enabled());
    }

    public function test_each_production_security_requirement_is_enforced(): void
    {
        $gate = $this->enableProductionConfig();
        foreach ([
            'app.debug' => true,
            'app.url' => 'http://quiznext.sitehosting.io.vn',
            'app.key' => 'missing-secret',
            'session.secure' => false,
            'session.encrypt' => false,
            'session.http_only' => false,
            'session.driver' => 'file',
            'database.default' => 'sqlite',
            'database.connections.mariadb.database' => 'shop1',
            'database.connections.mariadb.url' => 'mysql://example.invalid/other',
        ] as $key => $invalid) {
            $original = config($key);
            config([$key => $invalid]);
            $this->assertFalse($gate->enabled(), $key);
            config([$key => $original]);
        }
        $this->assertTrue($gate->enabled());
        $this->app->detectEnvironment(fn () => 'local');
        $this->assertFalse($gate->enabled());
    }

    public function test_production_bootstrap_requires_separate_one_time_flag_and_exact_target(): void
    {
        $gate = $this->enableProductionConfig();
        config(['quiznext.allow_production_bootstrap' => true]);
        $this->assertTrue($gate->productionBootstrapAllowed());
        config(['database.connections.mariadb.username' => 'other_user']);
        $this->expectException(HttpException::class);
        app(BootstrapAdministrator::class)->createProduction('test-admin', 'synthetic-test-passphrase');
    }
}
