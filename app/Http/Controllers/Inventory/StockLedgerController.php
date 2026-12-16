<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\Stock;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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

        $dateFrom = $request->input('date_from') ?: now()->startOfMonth()->toDateString();
        $dateTo   = $request->input('date_to') ?: now()->toDateString();

        $filters = array_merge(
            $request->only([
                'product_id', 'location_id', 'transaction_type',
                'direction', 'causer_id', 'search',
            ]),
            [
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
            ],
        );

        $data    = $this->ledgerService->getLedgerList($filters);
        $options = $this->ledgerService->getFilterOptions();

        return view('inventory.ledger', array_merge($data, $options, [
            'dateFrom'         => $dateFrom,
            'dateTo'           => $dateTo,
            'transactionTypes' => \App\Enums\LedgerTransactionType::options(),
        ]));
    }
}