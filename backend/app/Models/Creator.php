<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\CreatorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Créateur d'un parcours (guide, musée, historien) : il touche une part de chaque vente. */
class Creator extends Model
{
    /** @use HasFactory<CreatorFactory> */
    use Auditable, HasFactory;

    public const TYPES = ['guide', 'museum', 'historian'];

    protected $fillable = ['name', 'type', 'payout_contact'];

    /** Coordonnées de reversement : « *** » au journal, absentes des réponses. */
    protected $hidden = ['payout_contact'];

    /** @return HasMany<Trail, $this> */
    public function trails(): HasMany
    {
        return $this->hasMany(Trail::class);
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }
}
