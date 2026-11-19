<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Season extends Model
{
    use Auditable;

    // Le statut n'y est pas : il ne change que par App\Services\Seasons.
    protected $fillable = ['name', 'starts_on', 'ends_on', 'event', 'sponsor_id'];

    /** @return BelongsTo<Sponsor, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'closed_at' => 'datetime'];
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }

    /** La saison en cours de jeu : c'est elle qui reçoit les points des villes. Nul hors saison. */
    public static function active(): ?self
    {
        return self::query()->where('status', 'active')->orderBy('starts_on')->first();
    }

    /** La saison active, sinon la prochaine programmée. */
    public static function current(): ?self
    {
        return self::query()
            ->whereIn('status', ['active', 'scheduled'])
            ->orderByRaw("status = 'active' desc")
            ->orderBy('starts_on')
            ->first();
    }
}
