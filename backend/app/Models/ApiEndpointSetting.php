<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Endpoints;
use Illuminate\Database\Eloquent\Model;

/** Réglage d'un point d'accès de l'API : activé ou non, et sa limite par minute. Une ligne par route. */
class ApiEndpointSetting extends Model
{
    use Auditable;

    protected $fillable = ['method', 'path', 'description', 'auth', 'enabled', 'limit_per_minute'];

    /** L'intergiciel « endpoint » lit ces réglages en cache : tout changement le vide. */
    protected static function booted(): void
    {
        static::saved(fn () => Endpoints::flush());
        static::deleted(fn () => Endpoints::flush());
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'limit_per_minute' => 'integer'];
    }

    public function auditIdentity(): array
    {
        return ['method' => $this->method, 'path' => $this->path];
    }
}
