<?php

namespace App\Http\Resources;

use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Anunciante dentro de Property.user nas rotas públicas: sem e-mail (seção 7.1).
 *
 * @mixin User
 */
class PropertyOwnerResource extends JsonResource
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
            'phone' => $this->phone,
            'avatar' => PropertyImage::publicUrl($this->avatar),
            'account_type' => $this->account_type,
            'creci' => $this->creci,
        ];
    }
}
