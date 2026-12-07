<?php

namespace App\Modules\Identity\Application;

final class ProductionWebAccess
{
    public function enabled(): bool
    {
        if (! app()->environment('production') || config('quiznext.production_ui_enabled') !== true
            || config('app.debug') !== false) {
            return false;
        }

        $url = parse_url((string) config('app.url'));
        $key = config('app.key');
        $decoded = is_string($key) && str_starts_with($key, 'base64:')
            ? base64_decode(substr($key, 7), true)
            : false;
        $database = config('database.connections.mariadb.database');
        $allowed = config('quiznext.production_database');

        return is_array($url) && ($url['scheme'] ?? null) === 'https'
            && is_string($url['host'] ?? null) && $url['host'] !== ''
            && is_string($decoded) && strlen($decoded) === 32
            && config('session.secure') === true
            && config('session.http_only') === true
            && config('session.encrypt') === true
            && config('session.driver') === 'database'
            && config('database.default') === 'mariadb'
            && is_string($database) && $database !== ''
            && is_string($allowed) && $allowed !== ''
            && hash_equals($allowed, $database)
            && ! config('database.connections.mariadb.url')
            && is_string(config('database.connections.mariadb.host'))
            && config('database.connections.mariadb.host') !== '';
    }

    public function productionBootstrapAllowed(): bool
    {
        return $this->enabled()
            && config('quiznext.allow_production_bootstrap') === true;
    }
}
