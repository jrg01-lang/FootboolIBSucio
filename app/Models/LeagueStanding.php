<?php

// [SISTEMA]

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeagueStanding extends Model
{
    protected $table = 'league_standings';

    protected $fillable = ['team_id', 'points', 'goalsScored', 'goalsAgainst'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }
}
