<?php

namespace App\Models;

use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

#[Fillable([
    'name', 'phone', 'is_mcmv', 'monthly_income', 'income_type', 'has_fgts', 'owns_property',
    'down_payment', 'timeframe', 'message', 'simulated_track', 'simulated_installment',
    'consent_text', 'consent_version', 'status', 'notes',
])]
#[Hidden(['ip', 'user_agent'])]
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    public const STATUSES = ['new', 'contacted', 'negotiating', 'closed', 'discarded'];

    /** Perfil MCMV, gravado só quando is_mcmv = true (seção 6.9). */
    public const MCMV_FIELDS = ['monthly_income', 'income_type', 'has_fgts', 'owns_property', 'down_payment', 'timeframe', 'simulated_track', 'simulated_installment'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'source' => 'property_page',
        'status' => 'new',
        'is_mcmv' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_mcmv' => 'boolean',
            'monthly_income' => 'float',
            'down_payment' => 'float',
            'simulated_installment' => 'float',
            'consented_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Leads dos últimos 7 dias entram na pontuação dos destaques (seção 11)
        static::created(fn () => Cache::forget(Property::FEATURED_CACHE_KEY));
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advertiser_id');
    }
}
