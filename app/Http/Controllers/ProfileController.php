<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicProfileResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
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
     * Sem filtro: todos os anunciantes, em ordem alfabética. `properties_count` conta só os imóveis públicos.
     *
     * - `professionals=1`: só corretores, imobiliárias e construtoras, quem tem mais imóveis públicos primeiro
     *   (página /corretores; quem não tem imóvel no ar fica no fim).
     * - `with_properties=1`: só quem tem pelo menos 1 imóvel público (fileira "Corretores e imobiliárias" da Home).
     * - `account_type`: só aquele tipo de conta.
     * - `limit`: no máximo N perfis (até 100).
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'professionals' => ['sometimes', 'boolean'],
            'with_properties' => ['sometimes', 'boolean'],
            'account_type' => ['sometimes', Rule::in(User::ACCOUNT_TYPES)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::advertisers()
            ->notSuspended()
            ->withCount(['properties' => fn ($query) => $query->public()]);

        if ($request->boolean('professionals')) {
            $query->whereIn('account_type', User::PROFESSIONAL_ACCOUNT_TYPES)
                ->orderByDesc('properties_count');
        }

        if ($request->boolean('with_properties')) {
            $query->whereHas('properties', fn ($query) => $query->public());
        }

        $profiles = $query
            ->when($filters['account_type'] ?? null, fn ($query, $type) => $query->where('account_type', $type))
            ->orderBy('name')
            ->orderBy('id')
            ->when($filters['limit'] ?? null, fn ($query, $limit) => $query->limit((int) $limit))
            ->get();

        return PublicProfileResource::collection($profiles);
    }

    /**
     * Ver perfil
     *
     * Perfil com os imóveis públicos do anunciante. A equipe Dommus sem anúncios e a conta suspensa dão `404`.
     *
     * @unauthenticated
     */
    public function show(string $username): PublicProfileResource
    {
        $profile = User::advertisers()
            ->notSuspended()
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
