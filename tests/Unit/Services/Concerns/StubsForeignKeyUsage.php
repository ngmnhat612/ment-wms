<?php

namespace Tests\Unit\Services\Concerns;

use Mockery;

trait StubsForeignKeyUsage
{
    protected function serviceWithUsages(string $serviceClass, array $constructorArgs, array $usages = []): object
    {
        $service = Mockery::mock($serviceClass, $constructorArgs)->makePartial();
        $service->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('findUsages')->andReturn($usages);

        return $service;
    }
}
