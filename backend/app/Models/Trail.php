<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\TrailFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un parcours payant. Les textes sont dans trail_translations, les étapes dans trail_steps.
 * Le prix encaissé est price_xof ; price_eur n'est qu'affiché (docs/plans/lot-6.md, constat 2).
 */
class Trail extends Model
{
    /** @use HasFactory<TrailFactory> */
    use Auditable, HasFactory, SoftDeletes;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    /** Les cinq types de la démo. */
    public const TYPES = ['self_guided', 'guided', 'remote', 'remote_kids', 'group'];

    /** Seuls ceux-ci se vendent par ce circuit : le guidé et le groupe sont un autre modèle de revenus (constat 5). */
    public const SELLABLE_TYPES = ['self_guided', 'remote', 'remote_kids'];

    protected $fillable = [
        'type', 'theme', 'icon', 'price_xof', 'price_eur', 'creator_id', 'creator_share_percent', 'country', 'status',
    ];

    protected function casts(): array
    {
        return ['price_xof' => 'integer', 'price_eur' => 'integer', 'creator_share_percent' => 'integer'];
    }

    /** Sur place : l'étape se valide par un code QR ; à distance : par la réponse à l'énigme. */
    public function onSite(): bool
    {
        return in_array($this->type, ['self_guided', 'guided', 'group'], true);
    }

    /** @return BelongsTo<Creator, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }

    /** @return HasMany<TrailStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(TrailStep::class)->orderBy('position');
    }

    /** @return HasMany<TrailPurchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(TrailPurchase::class);
    }

    /** @return HasMany<TrailTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(TrailTranslation::class);
    }

    /** Le texte dans cette langue, en français à défaut. */
    public function text(string $locale): ?TrailTranslation
    {
        return $this->translations->firstWhere('locale', $locale) ?? $this->translations->firstWhere('locale', 'fr');
    }

    /** @return HasOne<TrailTranslation, $this> */
    public function fr(): HasOne
    {
        return $this->hasOne(TrailTranslation::class)->where('locale', 'fr');
    }
}
