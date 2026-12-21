<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\Stock;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class StockLedgerController extends Controller
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
    ) {}

    /**
     * Danh sách nhật ký giao dịch kho (Nhập/Xuất/Điều chỉnh), có bộ lọc
     * theo kỳ, hàng hóa, vị trí, loại giao dịch, chiều, người thực hiện,
     * và tìm kiếm tự do (mã phiếu / tên hàng / Lô / Serial).
     *
     * Dùng chung quyền xem với màn Tồn kho (Gate 'viewAny' trên Stock) —
     * không cần Policy riêng cho model chưa có (StockLedger chỉ đọc).
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Stock::class);

        $filters = $this->filters($request);
        $data    = $this->ledgerService->getLedgerList($filters);
        $options = $this->ledgerService->getFilterOptions();

        return view('inventory.ledger', array_merge($data, $options, [
            'dateFrom'         => $filters['date_from'],
            'dateTo'           => $filters['date_to'],
            'transactionTypes' => \App\Enums\LedgerTransactionType::options(),
        ]));
    }

    public function export(Request $request)
    {
        Gate::authorize('viewAny', Stock::class);

        return Excel::download(
            $this->ledgerService->makeExport($this->filters($request)),
            'nhat-ky-giao-dich-' . now()->format('Ymd-His') . '.xlsx',
        );
    }

    public function show(int $ledger)
    {
        Gate::authorize('viewAny', Stock::class);

        return view('inventory.ledger-show', $this->ledgerService->getDetail($ledger));
    }

    private function filters(Request $request): array
    {
        return array_merge(
            $request->only([
                'product_id', 'warehouse_id', 'location_id', 'transaction_type',
                'direction', 'causer_id', 'search',
            ]),
            [
                'date_from' => $request->input('date_from') ?: now()->startOfMonth()->toDateString(),
                'date_to'   => $request->input('date_to') ?: now()->toDateString(),
            ],
        );
    }
}
