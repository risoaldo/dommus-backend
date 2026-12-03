<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeleteUserRequest;
use App\Http\Requests\SuspendUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\Property;
use App\Models\User;
use App\Services\ImageStorage;
use App\Services\Jwt\AuthSessionService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anunciantes: lista, suspensão e exclusão (seções 6.13 e 7.9).
 */
#[Group('Admin', 'Somente equipe Dommus com papel admin: `401` sem token, `403` para os demais.', weight: 8)]
class UserController extends Controller
{
    /**
     * Anunciantes
     *
     * Usuário completo mais `properties_count`, `pending_count`, `leads_count` e os dados de suspensão. Sem a equipe; mais novos primeiro.
     */
    public function index(): AnonymousResourceCollection
    {
        $users = $this->withCounts(User::advertisers())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return AdminUserResource::collection($users);
    }

    /**
     * Suspender anunciante
     *
     * Exige `reason` (até 1000 caracteres). Encerra todas as sessões da conta na hora, tira os anúncios do site
     * e dos destaques e recusa o login com o aviso de suspensão. Nada é apagado. Membro da equipe dá `422`.
     * Suspender de novo só troca o motivo.
     */
    public function suspend(SuspendUserRequest $request, User $user, AuthSessionService $sessions): AdminUserResource
    {
        $this->refuseStaff($user, 'suspender');

        DB::transaction(function () use ($request, $user, $sessions) {
            $user->forceFill([
                'suspended_at' => $user->suspended_at ?? now(),
                'suspended_reason' => $request->validated('reason'),
                'suspended_by' => $request->user()->id,
            ])->save();

            $sessions->revokeAll($user, 'suspended');

            // Destaque é curadoria: a conta reativada não volta a ter destaque sozinha
            $user->properties()->where('is_featured', true)->update(['is_featured' => false, 'featured_at' => null]);
        });

        Cache::forget(Property::FEATURED_CACHE_KEY);

        return new AdminUserResource($this->fresh($user));
    }

    /**
     * Reativar anunciante
     *
     * Tira a suspensão: a pessoa volta a entrar, e os anúncios voltam ao site como estavam (moderação e visibilidade não mudam).
     */
    public function unsuspend(User $user): AdminUserResource
    {
        $user->forceFill(['suspended_at' => null, 'suspended_reason' => null, 'suspended_by' => null])->save();

        Cache::forget(Property::FEATURED_CACHE_KEY);

        return new AdminUserResource($this->fresh($user));
    }

    /**
     * Excluir anunciante
     *
     * Apaga de vez a conta, os anúncios (com as fotos), os leads recebidos, as sessões e a foto de perfil.
     * Exige `email` igual ao da conta, como confirmação (senão `422`). Membro da equipe dá `422`. Não tem volta.
     *
     * @response array{message: string}
     */
    public function destroy(DeleteUserRequest $request, User $user, ImageStorage $storage): JsonResponse
    {
        $this->refuseStaff($user, 'excluir');

        if (mb_strtolower(trim($request->validated('email'))) !== mb_strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => ['O e-mail digitado não é o desta conta.']]);
        }

        $avatar = $user->avatar;

        DB::transaction(function () use ($user) {
            // Um a um, para o evento do imóvel apagar os arquivos das fotos (seção 6.10)
            $user->properties()->get()->each->delete();
            $user->delete();
        });

        $storage->delete($avatar);
        Cache::forget(Property::FEATURED_CACHE_KEY);

        return response()->json(['message' => 'Conta excluída.']);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function withCounts(Builder $query): Builder
    {
        return $query->with('staffMember')->withCount([
            'properties',
            'properties as pending_count' => fn ($query) => $query->where('moderation_status', 'pending'),
            'receivedLeads',
        ]);
    }

    private function fresh(User $user): User
    {
        return $this->withCounts(User::query())->findOrFail($user->id);
    }

    private function refuseStaff(User $user, string $action): void
    {
        $user->loadMissing('staffMember');

        if ($user->isStaff()) {
            throw ValidationException::withMessages(['user' => ["Não dá para {$action} uma conta da equipe Dommus."]]);
        }
    }
}
