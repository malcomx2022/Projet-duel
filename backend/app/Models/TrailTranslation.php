<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Nom et résumé d'un parcours dans une langue. */
class TrailTranslation extends Model
{
    use Auditable;

    protected $fillable = ['trail_id', 'locale', 'name', 'summary'];

    public function auditIdentity(): array
    {
        return ['trail_id' => $this->trail_id, 'locale' => $this->locale];
    }
}
