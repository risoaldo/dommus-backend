<?php

namespace App\Services;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Visitas válidas a um imóvel (seção 10).
 */
class ViewCounter
{
    public function register(Property $property, ?User $viewer, string $visitorId, ?string $ip, ?string $userAgent): bool
    {
        if (! $property->isPublic()) {
            return false;
        }

        if ($viewer !== null && ($viewer->id === $property->user_id || $viewer->isStaff())) {
            return false;
        }

        if ($this->isBot($userAgent)) {
            return false;
        }

        // Sem IP puro no banco
        $hash = hash('sha256', $visitorId.'|'.$ip.'|'.config('app.key'));

        return DB::transaction(function () use ($property, $hash) {
            $last = DB::table('property_view_log')
                ->where('property_id', $property->id)
                ->where('visitor_hash', $hash)
                ->lockForUpdate()
                ->value('viewed_at');

            if ($last !== null && now()->subDay()->lt($last)) {
                return false;
            }

            DB::table('property_view_log')->upsert(
                [['property_id' => $property->id, 'visitor_hash' => $hash, 'viewed_at' => now()]],
                ['property_id', 'visitor_hash'],
                ['viewed_at'],
            );

            DB::table('property_views_daily')->upsert(
                [['property_id' => $property->id, 'date' => now(config('dommus.metrics_timezone'))->toDateString(), 'views' => 1]],
                ['property_id', 'date'],
                ['views' => DB::raw('property_views_daily.views + 1')],
            );

            // Sem tocar em updated_at nem nos eventos do model
            Property::whereKey($property->id)->toBase()->increment('views');

            return true;
        });
    }

    private function isBot(?string $userAgent): bool
    {
        if ($userAgent === null || $userAgent === '') {
            return false;
        }

        return Str::contains(mb_strtolower($userAgent), config('dommus.bot_user_agents'));
    }
}
