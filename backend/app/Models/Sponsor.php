<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sponsor d'une saison. Formules : bronze, silver, gold. Statuts : prospect, signed, paid. Montant entier, en XOF. */
class Sponsor extends Model
{
    use Auditable { auditValues as baseAuditValues; }

    protected $fillable = ['name', 'sector', 'tier', 'amount', 'currency', 'season_id', 'contact', 'status', 'logo_path', 'theme'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    // Le contact est la coordonnée d'une personne : le journal note qu'il a changé, jamais sa valeur.
    // (Le trait Auditable est composé dans cette classe : sa méthode s'appelle ici sous un autre nom.)
    public function auditValues(array $values): array
    {
        $values = $this->baseAuditValues($values);

        return array_key_exists('contact', $values) && $values['contact'] !== null ? ['contact' => '***'] + $values : $values;
    }

    public function auditIdentity(): array
    {
        return ['name' => $this->name];
    }
}
