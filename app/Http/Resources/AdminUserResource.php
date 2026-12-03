<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * User completo mais contagens e suspensão (seção 7.9).
 *
 * @mixin User
 */
class AdminUserResource extends UserResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'properties_count' => (int) $this->properties_count,
            'pending_count' => (int) $this->pending_count,
            'leads_count' => (int) $this->received_leads_count,
            'suspended_at' => $this->suspended_at,
            'suspended_reason' => $this->suspended_reason,
        ];
    }
}
