<?php

// [SISTEMA]

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'identificador' => $this->id,
            'nom' => $this->first_name,
            'llinatge' => $this->last_name,
            'dni' => $this->dni,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => 'y',
            'role' => $this->whenLoaded('role', fn () => $this->role?->name, fn () => $this->role?->name),
            'comments' => CommentResource::collection($this->whenLoaded('comments')),
        ];
    }
}
