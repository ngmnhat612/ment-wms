<?php

namespace Tests\Unit\Services;

use App\Models\Master\ReorderRule;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\ReorderRuleFormDataRepositoryInterface;
use App\Repositories\Contracts\Master\ReorderRuleRepositoryInterface;
use App\Services\Master\ReorderRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

class ReorderRuleServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration, RefreshDatabase;

    private ReorderRuleRepositoryInterface $repo;

    private ReorderRuleFormDataRepositoryInterface $formData;

    private ReorderRuleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = Mockery::mock(ReorderRuleRepositoryInterface::class);
        $this->formData = Mockery::mock(ReorderRuleFormDataRepositoryInterface::class);
        $this->service = new ReorderRuleService($this->repo, $this->formData);
    }

    public function test_create_passes_data_straight_to_repository(): void
    {
        $data = [
            'product_id' => 2,
            'warehouse_id' => 1,
            'employee_id' => 4,
            'min_qty' => 10,
            'max_qty' => 50,
            'note' => null,
            'status' => 1,
        ];

        $this->repo->shouldReceive('create')->once()->with($data)->andReturn(new ReorderRule($data));

        $result = $this->service->create($data);

        $this->assertEquals(50, $result->max_qty);
    }

    public function test_update_passes_data_straight_to_repository(): void
    {
        $rule = Mockery::mock(ReorderRule::class)->makePartial();
        $rule->shouldReceive('fresh')->once()->andReturn($rule);

        $data = ['min_qty' => 15, 'max_qty' => 60, 'employee_id' => 3, 'status' => 1];

        $this->repo->shouldReceive('update')->once()->with($rule, $data)->andReturn(true);

        $result = $this->service->update($rule, $data);

        $this->assertSame($rule, $result);
    }

    public function test_delete_calls_repository_delete_directly_without_dependency_check(): void
    {
        $rule = new ReorderRule(['min_qty' => 1]);

        $this->repo->shouldReceive('delete')->once()->with($rule)->andReturn(true);

        $this->service->delete($rule);

        $this->assertTrue(true);
    }

    public function test_sync_for_product_updates_existing_rule_min_max_only(): void
    {
        $existing = Mockery::mock(ReorderRule::class)->makePartial();

        $this->repo->shouldReceive('findByProductAndWarehouse')->once()->with(2, 1)->andReturn($existing);
        $this->repo->shouldReceive('update')->once()->with($existing, ['min_qty' => 5, 'max_qty' => 20])->andReturn(true);
        $this->repo->shouldNotReceive('create');

        $this->service->syncForProduct(2, 1, 5, 20);
    }

    public function test_sync_for_product_creates_new_rule_when_none_exists(): void
    {
        $this->repo->shouldReceive('findByProductAndWarehouse')->once()->with(2, 1)->andReturn(null);
        $this->repo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($data) => $data['product_id'] === 2
                && $data['warehouse_id'] === 1
                && $data['employee_id'] === null
                && $data['min_qty'] === 5
                && $data['max_qty'] === 20
            ))
            ->andReturn(new ReorderRule(['product_id' => 2]));

        $this->service->syncForProduct(2, 1, 5, 20);
    }

    public function test_sync_for_product_skips_creating_zero_zero_rule_when_none_exists(): void
    {
        $this->repo->shouldReceive('findByProductAndWarehouse')->once()->with(2, 1)->andReturn(null);
        $this->repo->shouldNotReceive('create');

        $this->service->syncForProduct(2, 1, 0, 0);
    }

    public function test_delete_for_product_delegates_to_repository(): void
    {
        $this->repo->shouldReceive('deleteByProduct')->once()->with(7);

        $this->service->deleteForProduct(7);

        $this->assertTrue(true);
    }

    public function test_default_warehouse_id_returns_first_warehouse_id(): void
    {
        $warehouse = Warehouse::factory()->create();

        $this->assertSame($warehouse->id, $this->service->defaultWarehouseId());
    }

    public function test_default_warehouse_id_throws_when_no_warehouse_exists(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Chưa có kho nào trong hệ thống.');

        $this->service->defaultWarehouseId();
    }
}
