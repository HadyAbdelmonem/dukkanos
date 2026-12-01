<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Application health (F1.4). No authentication: load balancers and monitors
 * call it. The database is checked with a real PDO ping; a down database
 * reports `degraded` with HTTP 503 instead of pretending everything is fine.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $database = 'ok';

        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $database = 'down';
        }

        $status = $database === 'ok' ? 'ok' : 'degraded';

        return response()->json([
            'status' => $status,
            'app' => config('app.name'),
            'version' => app()->version(),
            'database' => $database,
            'time' => now()->toIso8601String(),
        ], $status === 'ok' ? 200 : 503);
    }
}
