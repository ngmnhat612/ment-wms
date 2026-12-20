<?php

namespace Tests\Unit\Services\Concerns;

use Mockery;

/**
 * Service Master xóa qua guardNotInUse() (trait ChecksForeignKeyUsage), vốn đọc
 * khóa ngoại và truy vấn DB. Test đơn vị chỉ cần biết "có nơi đang dùng hay
 * không", nên dựng partial mock của service và giả lập findUsages().
 * Kiểm tra khóa ngoại thật đã có ở tests/Feature/Master/*.
 */
trait StubsForeignKeyUsage
{
    /**
     * @param  class-string  $serviceClass
     * @param  array<int, mixed>  $constructorArgs
     * @param  array<string>  $usages  Tên các nơi đang dùng ([] = không bị dùng)
     */
    protected function serviceWithUsages(string $serviceClass, array $constructorArgs, array $usages = []): object
    {
        $service = Mockery::mock($serviceClass, $constructorArgs)->makePartial();
        $service->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('findUsages')->andReturn($usages);

        return $service;
    }
}
