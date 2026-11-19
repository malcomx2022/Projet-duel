<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Lot offert par un sponsor pour une saison. Statuts : to_assign, assigned, delivered. */
class Reward extends Model
{
    use Auditable;

    protected $fillable = ['label', 'season_id', 'sponsor_id', 'condition', 'winner_id', 'status'];

    public function auditIdentity(): array
    {
        return ['label' => $this->label];
    }
}
