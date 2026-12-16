<?php

// [SISTEMA]

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $average = null;
        if ($this->countScore > 0) {
            $calc = round($this->totalScore / $this->countScore, 2);
            $average = fmod($calc, 1.0) === 0.0 ? (int) $calc : $calc;
        }

        return [
            'id' => $this->id,
            'partit' => $this->homeTeam->name.' vs '.$this->awayTeam->name,
            'resultat' => $this->goals_home.' - '.$this->goals_away,
            'data' => $this->day,
            'hora' => $this->hour,
            'mitjana' => $average,
            'comments' => CommentResource::collection($this->whenLoaded('comments')),
        ];
    }

    /**
     * Always wrap single EventResource responses in "data" despite the inner "data" (date) key.
     */
    public function toResponse($request): JsonResponse
    {
        return response()->json(array_merge(
            [static::$wrap => $this->resolve($request)],
            $this->with($request),
            $this->additional
        ));
    }
}
