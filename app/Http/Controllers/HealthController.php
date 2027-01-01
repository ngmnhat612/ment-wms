<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');

            return response()
                ->json([
                    'status' => 'ok',
                    'database' => 'ok',
                ], 200)
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $e) {
            Log::error('Healthcheck database probe failed', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return response()
                ->json([
                    'status' => 'error',
                    'database' => 'unavailable',
                ], 503)
                ->header('Cache-Control', 'no-store');
        }
    }
}
