<?php

namespace App\Models;

use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une question du jeu. Le thème est un code de config/duel.php ; les textes sont dans question_translations.
 * Statuts : draft, pending (« À valider »), published, retired.
 */
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ref', 'theme', 'event', 'difficulty', 'correct_index', 'source', 'status',
        'author_id', 'valid_from', 'valid_until', 'country',
    ];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_until' => 'date', 'validated_at' => 'datetime'];
    }

    /** @return HasMany<QuestionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(QuestionTranslation::class);
    }
}
