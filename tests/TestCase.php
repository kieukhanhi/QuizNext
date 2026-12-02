<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $connection = $config->get('database.default');
        $database = $config->get('database.connections.'.$connection.'.database');
        $url = $config->get('database.connections.'.$connection.'.url');
        $host = $config->get('database.connections.'.$connection.'.host');
        $username = $config->get('database.connections.'.$connection.'.username');

        $safe = $connection === 'sqlite' && $database === ':memory:';
        $safeMysql = $connection === 'mysql'
            && $database === 'quiznext_ci'
            && $host === '127.0.0.1'
            && $username === 'quiznext_ci'
            && getenv('QUIZNEXT_ALLOW_MYSQL_TESTS') === '1';

        if (! $app->environment('testing') || ! empty($url) || (! $safe && ! $safeMysql)) {
            throw new RuntimeException('Refusing to run tests against a non-isolated database.');
        }

        return $app;
    }
}
