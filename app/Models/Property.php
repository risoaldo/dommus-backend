<?php

namespace App\Models;

use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

#[Fillable([
    'title', 'description', 'type', 'transaction_type', 'price', 'rent_price', 'area',
    'bedrooms', 'bathrooms', 'parking_spaces', 'street', 'number', 'neighborhood', 'city', 'state',
    'zip_code', 'latitude', 'longitude', 'show_exact_location', 'features', 'status', 'is_active',
    'accepts_financing', 'mcmv_track', 'mcmv_down_payment',
])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    public const TYPES = ['house', 'apartment', 'land', 'commercial', 'farm', 'inn', 'hotel'];

    public const TRANSACTION_TYPES = ['sale', 'rent', 'both'];

    public const STATUSES = ['available', 'reserved', 'sold', 'rented'];

    /** Situações que aparecem no site (seção 6.1). */
    public const LISTED_STATUSES = ['available', 'reserved'];

    /** Situações que encerram o anúncio e liberam vaga do particular (seção 6.5). */
    public const CLOSED_STATUSES = ['sold', 'rented'];

    /**
     * Campos cuja mudança reenvia um anúncio reprovado para análise (seção 6.3).
     * Tudo menos is_active e status.
     */
    public const CONTENT_FIELDS = [
        'title', 'description', 'type', 'transaction_type', 'price', 'rent_price', 'area',
        'bedrooms', 'bathrooms', 'parking_spaces', 'street', 'number', 'neighborhood', 'city', 'state',
        'zip_code', 'latitude', 'longitude', 'show_exact_location', 'features', 'accepts_financing',
        'mcmv_track', 'mcmv_down_payment',
    ];

    /** Raio do círculo que o público vê na localização aproximada, em metros (seção 6.11). */
    public const APPROXIMATE_RADIUS_METERS = 300;

    private const METERS_PER_DEGREE = 111320;

    public const FEATURED_CACHE_KEY = 'properties.featured';

    /** @var array<string, mixed> */
    protected $attributes = [
        'features' => '[]',
        'status' => 'available',
        'is_active' => true,
        'moderation_status' => 'pending',
        'is_featured' => false,
        'show_exact_location' => true,
        'accepts_financing' => false,
        'views' => 0,
        'city' => 'Icó',
        'state' => 'CE',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'float',
            'rent_price' => 'float',
            'area' => 'float',
            'mcmv_down_payment' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
            'show_exact_location' => 'boolean',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'parking_spaces' => 'integer',
            'views' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'accepts_financing' => 'boolean',
            'features' => 'array',
            'moderated_at' => 'datetime',
            'featured_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::FEATURED_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::FEATURED_CACHE_KEY));

        // Apaga os arquivos das fotos junto com o imóvel (seção 6.10)
        static::deleting(function (Property $property) {
            $property->images()->get()->each->delete();
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Capa primeiro, depois pela ordem (seção 7.2).
     *
     * @return HasMany<PropertyImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('order')
            ->orderBy('id');
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * Público = aprovado, visível e disponível ou reservado, de conta não suspensa (seções 6.1 e 6.13).
     */
    #[Scope]
    protected function public(Builder $query): void
    {
        $query->where('moderation_status', 'approved')
            ->where('is_active', true)
            ->whereIn('status', self::LISTED_STATUSES)
            ->whereHas('user', fn (Builder $user) => $user->whereNull('suspended_at'));
    }

    /**
     * Em aberto = não vendido nem alugado (seção 6.5).
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNotIn('status', self::CLOSED_STATUSES);
    }

    public function isPublic(): bool
    {
        return $this->isApprovedAndVisible()
            && in_array($this->status, self::LISTED_STATUSES, true);
    }

    /**
     * Aprovado, visível e de conta não suspensa: abre pelo link para todos (seções 6.4 e 6.13).
     */
    public function isApprovedAndVisible(): bool
    {
        return $this->moderation_status === 'approved'
            && $this->is_active
            && ! $this->user?->isSuspended();
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * Centro do círculo da localização aproximada: 60 a 149 m do ponto real, fixo por imóvel (derivado do id),
     * para não dar para achar o ponto cruzando visitas. Mesma conta do `approximateLocation` do front (6.11).
     *
     * @return array{0: float, 1: float}|null [latitude, longitude]
     */
    public function approximateLocation(): ?array
    {
        if (! $this->hasLocation()) {
            return null;
        }

        $angle = deg2rad(fmod($this->id * 137.508, 360));
        $distance = 60 + (abs($this->id * 37) % 90);
        $deltaLatitude = $distance * cos($angle) / self::METERS_PER_DEGREE;
        $deltaLongitude = $distance * sin($angle) / (self::METERS_PER_DEGREE * cos(deg2rad($this->latitude)));

        return [round($this->latitude + $deltaLatitude, 4), round($this->longitude + $deltaLongitude, 4)];
    }

    /**
     * "centro" → "Centro", "  sao   jose " → "Sao Jose" (seção 6.8).
     */
    public static function normalizeNeighborhood(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value));
        $words = explode(' ', mb_strtolower($value));
        $lowercase = ['de', 'da', 'do', 'das', 'dos', 'e'];

        foreach ($words as $index => $word) {
            if ($index === 0 || ! in_array($word, $lowercase, true)) {
                $words[$index] = mb_convert_case($word, MB_CASE_TITLE);
            }
        }

        return implode(' ', $words);
    }
}
