<?php

namespace App\Http\Controllers;

use App\Http\Resources\PropertyResource;
use App\Models\Property;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * "Meus Anúncios" (seções 8.4 e 10).
 */
#[Group('Meus anúncios', 'Painel do anunciante.', weight: 5)]
class MyPropertyController extends Controller
{
    /**
     * Meus anúncios
     *
     * Todos os anúncios do usuário logado, em qualquer situação de moderação, visibilidade e status, mais novos primeiro.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $properties = $request->user()->properties()
            ->with(['images', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $resources = PropertyResource::collection($properties);
        $resources->collection->each(fn (PropertyResource $resource) => $resource->withExactLocation());

        return $resources;
    }

    /**
     * Métricas dos meus anúncios
     *
     * Uma linha por anúncio. `views_7d` e `views_30d` contam os últimos 7 e 30 dias com hoje incluído (fuso America/Fortaleza).
     */
    public function stats(Request $request): JsonResponse
    {
        $today = now(config('dommus.metrics_timezone'))->startOfDay();
        $since7 = $today->copy()->subDays(6)->toDateString();
        $since30 = $today->copy()->subDays(29)->toDateString();

        $properties = $request->user()->properties()
            ->withCount([
                'leads as leads_total',
                'leads as leads_30d' => fn ($query) => $query->where('created_at', '>=', now()->subDays(30)),
            ])
            ->orderByDesc('created_at')
            ->get(['id', 'views', 'created_at']);

        $daily = DB::table('property_views_daily')
            ->whereIn('property_id', $properties->pluck('id'))
            ->where('date', '>=', $since30)
            ->groupBy('property_id')
            ->select(
                'property_id',
                DB::raw('sum(views) as views_30d'),
                DB::raw('sum(case when date >= '.DB::getPdo()->quote($since7).' then views else 0 end) as views_7d'),
            )
            ->get()
            ->keyBy('property_id');

        return response()->json($properties->map(fn (Property $property) => [
            'property_id' => $property->id,
            'views_total' => $property->views,
            'views_7d' => (int) ($daily[$property->id]->views_7d ?? 0),
            'views_30d' => (int) ($daily[$property->id]->views_30d ?? 0),
            'leads_total' => (int) $property->leads_total,
            'leads_30d' => (int) $property->leads_30d,
        ])->values());
    }
}
