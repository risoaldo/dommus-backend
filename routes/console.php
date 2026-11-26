<?php

use App\Models\AuthSession;
use App\Services\PresenceTracker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
 * Tarefas agendadas da seção 5.9 (na Hostinger: cron a cada minuto com schedule:run).
 */
Schedule::call(fn () => DB::table('property_view_log')->where('viewed_at', '<', now()->subDays(2))->delete())
    ->name('prune-property-view-log')
    ->daily()
    ->withoutOverlapping();

// Sessões de login vencidas ou revogadas há mais de 7 dias (docs/PLANO-JWT.md, seção 4.5)
Schedule::call(fn () => AuthSession::query()
    ->where(fn ($query) => $query
        ->where('expires_at', '<', now()->subDays(7))
        ->orWhere('revoked_at', '<', now()->subDays(7)))
    ->delete())
    ->name('prune-auth-sessions')
    ->daily()
    ->withoutOverlapping();

// Presença com mais de 1 hora: a contagem já os ignora, a limpeza só evita a tabela crescer (5.10)
Schedule::call(fn () => app(PresenceTracker::class)->prune())
    ->name('prune-site-presence')
    ->hourly()
    ->withoutOverlapping();
