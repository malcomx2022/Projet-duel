<?php

namespace App\Services;

use App\Models\ApiEndpointSetting;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Réglages des points d'accès de l'API (module « Points d'accès ») : activé ou non, limite par minute.
 * Lus en cache : aucune requête en base de plus par appel du jeu. Le cache se vide dès qu'un réglage change
 * (App\Models\ApiEndpointSetting).
 */
class Endpoints
{
    public const CACHE_KEY = 'api:endpoints';

    /**
     * Ne se coupent jamais : le point de santé dit si le service répond, et le lien de désabonnement d'un SMS
     * doit toujours aboutir. CheckMaintenance les laisse passer aussi.
     */
    public const ALWAYS_OPEN = ['GET /api/v1/health', 'POST /api/v1/notifications/unsubscribe'];

    /**
     * Fermés tant qu'un administrateur ne les ouvre pas, même sans ligne en base : le scan du QR d'un commerçant
     * et l'utilisation d'un coupon (constat 16 du lot 8).
     */
    public const CLOSED_BY_DEFAULT = ['POST /api/v1/qr/{code}/scan', 'POST /api/v1/coupons/{code}/redeem'];

    /** @return array{enabled: bool, limit: ?int} */
    public function for(string $method, string $path): array
    {
        $key = "{$method} {$path}";

        if (in_array($key, self::ALWAYS_OPEN, true)) {
            return ['enabled' => true, 'limit' => null];
        }

        // Cinq minutes au plus : si une lecture croise un changement et remet l'ancienne valeur, elle ne dure pas.
        $settings = Cache::remember(self::CACHE_KEY, 300, fn () => ApiEndpointSetting::all()
            ->mapWithKeys(fn (ApiEndpointSetting $setting) => [
                "{$setting->method} {$setting->path}" => ['enabled' => $setting->enabled, 'limit' => $setting->limit_per_minute],
            ])->all());

        // Une route que la synchronisation n'a pas encore vue est ouverte, sauf celles qui naissent fermées.
        return $settings[$key] ?? ['enabled' => ! in_array($key, self::CLOSED_BY_DEFAULT, true), 'limit' => null];
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ajoute une ligne par route nouvelle de l'API. Ne touche à aucun réglage déjà fait. Une route disparue est
     * seulement signalée, sauf avec $prune : sa ligne est alors supprimée, une par une, pour le journal.
     *
     * @return array{added: list<string>, missing: list<string>}
     */
    public function sync(bool $prune = false): array
    {
        $routes = $this->routes();
        $known = ApiEndpointSetting::all()->keyBy(fn (ApiEndpointSetting $setting) => "{$setting->method} {$setting->path}");
        $added = [];

        foreach ($routes as $key => $route) {
            if ($known->has($key)) {
                continue;
            }

            [$method, $path] = explode(' ', $key, 2);
            ApiEndpointSetting::create([
                'method' => $method,
                'path' => $path,
                'auth' => $this->auth($route),
                'enabled' => ! in_array($key, self::CLOSED_BY_DEFAULT, true),
            ]);
            $added[] = $key;
        }

        $missing = $known->diffKeys($routes);

        if ($prune) {
            $missing->each->delete();
        }

        return ['added' => $added, 'missing' => $missing->keys()->all()];
    }

    /** @return Collection<string, RoutingRoute> « GET /api/v1/cards » => la route */
    private function routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api/v1/'))
            ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
                ->reject(fn (string $method) => $method === 'HEAD')
                ->mapWithKeys(fn (string $method) => ["{$method} /{$route->uri()}" => $route]));
    }

    private function auth(RoutingRoute $route): string
    {
        $middleware = array_filter($route->gatherMiddleware(), 'is_string');

        return match (true) {
            in_array('auth:sanctum', $middleware, true) => 'player',
            preg_grep('/^partner:/', $middleware) !== [] => 'api_key',
            str_starts_with($route->uri(), 'api/v1/webhooks/') => 'signature',
            default => 'none',
        };
    }
}
