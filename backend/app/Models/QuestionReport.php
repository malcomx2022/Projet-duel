<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Signalement d'une question par un joueur. Statuts : open, handled.
 * Créé par le jeu (QuestionReports::report), traité dans l'administration (QuestionReports::handle).
 */
class QuestionReport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
