<?php

namespace Tests\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class ModuleRegistryTest extends TestCase
{
    public function test_all_thirteen_module_providers_are_registered(): void
    {
        $providers = config('quiznext.providers');
        $this->assertCount(13, $providers);
        foreach ($providers as $provider) {
            $this->assertTrue($this->app->providerIsLoaded($provider), $provider);
        }
    }

    public function test_no_direct_cross_module_infrastructure_imports(): void
    {
        $providers = config('quiznext.providers');
        $modules = array_map(fn ($provider) => explode('\\', $provider)[2], $providers);
        foreach ($modules as $owner) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules/'.$owner)));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                $this->assertIsString($source);
                foreach ($modules as $target) {
                    if ($target === $owner) {
                        continue;
                    }
                    $this->assertStringNotContainsString('use App\\Modules\\'.$target.'\\Infrastructure\\', $source);
                    $this->assertStringNotContainsString('use App\\Modules\\'.$target.'\\Http\\', $source);
                }
            }
        }
    }
}
