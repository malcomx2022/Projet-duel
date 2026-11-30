<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un import en lot de l'administration : ce qui a été créé en brouillon, et le rapport des lignes rejetées.
 * Écrit une fois par QuestionBatchImporter, jamais modifié ensuite ; sa ligne au journal est « question.imported ».
 */
class QuestionImport extends Model
{
    protected $fillable = ['admin_user_id', 'theme', 'event', 'difficulty', 'lines_total', 'created_count', 'rejected_count', 'errors'];

    protected function casts(): array
    {
        return ['errors' => 'array', 'difficulty' => 'integer', 'lines_total' => 'integer', 'created_count' => 'integer', 'rejected_count' => 'integer'];
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'import_id');
    }
}
