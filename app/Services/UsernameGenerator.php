<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Username do perfil público (seção 6.7): gerado uma vez no cadastro e nunca muda.
 */
class UsernameGenerator
{
    /**
     * Devolve null quando o nome não gera nada; o chamador usa "user-{id}".
     */
    public function fromName(string $name): ?string
    {
        $base = Str::limit(Str::slug($name), 70, '');
        $base = trim($base, '-');

        if ($base === '') {
            return null;
        }

        $reserved = config('dommus.reserved_usernames');
        $candidate = $base;
        $suffix = 1;

        while (in_array($candidate, $reserved, true) || User::where('username', $candidate)->exists()) {
            $suffix++;
            $candidate = "{$base}-{$suffix}";
        }

        return $candidate;
    }
}
