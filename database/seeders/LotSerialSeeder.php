<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Events\StockDocumentChanged;
use App\Models\Inventory\Lot;
use App\Models\Master\Account;
use App\Models\Master\Brand;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockReceipt;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Database\Seeder;

class LotSerialSeeder extends Seeder
{
    /** Đánh dấu chứng từ demo, dùng để không tạo lại khi chạy seeder lần nữa. */
    public const MARKER = '[DEMO]';

    public function run(StockReceiptService $receipts, StockIssueService $issues): void
    {
        if (StockReceipt::where('note', 'like', self::MARKER . '%')->exists()) {
            return;
        }

        // Service nhập/xuất ghi created_by/approved_by theo Auth::id()
        Auth::setUser(Account::where('username', 'admin@warehouse.local')->firstOrFail());

        $previousTestNow = Carbon::getTestNow();
        $today = Carbon::now();

        try {
            // Dữ liệu demo không ghi nhật ký hệ thống (repo chưa có migration activity_log, xem BA-004)
            // Không báo cho Quản lý Kho về chứng từ demo
            Event::fakeFor(fn () => activity()->withoutLogs(
                fn () => DB::transaction(fn () => $this->seedStock($receipts, $issues, $today))
            ), [StockDocumentChanged::class]);
        } finally {
            Carbon::setTestNow($previousTestNow);
        }
    }

    private function seedStock(StockReceiptService $receipts, StockIssueService $issues, Carbon $today): void
    {
        $warehouseId = Warehouse::where('code', 'WH0001')->firstOrFail()->id;
        $areas = Location::whereIn('code', ['VT0001', 'VT0002', 'VT0003'])->pluck('id', 'code');
        $supplierId = Supplier::orderBy('id')->firstOrFail()->id;
        $products = $this->demoProducts();

        $line = fn (string $code, float $qty, string $area, array $extra = []) => $extra + [
            'product_id'   => $products[$code]->id,
            'uom_id'       => $products[$code]->uom_id,
            'expected_qty' => $qty,
            'actual_qty'   => $qty,
            'location_id'  => $areas[$area],
            'supplier_id'  => $supplierId,
        ];

        // Lùi "hiện tại" để ngày phiếu và ngày trên sổ kho (ledger) khớp nhau
        $receive = function (int $daysAgo, string $note, array $lines) use ($receipts, $today, $warehouseId) {
            Carbon::setTestNow($today->copy()->subDays($daysAgo));

            $receipts->approve($receipts->create([
                'warehouse_id' => $warehouseId,
                'code'         => '',
                'receipt_date' => Carbon::now()->toDateString(),
                'note'         => self::MARKER . ' ' . $note,
            ], $lines));
        };

        // Nhập từ lâu: hàng đọng kho và vật tư đối chứng
        $receive(150, 'Nhập tồn cũ', [
            $line('DEMO-DONG', 80, 'VT0002'),
            $line('DEMO-DOICHUNG', 60, 'VT0002'),
        ]);

        $expiry = fn (int $days) => ['expiry_date' => $today->copy()->addDays($days)->toDateString()];

        $receive(60, 'Nhập hàng có hạn dùng', [
            $line('DEMO-CANDATE', 10, 'VT0001', $expiry(-3)),
            $line('DEMO-CANDATE', 20, 'VT0001', $expiry(7)),
            $line('DEMO-CANDATE', 30, 'VT0001', $expiry(25)),
            $line('DEMO-CANDATE', 40, 'VT0001', $expiry(365)),
        ]);

        $receive(10, 'Nhập hàng thường', [
            $line('DEMO-DUOIMIN', 10, 'VT0001'),
            $line('DEMO-DUHANG', 500, 'VT0001'),
            $line('DEMO-SERIAL', 3, 'VT0002', ['serial_numbers' => 'DEMO-SN001 DEMO-SN002 DEMO-SN003']),
            $line('DEMO-KK1', 50, 'VT0003'),
            $line('DEMO-KK2', 25, 'VT0003'),
        ]);

        // Vật tư đối chứng: nhập cũ nhưng mới xuất gần đây nên không bị coi là đọng
        Carbon::setTestNow($today->copy()->subDays(5));
        $lotNumber = Lot::where('product_id', $products['DEMO-DOICHUNG']->id)->value('lot_number');

        $issues->complete($issues->create([
            'warehouse_id' => $warehouseId,
            'code'         => '',
            'issue_date'   => Carbon::now()->toDateString(),
            'note'         => self::MARKER . ' Xuất gần đây',
        ], [
            $line('DEMO-DOICHUNG', 15, 'VT0002', ['lot_number' => (string) $lotNumber]),
        ]));

        // Phiếu nhập không gán thương hiệu cho lô nên bổ sung tại đây
        Lot::whereIn('product_id', collect($products)->pluck('id'))
            ->update(['brand_id' => Brand::orderBy('id')->value('id')]);
    }

    /** @return array<string, Product> */
    private function demoProducts(): array
    {
        $categoryId = Category::where('code', 'DD')->value('id');
        $uomId = Uom::where('code', 'PCS')->firstOrFail()->id;

        $definitions = [
            'DEMO-DUOIMIN'   => ['name' => 'Demo - Vật tư dưới định mức'],
            'DEMO-HETHANG'   => ['name' => 'Demo - Vật tư đã hết hàng'],
            'DEMO-DUHANG'    => ['name' => 'Demo - Vật tư đủ hàng'],
            'DEMO-CANDATE'   => [
                'name'                => 'Demo - Keo dán có hạn dùng',
                'alert_before_expiry' => 30,
                'stock_rotation'      => StockRotation::FEFO->value,
            ],
            'DEMO-DONG'      => ['name' => 'Demo - Vật tư đọng kho'],
            'DEMO-DOICHUNG'  => ['name' => 'Demo - Vật tư nhập cũ, mới xuất'],
            'DEMO-SERIAL'    => ['name' => 'Demo - Cảm biến quản lý theo sê-ri', 'tracking_type' => TrackingType::LotAndSerial->value],
            'DEMO-KK1'       => ['name' => 'Demo - Vật tư kiểm kê thiếu'],
            'DEMO-KK2'       => ['name' => 'Demo - Vật tư kiểm kê thừa'],
        ];

        $products = [];

        foreach ($definitions as $code => $attributes) {
            $products[$code] = Product::firstOrCreate(['code' => $code], $attributes + [
                'category_id'         => $categoryId,
                'uom_id'              => $uomId,
                'alert_before_expiry' => 0,
                'stock_rotation'      => StockRotation::FIFO->value,
                'tracking_type'       => TrackingType::Lot->value,
                'status'              => ActiveStatus::Active->value,
            ]);
        }

        return $products;
    }
}
