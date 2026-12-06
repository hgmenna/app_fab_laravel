<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamCompetition extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['state' => 'array', 'is_public' => 'boolean'];

    public function tournamentModality()
    {
        return $this->belongsTo(TournamentModality::class);
    }
}
