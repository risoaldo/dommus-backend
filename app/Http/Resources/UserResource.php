<?php

namespace App\Http\Resources;

use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * User completo: login, cadastro, /user, avatar e admin (seção 7.1).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'username' => $this->username,
            'account_type' => $this->account_type,
            'creci' => $this->creci,
            'bio' => $this->bio,
            'avatar' => PropertyImage::publicUrl($this->avatar),
            'is_admin' => $this->isAdmin(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
