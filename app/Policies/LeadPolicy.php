<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LeadPolicy
{
    public function update(User $user, Lead $lead): Response
    {
        return $user->id === $lead->advertiser_id
            ? Response::allow()
            : Response::deny('Você só pode alterar os seus leads.');
    }
}
