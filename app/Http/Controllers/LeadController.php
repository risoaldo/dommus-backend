<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Http\Requests\UpdateLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Models\Property;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Tenho interesse" (seção 8.7).
 */
#[Group('Leads', '"Tenho interesse": contatos recebidos pelos anunciantes.', weight: 7)]
class LeadController extends Controller
{
    /**
     * Enviar "Tenho interesse"
     *
     * Público. Exige `consent: true` com o texto e a versão aceitos. O lead vai para o dono do imóvel.
     * Reservado aceita; vendido ou alugado devolve `422`. Mesmo telefone no mesmo imóvel em 24 horas devolve o lead existente com `200`.
     * Sem `is_mcmv`, os campos de perfil MCMV são descartados. Limite: 5 por minuto por IP.
     *
     * @unauthenticated
     */
    public function store(StoreLeadRequest $request): JsonResponse
    {
        $property = Property::find($request->integer('property_id'));

        if ($property === null || ! $property->isApprovedAndVisible()) {
            throw ValidationException::withMessages(['property_id' => ['Este anúncio não está mais disponível.']]);
        }

        if ($property->status === 'sold') {
            throw ValidationException::withMessages(['property_id' => ['Este imóvel já foi vendido.']]);
        }

        if ($property->status === 'rented') {
            throw ValidationException::withMessages(['property_id' => ['Este imóvel já foi alugado.']]);
        }

        $data = $request->leadData();

        // Mesmo telefone no mesmo imóvel em menos de 24h: devolve o existente (6.9)
        $existing = Lead::where('property_id', $property->id)
            ->where('phone', $data['phone'])
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return response()->json(new LeadResource($existing->load('property')));
        }

        $lead = new Lead($data);
        $lead->property_id = $property->id;
        $lead->advertiser_id = $property->user_id;
        $lead->source = 'property_page';
        $lead->status = 'new';
        $lead->consented_at = now();
        $lead->ip = $request->ip();
        $lead->user_agent = Str::limit((string) $request->userAgent(), 250, '');
        $lead->save();

        return response()->json(new LeadResource($lead->load('property')), 201);
    }

    /**
     * Meus leads
     *
     * Leads recebidos pelo usuário logado, mais novos primeiro. `property` vem `null` se o imóvel foi excluído.
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $leads = $request->user()->receivedLeads()
            ->with('property:id,title,price,neighborhood')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return LeadResource::collection($leads);
    }

    /**
     * Atualizar lead
     *
     * Só o anunciante que recebeu. Aceita só `status` e `notes`.
     */
    public function update(UpdateLeadRequest $request, Lead $lead): LeadResource
    {
        $lead->update($request->safe()->only(['status', 'notes']));

        return new LeadResource($lead->load('property:id,title,price,neighborhood'));
    }
}
