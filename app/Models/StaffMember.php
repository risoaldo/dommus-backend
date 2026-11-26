<?php

namespace App\Models;

use App\Services\Jwt\AuthSessionService;
use Database\Factories\StaffMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'full_name', 'cpf', 'phone', 'job_title', 'role', 'is_active', 'started_at', 'ended_at', 'notes', 'created_by'])]
#[Hidden(['cpf'])]
class StaffMember extends Model
{
    /** @use HasFactory<StaffMemberFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'started_at' => 'date',
            'ended_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Membro desligado sai de todas as sessões (docs/PLANO-JWT.md, seção 8.2)
        static::updated(function (StaffMember $staff) {
            if ($staff->wasChanged('is_active') && ! $staff->is_active) {
                app(AuthSessionService::class)->revokeAll($staff->user, 'admin');
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
