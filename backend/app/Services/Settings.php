<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use LogicException;

/** Réglages du jeu, lus depuis le cache. Toute écriture vide le cache et passe au journal d'audit. */
class Settings
{
    public const KEYS = [
        'duel.questions', 'duel.seconds', 'duel.points', 'duel.bonus_max', 'duel.min_ms',
        'quality.rate_high', 'quality.rate_low', 'quality.min_plays', 'notifications.per_day', 'notifications.sms_per_day',
        'anticheat.pair_per_hour', 'anticheat.fast_answers',
        'sms.per_phone_per_day', 'sms.per_player_per_day', 'sms.per_ip_per_day', 'sms.global_per_day',
        'locales', 'maintenance', 'analytics.enabled', 'payments.pending_minutes', 'features',
        'legal.rules', 'legal.privacy', // textes par langue : { "fr": "…", "en": "…" }
    ];

    /**
     * Réglages du moteur de duel (lot 2), posés par le seeder. La page Réglages les enregistre avec KEYS,
     * dans un bloc à part que la démo ne montre pas.
     */
    public const ENGINE_KEYS = [
        'duel.search_seconds', 'duel.resume_seconds', 'duel.grace_ms', 'duel.elo_k', 'duel.elo_window',
        'duel.per_hour', 'duel.min_themes', 'duel.mix', 'duel.event_share', 'duel.city_divisor',
        'daily.questions', 'streak.jokers_per_week', 'reports.suspend_after',
    ];

    private const CACHE_KEY = 'settings';

    /** @var array<string, mixed>|null Lecture gardée le temps d'une requête (service « scoped ») */
    private ?array $loaded = null;

    /**
     * Un duel lit une dizaine de réglages par requête : le cache n'est interrogé qu'une fois (test de charge
     * du lot 4). Une modification faite ailleurs est vue à la requête suivante.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->loaded ??= Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * Un réglage entier dont le moteur ne peut pas se passer. Un réglage absent s'arrête ici, bruyamment,
     * plutôt que de valoir zéro dans un calcul de score.
     */
    public function int(string $key): int
    {
        $value = $this->get($key);

        if (! is_numeric($value)) {
            throw new LogicException("Réglage manquant ou invalide : {$key}. Lancez « php artisan db:seed ».");
        }

        return (int) $value;
    }

    /** À appeler après toute écriture qui ne passe pas par set() : le seeder, par exemple. */
    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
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

        $this->flush();
    }
}
