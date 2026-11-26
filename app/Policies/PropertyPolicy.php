<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PropertyPolicy
{
    /**
     * A equipe Dommus não anuncia (seção 6.6).
     */
    public function create(User $user): Response
    {
        return $user->isStaff()
            ? Response::deny('Contas da equipe Dommus não podem anunciar.')
            : Response::allow();
    }

    public function update(User $user, Property $property): Response
    {
        return $this->owns($user, $property);
    }

    public function delete(User $user, Property $property): Response
    {
        return $this->owns($user, $property);
    }

    private function owns(User $user, Property $property): Response
    {
        return $user->id === $property->user_id
            ? Response::allow()
            : Response::deny('Você só pode alterar os seus anúncios.');
    }
}
