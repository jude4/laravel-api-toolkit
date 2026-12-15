<?php

namespace JudeUfuoma\ApiToolkit\Tests;

use Illuminate\Contracts\Console\Kernel;
use JudeUfuoma\ApiToolkit\Console\Commands\GenerateApiCollection;
use JudeUfuoma\ApiToolkit\Providers\ApiToolkitServiceProvider;
use Orchestra\Testbench\TestCase;

class ApiToolkitServiceProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [ApiToolkitServiceProvider::class];
    }

    public function test_the_service_provider_loads_the_package_config(): void
    {
        $provider = $this->app->getProvider(ApiToolkitServiceProvider::class);

        $this->assertInstanceOf(ApiToolkitServiceProvider::class, $provider);
        $this->assertSame([], config('api-toolkit.route_files'));
        $this->assertSame('api', config('api-toolkit.prefix'));
        $this->assertSame('controller', config('api-toolkit.group_by'));
        $this->assertSame([
            'names' => [],
            'uris' => [],
            'middleware' => [],
        ], config('api-toolkit.exclude'));
    }

    public function test_the_generate_command_is_registered(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        $this->assertArrayHasKey('api-toolkit:generate', $commands);
        $this->assertInstanceOf(GenerateApiCollection::class, $commands['api-toolkit:generate']);
    }
}
