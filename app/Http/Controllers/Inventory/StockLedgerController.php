<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\LedgerTransactionType;
use App\Http\Controllers\Controller;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class StockLedgerController extends Controller
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('ledger.view');

        $filters = $this->filters($request);
        $data = $this->ledgerService->getLedgerList($filters);
        $options = $this->ledgerService->getFilterOptions();

        return view('inventory.ledger', array_merge($data, $options, [
            'dateFrom' => $filters['date_from'],
            'dateTo' => $filters['date_to'],
            'transactionTypes' => LedgerTransactionType::options(),
        ]));
    }

    public function export(Request $request)
    {
        Gate::authorize('ledger.export');

        return Excel::download(
            $this->ledgerService->makeExport($this->filters($request)),
            'nhat-ky-giao-dich-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    public function serials(int $ledger)
    {
        Gate::authorize('ledger.view');

        return response()->json($this->ledgerService->getGroupSerials($ledger));
    }

    private function filters(Request $request): array
    {
        return array_merge(
            $request->only([
                'product_id', 'warehouse_id', 'location_id', 'transaction_type',
                'causer_id', 'search', 'sort', 'dir',
            ]),
            [
                'date_from' => $request->input('date_from') ?: now()->startOfMonth()->toDateString(),
                'date_to' => $request->input('date_to') ?: now()->toDateString(),
            ],
        );
    }
}
