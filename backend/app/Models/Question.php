<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\Settings;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une question du jeu. Le thème est un code de config/duel.php ; les textes sont dans question_translations.
 * Statuts : draft, pending (« À valider »), published, retired.
 */
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'ref', 'theme', 'event', 'difficulty', 'correct_index', 'source', 'status',
        'author_id', 'valid_from', 'valid_until', 'country',
    ];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_until' => 'date', 'validated_at' => 'datetime'];
    }

    // Les compteurs de parties s'incrémentent par requête directe (DuelEngine) : ils ne passent pas par le journal.
    public function auditIdentity(): array
    {
        return array_filter(['ref' => $this->ref]);
    }

    /** « À compléter » n'est pas une source : même règle qu'à l'import. */
    public function hasSource(): bool
    {
        return filled($this->source) && ! preg_match('/^\s*[àa] compl[ée]ter/iu', $this->source);
    }

    /** L'auteur ou le dernier membre à l'avoir modifiée : ni l'un ni l'autre ne la valide. */
    public function writtenBy(AdminUser $user): bool
    {
        return in_array($user->id, [$this->author_id, $this->last_edited_by], true);
    }

    /** Taux de réussite en pourcentage ; nul tant que la question n'a pas assez de parties pour qu'il dise quelque chose. */
    public function successRate(): ?int
    {
        if ($this->plays_count < max(1, app(Settings::class)->int('quality.min_plays'))) {
            return null;
        }

        return (int) round(100 * $this->correct_count / $this->plays_count);
    }

    /** Alerte « À retirer » : question en jeu, trop facile ou trop difficile d'après les seuils des réglages. */
    public function toRetire(): bool
    {
        $rate = $this->successRate();
        $settings = app(Settings::class);

        return $this->status === 'published' && $rate !== null
            && ($rate > $settings->int('quality.rate_high') || $rate < $settings->int('quality.rate_low'));
    }

    /** @return HasMany<QuestionReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(QuestionReport::class);
    }

    /** @return HasOne<QuestionTranslation, $this> */
    public function fr(): HasOne
    {
        return $this->hasOne(QuestionTranslation::class)->where('locale', 'fr');
    }

    /** @return HasOne<QuestionTranslation, $this> */
    public function en(): HasOne
    {
        return $this->hasOne(QuestionTranslation::class)->where('locale', 'en');
    }

    /** @return HasMany<QuestionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(QuestionTranslation::class);
    }
}
