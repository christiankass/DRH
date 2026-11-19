<?php

namespace App\Modules\Core\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::selectOne('select 1');
            $database = 'ok';
        } catch (Throwable) {
            $database = 'unavailable';
        }

        return response()->json(
            ['status' => $database === 'ok' ? 'ok' : 'degraded', 'database' => $database],
            $database === 'ok' ? 200 : 503
        );
    }
}
