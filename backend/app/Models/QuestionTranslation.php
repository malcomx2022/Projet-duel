<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\QuestionTranslationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Énoncé, quatre réponses et explication d'une question dans une langue. */
class QuestionTranslation extends Model
{
    /** @use HasFactory<QuestionTranslationFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['question_id', 'locale', 'prompt', 'answers', 'explanation'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }

    public function auditIdentity(): array
    {
        return ['question_id' => $this->question_id, 'locale' => $this->locale];
    }
}
