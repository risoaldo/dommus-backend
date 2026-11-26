<?php

namespace App\Http\Resources;

use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Perfil público: sem telefone e sem e-mail (seção 7.4).
 *
 * @mixin User
 */
class PublicProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'bio' => $this->bio,
            'avatar' => PropertyImage::publicUrl($this->avatar),
            'creci' => $this->creci,
            'account_type' => $this->account_type,
            'created_at' => $this->created_at,
            'properties_count' => (int) $this->properties_count,
            'properties' => PropertyResource::collection($this->whenLoaded('properties')),
        ];
    }
}
