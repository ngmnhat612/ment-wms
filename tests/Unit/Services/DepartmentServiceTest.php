<?php

namespace Tests\Unit\Services;

use Tests\Unit\Services\Concerns\StubsForeignKeyUsage;
use App\Models\Master\Department;
use App\Repositories\Contracts\Master\DepartmentRepositoryInterface;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Master\DepartmentService;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class DepartmentServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration, StubsForeignKeyUsage;

    private DepartmentRepositoryInterface $repo;
    private CodeGeneratorService $codeGen;
    private DepartmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo    = Mockery::mock(DepartmentRepositoryInterface::class);
        $this->codeGen = Mockery::mock(CodeGeneratorService::class);
        $this->service = new DepartmentService($this->repo, $this->codeGen);
    }

    // ===== CREATE =====

    public function test_create_auto_generates_code_when_code_is_empty(): void
    {
        $this->codeGen->shouldReceive('generateCode')
            ->once()
            ->with('departments', 'code', 'BP', 4)
            ->andReturn('BP0001');

        $this->repo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($data) =>
                $data['code'] === 'BP0001'
                && $data['name'] === 'Kho'
                && $data['status'] === 1
            ))
            ->andReturn(new Department(['code' => 'BP0001', 'name' => 'Kho']));

        $result = $this->service->create(['name' => 'Kho', 'status' => 1]);

        $this->assertSame('BP0001', $result->code);
    }

    public function test_create_normalizes_manual_code_to_uppercase_and_trims(): void
    {
        $this->codeGen->shouldNotReceive('generateCode');

        $this->repo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($data) => $data['code'] === 'KHO'))
            ->andReturn(new Department(['code' => 'KHO', 'name' => 'Kho']));

        $this->service->create(['code' => ' kho ', 'name' => 'Kho', 'status' => 1]);
    }

    // ===== UPDATE =====

    public function test_update_normalizes_code_and_returns_fresh_model(): void
    {
        $department = Mockery::mock(Department::class)->makePartial();
        $department->shouldReceive('fresh')->once()->andReturn($department);

        $this->repo->shouldReceive('update')
            ->once()
            ->with($department, Mockery::on(fn ($data) => $data['code'] === 'KT'))
            ->andReturn(true);

        $result = $this->service->update($department, ['code' => ' kt ', 'name' => 'Kế toán', 'status' => 1]);

        $this->assertSame($department, $result);
    }

    // ===== DELETE =====

    public function test_delete_removes_department_when_not_in_use(): void
    {
        $department = new Department(['name' => 'Kho']);
        $department->id = 1;

        $service = $this->serviceWithUsages(DepartmentService::class, [$this->repo, $this->codeGen], []);
        $this->repo->shouldReceive('delete')->once()->with($department)->andReturn(true);

        $service->delete($department);

        $this->assertTrue(true);
    }

    public function test_delete_throws_exception_when_department_is_in_use(): void
    {
        $department = new Department(['name' => 'Kho']);
        $department->id = 1;

        $service = $this->serviceWithUsages(DepartmentService::class, [$this->repo, $this->codeGen], ['Nhân viên']);
        $this->repo->shouldNotReceive('delete');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Không thể xóa Bộ phận "Kho" vì đang được sử dụng bởi: Nhân viên.');

        $service->delete($department);
    }
}
