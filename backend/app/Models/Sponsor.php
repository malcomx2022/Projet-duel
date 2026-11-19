<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Sponsor d'une saison. Formules : bronze, silver, gold. Statuts : prospect, signed, paid. Montant entier, en XOF. */
class Sponsor extends Model
{
    use Auditable;

    protected $fillable = ['name', 'sector', 'tier', 'amount', 'currency', 'season_id', 'contact', 'status'];

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }
}
