<?php

namespace App\Services;

use App\Models\Property;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Regras que valem igual no POST, no PUT e no upload de fotos (seções 6.3 e 6.5).
 */
class PropertyService
{
    public const PARTICULAR_LIMIT_MESSAGE = 'Contas de particular podem ter até :max anúncios em aberto. Marque um como vendido ou alugado, ou exclua um anúncio.';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $owner, array $data): Property
    {
        $this->ensureParticularHasRoom($owner);

        $property = new Property;
        $property->fill($data);
        $property->user_id = $owner->id;
        $property->status = 'available';
        $property->is_active = true;
        $property->moderation_status = 'pending';
        $this->normalize($property);
        $property->save();

        return $property;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Property $property, array $data): Property
    {
        $wasClosed = in_array($property->status, Property::CLOSED_STATUSES, true);

        $property->fill($data);
        $this->normalize($property);

        if ($wasClosed && ! in_array($property->status, Property::CLOSED_STATUSES, true)) {
            $this->ensureParticularHasRoom($property->user, $property);
        }

        // Compara valores, não a presença das chaves: o formulário manda tudo a cada salvar (6.3)
        if ($property->moderation_status === 'rejected' && $property->isDirty(Property::CONTENT_FIELDS)) {
            $this->sendBackToReview($property);
        }

        $property->save();

        return $property;
    }

    /**
     * Anúncio reprovado corrigido volta para a fila (6.3).
     */
    public function sendBackToReview(Property $property): void
    {
        $property->moderation_status = 'pending';
        $property->moderation_reason = null;
    }

    /**
     * @throws ValidationException
     */
    public function ensureParticularHasRoom(User $owner, ?Property $except = null): void
    {
        if (! $owner->isParticular()) {
            return;
        }

        $max = config('dommus.particular_max_open_listings');
        $open = $owner->properties()
            ->open()
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->count();

        if ($open >= $max) {
            throw ValidationException::withMessages([
                'status' => [str_replace(':max', (string) $max, self::PARTICULAR_LIMIT_MESSAGE)],
            ]);
        }
    }

    /**
     * Bairro padronizado e MCMV só em venda com financiamento (6.8, 8.4).
     */
    private function normalize(Property $property): void
    {
        if ($property->neighborhood !== null) {
            $property->neighborhood = Property::normalizeNeighborhood($property->neighborhood);
        }

        if ($property->state !== null) {
            $property->state = mb_strtoupper($property->state);
        }

        if ($property->transaction_type === 'rent') {
            $property->accepts_financing = false;
        }

        if (! $property->accepts_financing) {
            $property->mcmv_track = null;
            $property->mcmv_down_payment = null;
        }
    }
}
