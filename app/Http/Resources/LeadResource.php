<?php

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sem ip e user_agent (seção 7.5).
 *
 * @mixin Lead
 */
class LeadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'property_id' => $this->property_id,
            'advertiser_id' => $this->advertiser_id,
            'source' => $this->source,
            'name' => $this->name,
            'phone' => $this->phone,
            'is_mcmv' => $this->is_mcmv,
            'monthly_income' => $this->monthly_income,
            'income_type' => $this->income_type,
            'has_fgts' => $this->has_fgts,
            'owns_property' => $this->owns_property,
            'down_payment' => $this->down_payment,
            'timeframe' => $this->timeframe,
            'message' => $this->message,
            'simulated_track' => $this->simulated_track,
            'simulated_installment' => $this->simulated_installment,
            'consent_text' => $this->consent_text,
            'consent_version' => $this->consent_version,
            'consented_at' => $this->consented_at,
            'status' => $this->status,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'property' => $this->whenLoaded('property', fn () => $this->property === null ? null : [
                'id' => $this->property->id,
                'title' => $this->property->title,
                'price' => $this->property->price,
                'neighborhood' => $this->property->neighborhood,
            ]),
        ];
    }
}
