<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sessão de login: guarda o hash do refresh token; o JWT carrega o id dela em "sid" (PLANO-JWT, seção 4).
 */
#[Fillable(['user_id', 'refresh_token_hash', 'previous_refresh_token_hash', 'name', 'user_agent', 'ip_hash', 'last_used_at', 'expires_at'])]
#[Hidden(['refresh_token_hash', 'previous_refresh_token_hash', 'ip_hash'])]
class AuthSession extends Model
{
    use HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Não revogada e dentro da validade.
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function revoke(string $reason): void
    {
        if ($this->revoked_at !== null) {
            return;
        }

        $this->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason])->save();
    }
}
