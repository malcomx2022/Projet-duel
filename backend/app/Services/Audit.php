<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/** Écrit une ligne au journal d'audit. Toute action d'administration passe par ici. */
class Audit
{
    public static function record(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null): AuditLog
    {
        $actor = auth('admin')->user();

        return AuditLog::create([
            // Sans membre connecté : commande artisan, ou traitement automatique du serveur
            'actor_type' => $actor ? 'admin_user' : (app()->runningInConsole() ? 'console' : 'system'),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $actor ? request()->ip() : null,
        ]);
    }
}
