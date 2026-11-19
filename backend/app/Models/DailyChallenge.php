<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Le défi d'un jour de Cotonou : cinq questions figées, les mêmes pour tous les joueurs. */
class DailyChallenge extends Model
{
    protected $fillable = ['played_on', 'country', 'question_ids'];

    protected function casts(): array
    {
        return ['played_on' => 'date:Y-m-d', 'question_ids' => 'array'];
    }
}
