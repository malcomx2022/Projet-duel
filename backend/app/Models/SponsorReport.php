<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Bilan figé d'un sponsor : ses mesures d'audience et ses tournois à la clôture de sa saison.
 * Écrit une seule fois, par App\Services\SponsorReports::freeze ; le gel est noté au journal sur le sponsor.
 */
class SponsorReport extends Model
{
    protected $fillable = ['sponsor_id', 'season_id', 'metrics', 'frozen_at'];

    protected function casts(): array
    {
        return ['metrics' => 'array', 'frozen_at' => 'datetime'];
    }
}
