<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityLog\ActivityLogFilterRequest;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLogService $service) {}

    public function index(ActivityLogFilterRequest $request): View
    {
        Gate::authorize('activity-log.view');

        return view('activity-log.index', [
            'logs'         => $this->service->paginate($request->validated()),
            'accounts'     => $this->service->causers(),
            'subjectTypes' => $this->service->subjectTypes(),
            'events'       => $this->service->events(),
        ]);
    }
}
