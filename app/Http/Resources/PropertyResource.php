<?php

namespace App\Http\Resources;

use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Property
 */
class PropertyResource extends JsonResource
{
    /**
     * Admin recebe o User completo (com e-mail); o resto, só o público (seção 8.8).
     */
    protected bool $withFullUser = false;

    public function withFullUser(): static
    {
        $this->withFullUser = true;

        return $this;
    }

    /**
     * Com `show_exact_location = false`, o ponto exato e o número só saem para o dono e a equipe (seção 6.11).
     * Sem chamar isto, a resposta é a pública: nenhuma rota pública esquece de esconder.
     */
    protected bool $withExactLocation = false;

    public function withExactLocation(bool $exact = true): static
    {
        $this->withExactLocation = $exact;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hidesExactLocation = ! $this->withExactLocation && ! $this->show_exact_location;
        [$latitude, $longitude] = $hidesExactLocation
            ? ($this->resource->approximateLocation() ?? [null, null])
            : [$this->latitude, $this->longitude];

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'transaction_type' => $this->transaction_type,
            'price' => $this->price,
            'rent_price' => $this->rent_price,
            'area' => $this->area,
            'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms,
            'parking_spaces' => $this->parking_spaces,
            'street' => $this->street,
            'number' => $hidesExactLocation ? null : $this->number,
            'neighborhood' => $this->neighborhood,
            'city' => $this->city,
            'state' => $this->state,
            'zip_code' => $this->zip_code,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'show_exact_location' => $this->show_exact_location,
            'features' => $this->features ?? [],
            'status' => $this->status,
            'is_active' => $this->is_active,
            'moderation_status' => $this->moderation_status,
            'moderation_reason' => $this->moderation_reason,
            'moderated_at' => $this->moderated_at,
            'is_featured' => $this->is_featured,
            'featured_at' => $this->featured_at,
            'accepts_financing' => $this->accepts_financing,
            'mcmv_track' => $this->mcmv_track,
            'mcmv_down_payment' => $this->mcmv_down_payment,
            'views' => $this->views,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'images' => PropertyImageResource::collection($this->whenLoaded('images', fn () => $this->images, [])),
            'user' => $this->whenLoaded('user', fn () => $this->withFullUser
                ? new UserResource($this->user)
                : new PropertyOwnerResource($this->user)),
        ];
    }
}
