<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Events\StockDocumentChanged;
use App\Models\Inventory\Lot;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\StockRequest\StockInRequestService;
use App\Services\StockRequest\StockOutRequestService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class DemoWorkflowSeeder extends Seeder
{
    public const MARKER = '[DEMO-FLOW]';

    public function run(
        StockReceiptService $receipts,
        StockIssueService $issues,
        StockInRequestService $inRequests,
        StockOutRequestService $outRequests,
        InventoryCheckService $checks,
        StockAdjustmentService $adjustments,
    ): void {
        if (app()->isProduction() && ! config('app.seed_demo', false)) {
            return;
        }

        if (StockInRequest::where('note', 'like', self::MARKER.'%')->exists()) {
            return;
        }

        $previousUser = Auth::user();
        Auth::setUser(Account::where('username', 'admin@warehouse.local')->firstOrFail());

        $previousTestNow = Carbon::getTestNow();
        $today = Carbon::now();

        try {
            Event::fakeFor(fn () => activity()->withoutLogs(fn () => DB::transaction(function () use (
                $receipts,
                $issues,
                $inRequests,
                $outRequests,
                $checks,
                $adjustments,
                $today,
            ) {
                $warehouse = Warehouse::where('code', 'WH0001')->firstOrFail();
                $locations = Location::whereIn('code', ['VT0001', 'VT0002', 'VT0003'])->pluck('id', 'code');
                $supplierId = Supplier::orderBy('id')->firstOrFail()->id;
                $category = Category::where('code', 'DD')->first();
                $uomPcs = Uom::where('code', 'PCS')->firstOrFail();

                $receiverEmp = Employee::where('code', 'NV0005')->first() ?? Employee::orderBy('id')->firstOrFail();
                $qcEmp = Employee::where('code', 'NV0003')->first() ?? $receiverEmp;
                $snCk = Sn::where('code', 'Kho_CK')->first() ?? Sn::orderBy('id')->firstOrFail();
                $snDi = Sn::where('code', 'Kho_DI')->first() ?? $snCk;

                $pSerial = Product::where('code', 'DEMO-SERIAL')->firstOrFail();
                $pDuoimin = Product::where('code', 'DEMO-DUOIMIN')->firstOrFail();
                $pDuhang = Product::where('code', 'DEMO-DUHANG')->firstOrFail();
                $pCandate = Product::where('code', 'DEMO-CANDATE')->firstOrFail();
                $pKk1 = Product::where('code', 'DEMO-KK1')->firstOrFail();

                $pFifo = Product::firstOrCreate(['code' => 'DEMO-FIFO'], [
                    'name' => 'Demo - Rơ-le trung gian (FIFO)',
                    'specification' => '24VDC 8 chân có đèn báo',
                    'category_id' => $category?->id,
                    'uom_id' => $uomPcs->id,
                    'alert_before_expiry' => 0,
                    'stock_rotation' => StockRotation::FIFO->value,
                    'tracking_type' => TrackingType::Lot->value,
                    'status' => ActiveStatus::Active->value,
                ]);

                if ($category) {
                    PutawayRule::firstOrCreate(
                        ['warehouse_id' => $warehouse->id, 'category_id' => $category->id, 'product_id' => null],
                        ['location_id' => $locations['VT0001'], 'status' => ActiveStatus::Active->value, 'note' => self::MARKER.' Gợi ý nhóm DD vào Khu A'],
                    );
                }
                PutawayRule::firstOrCreate(
                    ['warehouse_id' => $warehouse->id, 'product_id' => $pSerial->id],
                    ['category_id' => null, 'location_id' => $locations['VT0002'], 'status' => ActiveStatus::Active->value, 'note' => self::MARKER.' Ưu tiên cảm biến sê-ri vào Khu B'],
                );
                PutawayRule::firstOrCreate(
                    ['warehouse_id' => $warehouse->id, 'product_id' => $pKk1->id],
                    ['category_id' => null, 'location_id' => $locations['VT0003'], 'status' => ActiveStatus::Active->value, 'note' => self::MARKER.' Gợi ý vật tư kiểm kê vào Khu C'],
                );

                Carbon::setTestNow($today->copy()->subDays(20));
                $receipts->approve($receipts->create([
                    'warehouse_id' => $warehouse->id,
                    'code' => '',
                    'receipt_date' => Carbon::now()->toDateString(),
                    'note' => self::MARKER.' Nhập lô 1 FIFO cho dự án Kho Cơ Khí',
                ], [[
                    'product_id' => $pFifo->id,
                    'uom_id' => $pFifo->uom_id,
                    'expected_qty' => 30,
                    'actual_qty' => 30,
                    'location_id' => $locations['VT0002'],
                    'supplier_id' => $supplierId,
                    'receiver_id' => $receiverEmp->id,
                    'sn_id' => $snCk->id,
                    'lot_number' => '1',
                    'note' => 'Lô nhập đợt 1',
                ]]));

                Carbon::setTestNow($today->copy()->subDays(5));
                $receipts->approve($receipts->create([
                    'warehouse_id' => $warehouse->id,
                    'code' => '',
                    'receipt_date' => Carbon::now()->toDateString(),
                    'note' => self::MARKER.' Nhập lô 2 FIFO cho dự án Kho Cơ Khí',
                ], [[
                    'product_id' => $pFifo->id,
                    'uom_id' => $pFifo->uom_id,
                    'expected_qty' => 40,
                    'actual_qty' => 40,
                    'location_id' => $locations['VT0002'],
                    'supplier_id' => $supplierId,
                    'receiver_id' => $receiverEmp->id,
                    'sn_id' => $snCk->id,
                    'lot_number' => '2',
                    'note' => 'Lô nhập đợt 2',
                ]]));

                Carbon::setTestNow($today->copy()->subDays(2));
                $availableSerial = DB::table('stocks')
                    ->join('lots', 'lots.id', '=', 'stocks.lot_id')
                    ->join('serials', 'serials.id', '=', 'stocks.serial_id')
                    ->where('stocks.product_id', $pSerial->id)
                    ->whereRaw('(stocks.quantity - stocks.reserved_qty) >= 1')
                    ->orderByRaw("CASE WHEN serials.serial_number = 'DEMO-SN003' THEN 0 ELSE 1 END")
                    ->select('stocks.current_location_id', 'lots.lot_number', 'serials.serial_number')
                    ->first();

                $issueLines = [[
                    'product_id' => $pFifo->id,
                    'uom_id' => $pFifo->uom_id,
                    'expected_qty' => 10,
                    'actual_qty' => 10,
                    'location_id' => $locations['VT0002'],
                    'receiver_id' => $receiverEmp->id,
                    'sn_id' => $snCk->id,
                    'lot_number' => '1',
                    'note' => 'Xuất theo FIFO lô 1',
                ]];

                if ($availableSerial) {
                    $issueLines[] = [
                        'product_id' => $pSerial->id,
                        'uom_id' => $pSerial->uom_id,
                        'expected_qty' => 1,
                        'actual_qty' => 1,
                        'location_id' => $availableSerial->current_location_id,
                        'receiver_id' => $receiverEmp->id,
                        'sn_id' => $snCk->id,
                        'lot_number' => (string) $availableSerial->lot_number,
                        'serial_numbers' => $availableSerial->serial_number,
                        'note' => 'Xuất cảm biến lắp tủ điện',
                    ];
                }

                $issues->complete($issues->create([
                    'warehouse_id' => $warehouse->id,
                    'code' => '',
                    'issue_date' => Carbon::now()->toDateString(),
                    'note' => self::MARKER.' Xuất vật tư thi công dự án Kho Cơ Khí',
                ], $issueLines));

                Carbon::setTestNow($today);

                $ycnDone = $inRequests->create([
                    'warehouse_id' => $warehouse->id,
                    'request_date' => $today->toDateString(),
                    'note' => self::MARKER.' Yêu cầu nhập bổ sung rơ-le FIFO (sẵn sàng nhập kho)',
                ], [[
                    'reference_no' => 'PO-2026-001',
                    'received_date' => $today->toDateString(),
                    'product_code' => $pFifo->code,
                    'product_name' => $pFifo->name,
                    'product_specification' => $pFifo->specification,
                    'uom_name' => $uomPcs->name,
                    'quantity' => 20,
                    'lot_number' => 3,
                    'qc_date' => $today->toDateString(),
                    'qc_employee_id' => $qcEmp->id,
                    'note' => 'Đợt hàng đã QC đạt',
                ]]);
                $inRequests->complete($ycnDone);

                $inRequests->create([
                    'warehouse_id' => $warehouse->id,
                    'request_date' => $today->toDateString(),
                    'note' => self::MARKER.' Yêu cầu nhập Nháp có vật tư mã mới (demo tạo vật tư tự động)',
                ], [
                    [
                        'reference_no' => 'PO-2026-002',
                        'received_date' => $today->toDateString(),
                        'product_code' => $pDuoimin->code,
                        'product_name' => $pDuoimin->name,
                        'uom_name' => $uomPcs->name,
                        'quantity' => 40,
                        'note' => 'Bổ sung tồn dưới định mức',
                    ],
                    [
                        'reference_no' => 'PO-2026-002',
                        'received_date' => $today->toDateString(),
                        'new_product_code' => 'DEMO-NEW-01',
                        'product_name' => 'Demo - Bộ nguồn tổ ong 24V 10A',
                        'product_specification' => 'Input 220VAC / Output 24VDC 240W',
                        'uom_name' => 'Bộ',
                        'quantity' => 15,
                        'lot_number' => 1,
                        'note' => 'Vật tư mới chưa có trong danh mục',
                    ],
                ]);

                $serialForYcx = DB::table('stocks')
                    ->join('lots', 'lots.id', '=', 'stocks.lot_id')
                    ->join('serials', 'serials.id', '=', 'stocks.serial_id')
                    ->where('stocks.product_id', $pSerial->id)
                    ->whereRaw('(stocks.quantity - stocks.reserved_qty) >= 1')
                    ->orderByRaw("CASE WHEN serials.serial_number = 'DEMO-SN001' THEN 0 ELSE 1 END")
                    ->select('lots.lot_number', 'serials.serial_number')
                    ->first();

                $ycxLines = [];
                if ($serialForYcx) {
                    $ycxLines[] = [
                        'issue_date' => $today->toDateString(),
                        'product_code' => $pSerial->code,
                        'product_name' => $pSerial->name,
                        'uom_name' => $uomPcs->name,
                        'quantity' => 1,
                        'receiver_id' => $receiverEmp->id,
                        'sn_code' => $snCk->code,
                        'lot_number' => (int) $serialForYcx->lot_number,
                        'serial_number' => $serialForYcx->serial_number,
                        'note' => 'Xuất cảm biến theo sê-ri chỉ định',
                    ];
                }
                $ycxLines[] = [
                    'issue_date' => $today->toDateString(),
                    'product_code' => $pFifo->code,
                    'product_name' => $pFifo->name,
                    'uom_name' => $uomPcs->name,
                    'quantity' => 5,
                    'receiver_id' => $receiverEmp->id,
                    'sn_code' => $snCk->code,
                    'lot_number' => 1,
                    'note' => 'Xuất lô nhập trước (FIFO)',
                ];

                $ycxDone = $outRequests->create([
                    'warehouse_id' => $warehouse->id,
                    'request_date' => $today->toDateString(),
                    'note' => self::MARKER.' Yêu cầu xuất dự án Kho Cơ Khí (sẵn sàng tạo phiếu xuất)',
                ], $ycxLines);
                $outRequests->complete($ycxDone);

                $candateLot = Lot::where('product_id', $pCandate->id)
                    ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today->toDateString()))
                    ->orderBy('expiry_date')
                    ->value('lot_number')
                    ?? Lot::where('product_id', $pCandate->id)->orderBy('expiry_date')->value('lot_number');
                $outRequests->create([
                    'warehouse_id' => $warehouse->id,
                    'request_date' => $today->toDateString(),
                    'note' => self::MARKER.' Yêu cầu xuất Nháp keo dán cận hạn (FEFO)',
                ], [[
                    'issue_date' => $today->toDateString(),
                    'product_code' => $pCandate->code,
                    'product_name' => $pCandate->name,
                    'uom_name' => $uomPcs->name,
                    'quantity' => 5,
                    'receiver_id' => $receiverEmp->id,
                    'sn_code' => $snDi->code,
                    'lot_number' => (int) $candateLot,
                    'note' => 'Ưu tiên xuất lô gần hết hạn',
                ]]);

                $receipts->create([
                    'warehouse_id' => $warehouse->id,
                    'code' => '',
                    'receipt_date' => $today->toDateString(),
                    'note' => self::MARKER.' Phiếu nhập Nháp chờ thủ kho kiểm đếm & duyệt',
                ], [[
                    'product_id' => $pDuoimin->id,
                    'uom_id' => $pDuoimin->uom_id,
                    'expected_qty' => 60,
                    'actual_qty' => 60,
                    'location_id' => $locations['VT0001'],
                    'supplier_id' => $supplierId,
                    'receiver_id' => $receiverEmp->id,
                    'sn_id' => $snDi->id,
                    'note' => 'Hàng mới về kho',
                ]]);

                $duhangStock = DB::table('stocks')
                    ->join('lots', 'lots.id', '=', 'stocks.lot_id')
                    ->where('stocks.product_id', $pDuhang->id)
                    ->whereRaw('(stocks.quantity - stocks.reserved_qty) >= 25')
                    ->select('stocks.current_location_id', 'lots.lot_number')
                    ->first();

                if ($duhangStock) {
                    $issues->create([
                        'warehouse_id' => $warehouse->id,
                        'code' => '',
                        'issue_date' => $today->toDateString(),
                        'note' => self::MARKER.' Phiếu xuất Nháp chờ duyệt',
                    ], [[
                        'product_id' => $pDuhang->id,
                        'uom_id' => $pDuhang->uom_id,
                        'expected_qty' => 25,
                        'actual_qty' => 25,
                        'location_id' => $duhangStock->current_location_id,
                        'receiver_id' => $receiverEmp->id,
                        'sn_id' => $snDi->id,
                        'lot_number' => (string) $duhangStock->lot_number,
                        'note' => 'Xuất cấp vật tư bảo trì',
                    ]]);
                }

                $check = $checks->create([
                    'warehouse_id' => $warehouse->id,
                    'check_scope' => InventoryCheckScope::ByArea->value,
                    'check_type' => InventoryCheckType::Quantity->value,
                    'check_date' => $today->toDateString(),
                    'note' => self::MARKER.' Kiểm kê Khu B đã hoàn tất điều chỉnh',
                ], [$locations['VT0002']]);

                $counterId = Employee::active()
                    ->whereHas('department', fn ($q) => $q->where('name', 'Kho'))
                    ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouse->id))
                    ->value('id');

                if ($counterId) {
                    $check->details()->update(['assignment_id' => $counterId]);
                }

                $checks->start($check);

                $targetDetailId = null;
                $updates = [];
                foreach ($check->details()->get() as $detail) {
                    $actual = (float) $detail->system_qty;
                    if ($targetDetailId === null && (int) $detail->product_id === (int) $pFifo->id) {
                        $actual += 2;
                        $targetDetailId = (int) $detail->id;
                    }
                    $updates[] = ['id' => $detail->id, 'actual_qty' => $actual];
                }

                $checks->updateDetails($check, $updates);
                $checks->complete($check);

                if ($targetDetailId !== null) {
                    $adj = $adjustments->create($check, [
                        'adjustment_date' => $today->toDateString(),
                        'note' => self::MARKER.' Điều chỉnh thừa 2 cái Rơ-le sau kiểm kê Khu B',
                    ], [$targetDetailId]);
                    $adjustments->complete($adj);
                }
            })), [StockDocumentChanged::class]);
        } finally {
            Carbon::setTestNow($previousTestNow);
            if ($previousUser) {
                Auth::setUser($previousUser);
            } else {
                Auth::logout();
            }
        }
    }
}
