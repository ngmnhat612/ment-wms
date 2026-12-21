<?php

namespace Tests\Unit\Services;

use App\Models\Master\Category;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\CategoryRepositoryInterface;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Master\CategoryService;
use App\Services\Master\PutawayRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

/**
 * CategoryService phụ thuộc PutawayRuleService (đồng bộ vị trí gợi ý), Warehouse
 * (defaultWarehouseId) và khóa ngoại (guardNotInUse) nên dùng DB thật,
 * giống PutawayRuleServiceTest / ProductServiceTest.
 */
class CategoryServiceTest extends TestCase
{
    use RefreshDatabase, MockeryPHPUnitIntegration;

    private CategoryRepositoryInterface $repo;
    private CodeGeneratorService $codeGen;
    private PutawayRuleService $putaway;
    private CategoryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo    = Mockery::mock(CategoryRepositoryInterface::class);
        $this->codeGen = Mockery::mock(CodeGeneratorService::class);
        $this->putaway = Mockery::mock(PutawayRuleService::class);
        $this->service = new CategoryService($this->repo, $this->codeGen, $this->putaway);
    }

    // ===== CREATE =====

    public function test_create_auto_generates_code_when_code_is_empty(): void
    {
        $this->codeGen->shouldReceive('generateCode')
            ->once()
            ->with('categories', 'code', 'DM', 4)
            ->andReturn('DM0001');

        $this->repo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($data) =>
                $data['code'] === 'DM0001'
                && $data['name'] === 'Nhóm A'
                && $data['status'] === 1
            ))
            ->andReturn(new Category(['code' => 'DM0001', 'name' => 'Nhóm A']));
        $this->putaway->shouldNotReceive('syncForNewCategory');

        $result = $this->service->create(['name' => 'Nhóm A', 'status' => 1]);

        $this->assertSame('DM0001', $result->code);
    }

    public function test_create_normalizes_manual_code_to_uppercase_and_trims(): void
    {
        $this->codeGen->shouldNotReceive('generateCode');

        $this->repo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($data) => $data['code'] === 'DM'))
            ->andReturn(new Category(['code' => 'DM', 'name' => 'Nhóm A']));
        $this->putaway->shouldNotReceive('syncForNewCategory');

        $this->service->create(['code' => ' dm ', 'name' => 'Nhóm A', 'status' => 1]);
    }

    public function test_create_syncs_putaway_rule_when_location_is_given(): void
    {
        Warehouse::factory()->create();

        $created = new Category(['code' => 'DM0001', 'name' => 'Nhóm A']);
        $created->id = 7;

        $this->codeGen->shouldReceive('generateCode')->once()->andReturn('DM0001');
        $this->repo->shouldReceive('create')->once()->andReturn($created);
        $this->putaway->shouldReceive('syncForNewCategory')
            ->once()
            ->with(7, Mockery::type('int'), 3);

        $this->service->create(['name' => 'Nhóm A', 'status' => 1, 'location_id' => '3']);
    }

    // ===== UPDATE =====

    public function test_update_normalizes_code_and_returns_fresh_model(): void
    {
        Warehouse::factory()->create();

        $category = Mockery::mock(Category::class)->makePartial();
        $category->forceFill(['id' => 5]);
        $category->shouldReceive('fresh')->once()->andReturn($category);

        $this->repo->shouldReceive('update')
            ->once()
            ->with($category, Mockery::on(fn ($data) => $data['code'] === 'DM0002'))
            ->andReturn(true);
        $this->putaway->shouldReceive('syncForCategory')
            ->once()
            ->with(5, Mockery::type('int'), null);

        $result = $this->service->update($category, ['code' => ' dm0002 ', 'name' => 'Nhóm B', 'status' => 1]);

        $this->assertSame($category, $result);
    }

    public function test_update_passes_location_to_putaway_sync(): void
    {
        Warehouse::factory()->create();

        $category = Mockery::mock(Category::class)->makePartial();
        $category->forceFill(['id' => 5]);
        $category->shouldReceive('fresh')->once()->andReturn($category);

        $this->repo->shouldReceive('update')->once()->andReturn(true);
        $this->putaway->shouldReceive('syncForCategory')
            ->once()
            ->with(5, Mockery::type('int'), 9);

        $this->service->update($category, ['code' => 'DM0002', 'name' => 'Nhóm B', 'status' => 1, 'location_id' => '9']);
    }

    // ===== DELETE =====

    public function test_delete_removes_category_when_not_used(): void
    {
        $category = Category::factory()->create();

        $this->putaway->shouldReceive('deleteForCategory')->once()->with($category->id);
        $this->repo->shouldReceive('delete')->once()->with($category)->andReturn(true);

        $this->service->delete($category);

        $this->addToAssertionCount(1); // không ném lỗi
    }

    public function test_delete_throws_exception_when_category_used_by_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);

        $this->putaway->shouldReceive('deleteForCategory')->once()->with($category->id);
        $this->repo->shouldNotReceive('delete');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('vì đang được sử dụng bởi');

        $this->service->delete($category);
    }
}
