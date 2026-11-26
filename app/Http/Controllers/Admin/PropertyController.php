<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FeaturePropertyRequest;
use App\Http\Requests\RejectPropertyRequest;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Moderação e destaques (seções 6.3, 8.8 e 11).
 */
#[Group('Admin', 'Somente equipe Dommus com papel admin: `401` sem token, `403` para os demais.', weight: 8)]
class PropertyController extends Controller
{
    /**
     * Anúncios para moderação
     *
     * Anúncios de todos os anunciantes, com o `user` completo (com e-mail). Com `moderation_status=pending`, o mais antigo vem primeiro (fila).
     *
     * @response array<int, PropertyResource>
     */
    #[QueryParameter('moderation_status', 'Filtro: `pending`, `approved` ou `rejected`.', type: 'string', example: 'pending')]
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('moderation_status');
        $query = Property::with(['images', 'user.staffMember']);

        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('moderation_status', $status);
        }

        // Fila: mais antigo primeiro; o resto, mais novo primeiro
        $status === 'pending'
            ? $query->orderBy('updated_at')->orderBy('id')
            : $query->orderByDesc('created_at')->orderByDesc('id');

        return response()->json($query->get()->map(fn (Property $property) => $this->resource($property)));
    }

    /**
     * Ver anúncio para análise
     *
     * Em qualquer situação, com o `user` completo.
     */
    public function show(Property $property): PropertyResource
    {
        return $this->resource($property->load(['images', 'user.staffMember']));
    }

    /**
     * Aprovar anúncio
     *
     * Coloca no ar e limpa o motivo de reprovação. Recusa (`422`) anúncio com menos fotos que o mínimo (3).
     */
    public function approve(Request $request, Property $property): PropertyResource
    {
        $min = config('dommus.min_images_per_property');

        if ($property->images()->count() < $min) {
            throw ValidationException::withMessages(['images' => ["O anúncio precisa de pelo menos {$min} fotos para ser aprovado. Reprove pedindo mais fotos."]]);
        }

        $property->moderation_status = 'approved';
        $property->moderation_reason = null;
        $property->moderated_at = now();
        $property->moderated_by = $request->user()->id;
        $property->save();

        return $this->resource($property->load(['images', 'user.staffMember']));
    }

    /**
     * Reprovar anúncio
     *
     * Exige `reason` com 10 a 1000 caracteres. Vale também para anúncio já aprovado (tira do ar) e remove o destaque.
     */
    public function reject(RejectPropertyRequest $request, Property $property): PropertyResource
    {
        $property->moderation_status = 'rejected';
        $property->moderation_reason = $request->validated('reason');
        $property->moderated_at = now();
        $property->moderated_by = $request->user()->id;
        $property->is_featured = false;
        $property->featured_at = null;
        $property->save();

        return $this->resource($property->load(['images', 'user.staffMember']));
    }

    /**
     * Destacar ou tirar destaque
     *
     * Destacar exige anúncio aprovado, visível e disponível (senão `422`).
     */
    public function featured(FeaturePropertyRequest $request, Property $property): PropertyResource
    {
        if ($request->boolean('is_featured')) {
            if (! $property->isApprovedAndVisible() || $property->status !== 'available') {
                throw ValidationException::withMessages([
                    'is_featured' => ['Só dá para destacar anúncio aprovado, visível e disponível.'],
                ]);
            }

            $property->is_featured = true;
            $property->featured_at = now();
        } else {
            $property->is_featured = false;
            $property->featured_at = null;
        }

        $property->save();

        return $this->resource($property->load(['images', 'user.staffMember']));
    }

    private function resource(Property $property): PropertyResource
    {
        return (new PropertyResource($property))->withFullUser()->withExactLocation();
    }
}
