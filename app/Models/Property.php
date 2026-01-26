<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'type',
        'transaction_type',
        'price',
        'rent_price',
        'area',
        'bedrooms',
        'bathrooms',
        'parking_spaces',
        'street',
        'number',
        'neighborhood',
        'city',
        'state',
        'zip_code',
        'latitude',
        'longitude',
        'features',
        'status',
        'is_featured',
        'accepts_financing',
        'views',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'rent_price' => 'decimal:2',
        'area' => 'decimal:2',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'features' => 'array',
        'is_featured' => 'boolean',
        'accepts_financing' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function images()
    {
        return $this->hasMany(PropertyImage::class);
    }

    public function financing()
    {
        return $this->hasOne(PropertyFinancing::class);
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }
}
