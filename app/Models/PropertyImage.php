<?php

namespace App\Models;

use Database\Factories\PropertyImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['property_id', 'path', 'thumbnail_path', 'is_primary', 'order'])]
class PropertyImage extends Model
{
    /** @use HasFactory<PropertyImageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(Property::FEATURED_CACHE_KEY));

        static::deleted(function (PropertyImage $image) {
            Cache::forget(Property::FEATURED_CACHE_KEY);
            Storage::disk('public')->delete(array_filter([$image->path, $image->thumbnail_path], fn (?string $path) => $path !== null && ! self::isAbsoluteUrl($path)));
        });
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Caminho relativo servido pela API (/storage/...) ou URL absoluta (seção 9).
     */
    public static function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return self::isAbsoluteUrl($path) ? $path : '/storage/'.ltrim($path, '/');
    }

    public static function isAbsoluteUrl(string $path): bool
    {
        return Str::startsWith($path, ['http://', 'https://']);
    }
}
