<?php

namespace App\Http\Controllers\StockRequest;

use App\Http\Controllers\Controller;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Services\StockRequest\StockRequestQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StockRequestController extends Controller
{
    public function __construct(
        private readonly StockRequestQueryService $queryService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', StockInRequest::class);
        Gate::authorize('viewAny', StockOutRequest::class);

        $type = $request->input('request_type');

        $requests = $this->queryService->paginate(
            includeIn: $type !== 'out',
            includeOut: $type !== 'in',
            filters: $request->only(['search', 'status', 'date_from', 'date_to']),
            sort: (string) $request->input('sort', ''),
            dir: (string) $request->input('dir', ''),
        );

        return view('stock-request.index', [
            'requests' => $requests,
        ]);
    }
}
