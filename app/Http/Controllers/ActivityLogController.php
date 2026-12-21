<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityLog\ActivityLogFilterRequest;
use App\Services\ActivityLogPresenter;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $service,
        private readonly ActivityLogPresenter $presenter,
    ) {}

    public function index(ActivityLogFilterRequest $request): View
    {
        Gate::authorize('activity-log.view');

        return view('activity-log.index', [
            'logs'      => $this->service->paginate($request->validated()),
            'presenter' => $this->presenter,
        ] + $this->service->filterOptions());
    }

    public function show(int $activity): View
    {
        Gate::authorize('activity-log.view');

        return view('activity-log.show', [
            'log'       => $this->service->find($activity),
            'presenter' => $this->presenter,
        ]);
    }
}
