<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une question envoyée à un joueur, puis sa réponse. La ligne naît à l'envoi (served_at) : c'est le serveur
 * qui horodate, à la milliseconde. answered_at reste nul tant que le joueur n'a pas répondu.
 */
class DuelAnswer extends Model
{
    // Millisecondes gardées à l'écriture ; le format par défaut de Laravel les couperait.
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'duel_id', 'player_id', 'position', 'answer_index', 'is_correct', 'elapsed_ms', 'points', 'served_at', 'answered_at',
    ];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean', 'served_at' => 'datetime', 'answered_at' => 'datetime'];
    }
}
