<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sponsor d'une saison. Formules : bronze, silver, gold. Statuts : prospect, signed, paid. Montant entier, en XOF. */
class Sponsor extends Model
{
    use Auditable;

    protected $fillable = ['name', 'sector', 'tier', 'amount', 'currency', 'season_id', 'contact', 'status'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }
}
