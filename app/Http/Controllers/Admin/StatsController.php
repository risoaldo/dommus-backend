<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

/**
 * Visão geral do /admin (seção 7.8).
 */
#[Group('Admin', 'Somente equipe Dommus com papel admin: `401` sem token, `403` para os demais.', weight: 8)]
class StatsController extends Controller
{
    /**
     * Números da plataforma
     *
     * Sem a equipe nas contagens de usuários. `by_type` traz sempre todas as chaves; `none` = conta sem tipo.
     * `properties.published` = aprovado, visível e disponível, de conta não suspensa.
     *
     * @response array{users: array{total: int, by_type: array{corretor: int, imobiliaria: int, construtora: int, particular: int, none: int}, last_7_days: int}, properties: array{total: int, pending: int, approved: int, rejected: int, published: int, mcmv: int}, leads: array{total: int, mcmv: int, last_30_days: int, new: int}}
     */
    public function __invoke(): JsonResponse
    {
        $byType = array_fill_keys([...User::ACCOUNT_TYPES, 'none'], 0);

        User::advertisers()
            ->selectRaw('account_type, count(*) as total')
            ->groupBy('account_type')
            ->get()
            ->each(function ($row) use (&$byType) {
                $byType[$row->account_type ?? 'none'] = (int) $row->total;
            });

        $properties = Property::query()
            ->selectRaw("count(*) as total,
                sum(case when moderation_status = 'pending' then 1 else 0 end) as pending,
                sum(case when moderation_status = 'approved' then 1 else 0 end) as approved,
                sum(case when moderation_status = 'rejected' then 1 else 0 end) as rejected,
                sum(case when moderation_status = 'approved' and is_active = 1 and status = 'available' and user_id not in (select id from users where suspended_at is not null) then 1 else 0 end) as published,
                sum(case when accepts_financing = 1 then 1 else 0 end) as mcmv")
            ->toBase()
            ->first();

        $leads = Lead::query()
            ->selectRaw("count(*) as total,
                sum(case when is_mcmv = 1 then 1 else 0 end) as mcmv,
                sum(case when status = 'new' then 1 else 0 end) as new_count,
                sum(case when created_at >= ? then 1 else 0 end) as last_30_days", [now()->subDays(30)])
            ->toBase()
            ->first();

        return response()->json([
            'users' => [
                'total' => array_sum($byType),
                'by_type' => $byType,
                'last_7_days' => User::advertisers()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'properties' => [
                'total' => (int) $properties->total,
                'pending' => (int) $properties->pending,
                'approved' => (int) $properties->approved,
                'rejected' => (int) $properties->rejected,
                'published' => (int) $properties->published,
                'mcmv' => (int) $properties->mcmv,
            ],
            'leads' => [
                'total' => (int) $leads->total,
                'mcmv' => (int) $leads->mcmv,
                'last_30_days' => (int) $leads->last_30_days,
                'new' => (int) $leads->new_count,
            ],
        ]);
    }
}
