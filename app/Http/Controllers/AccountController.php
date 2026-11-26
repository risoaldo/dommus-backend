<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvatarRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ImageStorage;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * "Minha conta" (seção 8.2).
 */
#[Group('Minha conta', 'Dados do usuário logado e foto de perfil.', weight: 2)]
class AccountController extends Controller
{
    /**
     * Usuário logado
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load('staffMember'));
    }

    /**
     * Atualizar a conta
     *
     * Aceita só `name`, `phone`, `bio` e `creci` (todos opcionais). E-mail, username, tipo de conta e senha não mudam aqui.
     * O telefone é gravado só com dígitos; `bio` vazia vira `null`.
     */
    public function update(UpdateUserRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (array_key_exists('name', $data)) {
            $data['name'] = trim($data['name']);
        }

        if (array_key_exists('bio', $data)) {
            $data['bio'] = $data['bio'] === null || trim($data['bio']) === '' ? null : trim($data['bio']);
        }

        if (array_key_exists('phone', $data) && $data['phone'] === '') {
            $data['phone'] = null;
        }

        if (array_key_exists('creci', $data) && ! in_array($user->account_type, User::CRECI_ACCOUNT_TYPES, true)) {
            $data['creci'] = null;
        }

        // Só esses campos: e-mail, username, tipo, senha e avatar não mudam aqui
        $user->update(collect($data)->only(['name', 'phone', 'bio', 'creci'])->all());

        return new UserResource($user->load('staffMember'));
    }

    /**
     * Enviar foto de perfil
     *
     * `multipart/form-data` com o campo `avatar` (JPEG, PNG ou WebP, até 2 MB). Substitui e apaga a foto anterior.
     * Devolve o usuário completo, para o front atualizar o `localStorage`.
     */
    public function storeAvatar(AvatarRequest $request, ImageStorage $storage): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $previous = $user->avatar;

        $user->update(['avatar' => $storage->storeAvatar($user->id, $request->file('avatar'))]);
        $storage->delete($previous);

        return new UserResource($user->load('staffMember'));
    }

    /**
     * Remover foto de perfil
     */
    public function destroyAvatar(Request $request, ImageStorage $storage): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        $storage->delete($user->avatar);
        $user->update(['avatar' => null]);

        return new UserResource($user->load('staffMember'));
    }
}
