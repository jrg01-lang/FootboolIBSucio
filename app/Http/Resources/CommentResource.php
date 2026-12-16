<?php

// [SISTEMA]

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'comentari' => $this->comment,
            'status/score' => $this->status.' / '.$this->score,
            'partit' => $this->whenLoaded('event', function () {
                if ($this->event->relationLoaded('homeTeam') && $this->event->relationLoaded('awayTeam')) {
                    return $this->event->homeTeam->name.' vs '.$this->event->awayTeam->name;
                }

                return $this->event->id;
            }),
            'data_partit' => $this->whenLoaded('event', fn () => $this->event->day),
            'images' => ImageResource::collection($this->whenLoaded('images')),
        ];
    }
}
