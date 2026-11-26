<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Admin', 'Somente equipe Dommus com papel admin: `401` sem token, `403` para os demais.', weight: 8)]
class UserController extends Controller
{
    /**
     * Anunciantes
     *
     * Usuário completo mais `properties_count`, `pending_count` e `leads_count`. Sem a equipe; mais novos primeiro.
     */
    public function __invoke(): AnonymousResourceCollection
    {
        $users = User::advertisers()
            ->with('staffMember')
            ->withCount([
                'properties',
                'properties as pending_count' => fn ($query) => $query->where('moderation_status', 'pending'),
                'receivedLeads',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return AdminUserResource::collection($users);
    }
}
