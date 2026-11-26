<?php

namespace App\Services;

use App\Models\Property;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Vitrine "Imóveis em Destaque" da Home (seção 11).
 */
class FeaturedProperties
{
    public const MAX_LIMIT = 12;

    /**
     * @return Collection<int, Property>
     */
    public function get(int $limit): Collection
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $ids = array_slice($this->rankedIds(), 0, $limit);

        $properties = Property::with(['images', 'user'])->findMany($ids)->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id) => $properties->get($id), $ids))));
    }

    /**
     * Lista é a mesma para todos; os eventos dos models limpam o cache quando algo muda.
     *
     * @return list<int>
     */
    public function rankedIds(): array
    {
        return Cache::remember(Property::FEATURED_CACHE_KEY, now()->addMinutes(5), fn () => $this->rank());
    }

    /**
     * @return list<int>
     */
    private function rank(): array
    {
        $candidates = Property::public()
            ->where('status', 'available')
            ->withCount([
                'images',
                'leads as recent_leads_count' => fn ($query) => $query->where('created_at', '>=', now()->subDays(7)),
            ])
            ->get(['id', 'user_id', 'description', 'is_featured', 'featured_at', 'created_at']);

        $picked = $candidates->where('is_featured', true)
            ->sortByDesc(fn (Property $p) => $p->featured_at?->getTimestamp() ?? 0)
            ->values();

        $byScore = $candidates->where('is_featured', false)
            ->sort(function (Property $a, Property $b) {
                return [$this->score($b), $b->created_at?->getTimestamp(), $b->id]
                    <=> [$this->score($a), $a->created_at?->getTimestamp(), $a->id];
            })
            ->values();

        $result = $picked->pluck('id')->all();
        $owners = $picked->pluck('user_id')->flip()->all();
        $leftovers = [];

        // Um por anunciante; os escolhidos pela equipe contam para essa regra
        foreach ($byScore as $property) {
            if (isset($owners[$property->user_id])) {
                $leftovers[] = $property->id;

                continue;
            }

            $owners[$property->user_id] = true;
            $result[] = $property->id;
        }

        // Poucos anunciantes: completa repetindo, na ordem da pontuação
        return array_slice([...$result, ...$leftovers], 0, self::MAX_LIMIT);
    }

    public function score(Property $property): int
    {
        $score = 0;
        $images = (int) $property->images_count;

        if ($images >= 5) {
            $score += 3;
        } elseif ($images >= 3) {
            $score += 1;
        }

        if (mb_strlen($property->description) >= 150) {
            $score += 2;
        }

        $age = $property->created_at?->diffInDays(now()) ?? PHP_INT_MAX;

        if ($age <= 30) {
            $score += 3;
        } elseif ($age <= 90) {
            $score += 1;
        }

        return $score + min((int) $property->recent_leads_count, 5);
    }
}
