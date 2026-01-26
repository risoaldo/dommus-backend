<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyFinancing extends Model
{
    protected $table = 'property_financing';

    protected $fillable = [
        'property_id',
        'income_min',
        'income_max',
        'down_payment',
        'installment',
        'installments',
        'interest_rate',
        'is_mcmv',
    ];

    protected $casts = [
        'income_min' => 'decimal:2',
        'income_max' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'installment' => 'decimal:2',
        'interest_rate' => 'decimal:2',
        'is_mcmv' => 'boolean',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
