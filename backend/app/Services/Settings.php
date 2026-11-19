<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** Réglages du jeu, lus depuis le cache. Toute écriture vide le cache et passe au journal d'audit. */
class Settings
{
    public const KEYS = [
        'duel.questions', 'duel.seconds', 'duel.points', 'duel.bonus_max', 'duel.min_ms',
        'quality.rate_high', 'quality.rate_low', 'notifications.per_day',
        'locales', 'maintenance', 'features',
    ];

    private const CACHE_KEY = 'settings';

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $setting = Setting::firstOrNew(['key' => $key]);
        $setting->value = $value;

        // Une valeur inchangée n'écrit rien : ni en base, ni au journal.
        if ($setting->exists && ! $setting->isDirty('value')) {
            return;
        }

        $setting->updated_by = auth('admin')->id();
        $setting->save();

        Cache::forget(self::CACHE_KEY);
    }
}
