<?php

namespace App\Http\Controllers\StockMovement;

use App\Http\Controllers\Controller;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Services\StockMovement\StockMovementQueryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    public function __construct(
        private readonly StockMovementQueryService $queryService,
    ) {}

    public function index(Request $request): View
    {
        $canViewReceipts = $request->user()->can('viewAny', StockReceipt::class);
        $canViewIssues = $request->user()->can('viewAny', StockIssue::class);
        abort_unless($canViewReceipts || $canViewIssues, 403);

        $type = $request->input('movement_type');
        $includeReceipts = $canViewReceipts && $type !== 'issue';
        $includeIssues = $canViewIssues && $type !== 'receipt';

        $movements = $this->queryService->paginate(
            includeReceipts: $includeReceipts,
            includeIssues: $includeIssues,
            filters: $request->only(['search', 'status', 'date_from', 'date_to']),
            sort: (string) $request->input('sort', ''),
            dir: (string) $request->input('dir', ''),
            path: $request->url(),
            query: $request->query(),
        );

        return view('stock-movement.index', [
            'movements' => $movements,
        ]);
    }
}
