<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Titre, récit et énigme d'une étape dans une langue. */
class TrailStepTranslation extends Model
{
    use Auditable;

    protected $fillable = ['trail_step_id', 'locale', 'title', 'story', 'riddle'];

    public function auditIdentity(): array
    {
        return ['trail_step_id' => $this->trail_step_id, 'locale' => $this->locale];
    }
}
