<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    // Gera o username a partir do nome
    private function generateUsername(string $name): string
    {
        // Remove acentos
        $username = iconv('UTF-8', 'ASCII//TRANSLIT', $name);
        // Remove caracteres especiais e espaços
        $username = preg_replace('/[^a-zA-Z0-9]/', '', $username);
        // Converte para camelCase
        $username = Str::camel($username);
        // Primeira letra minúscula
        return lcfirst($username);
    }

    // Buscar perfil pelo username
    public function show(string $username)
    {
        // Busca todos os usuários e encontra pelo username gerado
        $users = User::all();
        $user = null;

        foreach ($users as $u) {
            if ($this->generateUsername($u->name) === $username) {
                $user = $u;
                break;
            }
        }

        if (!$user) {
            return response()->json(['message' => 'Perfil não encontrado'], 404);
        }

        // Busca os imóveis do usuário
        $properties = Property::with('images')
            ->where('user_id', $user->id)
            ->where('status', 'available')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $this->generateUsername($user->name),
            'bio' => $user->bio,
            'avatar' => $user->avatar,
            'phone' => $user->phone,
            'creci' => $user->creci,
            'created_at' => $user->created_at,
            'properties_count' => $properties->count(),
            'properties' => $properties,
        ]);
    }

    // Listar todos os corretores com imóveis
    public function index()
    {
        $usersWithProperties = User::whereHas('properties', function ($query) {
            $query->where('status', 'available');
        })->withCount(['properties' => function ($query) {
            $query->where('status', 'available');
        }])->get();

        $profiles = $usersWithProperties->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $this->generateUsername($user->name),
                'bio' => $user->bio,
                'avatar' => $user->avatar,
                'creci' => $user->creci,
                'properties_count' => $user->properties_count,
            ];
        });

        return response()->json($profiles);
    }
}
