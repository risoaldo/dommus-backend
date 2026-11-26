<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'phone', 'username', 'account_type', 'creci', 'bio', 'avatar'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ACCOUNT_TYPES = ['corretor', 'imobiliaria', 'construtora', 'particular'];

    /** Tipos que exigem CRECI (seção 4.1). */
    public const CRECI_ACCOUNT_TYPES = ['corretor', 'imobiliaria'];

    public const CRECI_REGEX = '/^\d{3,6}(-[FJ])?$/';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasOne<StaffMember, $this>
     */
    public function staffMember(): HasOne
    {
        return $this->hasOne(StaffMember::class);
    }

    /**
     * Sessões de login (refresh tokens).
     *
     * @return HasMany<AuthSession, $this>
     */
    public function authSessions(): HasMany
    {
        return $this->hasMany(AuthSession::class);
    }

    /**
     * @return HasMany<Property, $this>
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function receivedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'advertiser_id');
    }

    /**
     * Membro ativo da equipe Dommus, com qualquer papel (seção 4.2).
     */
    public function isStaff(): bool
    {
        return $this->staffMember !== null && $this->staffMember->is_active;
    }

    /**
     * Calculado a partir de staff_members, nunca uma coluna (seção 4.2).
     */
    public function isAdmin(): bool
    {
        return $this->isStaff() && $this->staffMember->role === 'admin';
    }

    public function isParticular(): bool
    {
        return $this->account_type === 'particular';
    }

    /**
     * Anunciantes: todos menos a equipe ativa sem anúncios (seção 6.6).
     */
    #[Scope]
    protected function advertisers(Builder $query): void
    {
        $query->where(function (Builder $query) {
            $query->whereDoesntHave('staffMember', fn (Builder $staff) => $staff->where('is_active', true))
                ->orWhereHas('properties');
        });
    }
}
