<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $services = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function () {
                Cache::put('health', 'ok', 10);
                throw_unless(Cache::get('health') === 'ok');
            }),
            'queue' => $this->check(fn () => Queue::size()),
        ];

        // 503 dès qu'un service est en panne : le contrôle de santé du déploiement s'appuie sur le statut.
        return response()->json(['data' => $services], in_array('down', $services, true) ? 503 : 200);
    }

    private function check(Closure $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $e) {
            report($e);

            return 'down';
        }
    }
}
