<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pessoas com o site aberto agora, para o contador do /admin (seção 10, tabela 5.10).
 */
class PresenceTracker
{
    /**
     * Registra o sinal de presença. Devolve false quando não conta (equipe ou robô).
     */
    public function ping(?User $user, string $visitorId, ?string $userAgent): bool
    {
        if ($user?->isStaff()) {
            return false;
        }

        if ($this->isBot($userAgent)) {
            return false;
        }

        // Sem IP no hash: o IP do celular muda e, com CGNAT, muita gente divide o mesmo
        $hash = hash('sha256', $visitorId.'|'.config('app.key'));

        DB::table('site_presence')->upsert(
            [['visitor_hash' => $hash, 'last_seen_at' => now()]],
            ['visitor_hash'],
            ['last_seen_at'],
        );

        return true;
    }

    public function onlineCount(): int
    {
        return DB::table('site_presence')
            ->where('last_seen_at', '>=', now()->subSeconds($this->windowSeconds()))
            ->count();
    }

    public function windowSeconds(): int
    {
        return (int) config('dommus.presence_window_seconds');
    }

    public function prune(): int
    {
        return DB::table('site_presence')->where('last_seen_at', '<', now()->subHour())->delete();
    }

    private function isBot(?string $userAgent): bool
    {
        if ($userAgent === null || $userAgent === '') {
            return false;
        }

        return Str::contains(mb_strtolower($userAgent), config('dommus.bot_user_agents'));
    }
}
