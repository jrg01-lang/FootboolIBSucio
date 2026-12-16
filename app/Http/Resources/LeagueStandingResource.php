<?php

// [SISTEMA]

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeagueStandingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'identificador' => $this->team_id,
            'nom' => $this->team->name,
            'punts' => (int) $this->points,
            'diferencia_de_gols' => (int) ($this->goalsScored - $this->goalsAgainst),
            'gols_a_favor' => (int) $this->goalsScored,
            'gols_en_contra' => (int) $this->goalsAgainst,
        ];
    }
}
