<?php

namespace App\Models;

use Database\Factories\QuestionTranslationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Énoncé, quatre réponses et explication d'une question dans une langue. */
class QuestionTranslation extends Model
{
    /** @use HasFactory<QuestionTranslationFactory> */
    use HasFactory;

    protected $fillable = ['question_id', 'locale', 'prompt', 'answers', 'explanation'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
