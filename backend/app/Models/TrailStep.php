<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\TrailStepFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Étape d'un parcours. Le code QR et la réponse sont des secrets : ils ne partent jamais au client
 * (attributs cachés) et le journal n'en garde que « *** ».
 */
class TrailStep extends Model
{
    /** @use HasFactory<TrailStepFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['trail_id', 'position', 'qr_code', 'answer', 'card_id'];

    protected $hidden = ['qr_code', 'answer'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return BelongsTo<Trail, $this> */
    public function trail(): BelongsTo
    {
        return $this->belongsTo(Trail::class);
    }

    /** @return HasMany<TrailStepTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(TrailStepTranslation::class);
    }

    /** Le texte dans cette langue, en français à défaut. */
    public function text(string $locale): ?TrailStepTranslation
    {
        return $this->translations->firstWhere('locale', $locale) ?? $this->translations->firstWhere('locale', 'fr');
    }

    /** @return HasOne<TrailStepTranslation, $this> */
    public function fr(): HasOne
    {
        return $this->hasOne(TrailStepTranslation::class)->where('locale', 'fr');
    }

    public function auditIdentity(): array
    {
        return ['trail_id' => $this->trail_id, 'position' => $this->position];
    }
}
