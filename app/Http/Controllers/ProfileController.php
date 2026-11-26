<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicProfileResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Perfis públicos (seção 8.6).
 */
#[Group('Perfis', 'Perfis públicos dos anunciantes, sem telefone e sem e-mail.', weight: 6)]
class ProfileController extends Controller
{
    /**
     * Listar perfis
     *
     * Todos os anunciantes. `properties_count` conta só os imóveis públicos.
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        $profiles = User::advertisers()
            ->withCount(['properties' => fn ($query) => $query->public()])
            ->orderBy('name')
            ->get();

        return PublicProfileResource::collection($profiles);
    }

    /**
     * Ver perfil
     *
     * Perfil com os imóveis públicos do anunciante. A equipe Dommus sem anúncios dá `404`.
     *
     * @unauthenticated
     */
    public function show(string $username): PublicProfileResource
    {
        $profile = User::advertisers()
            ->where('username', $username)
            ->withCount(['properties' => fn ($query) => $query->public()])
            ->with(['properties' => fn ($query) => $query->public()->with(['images', 'user'])->orderByDesc('created_at')->orderByDesc('id')])
            ->first();

        if ($profile === null) {
            throw new NotFoundHttpException('Perfil não encontrado.');
        }

        return new PublicProfileResource($profile);
    }
}
