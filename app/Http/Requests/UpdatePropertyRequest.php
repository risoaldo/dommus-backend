<?php

namespace App\Http\Requests;

use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Corpo parcial: qualquer campo do cadastro mais status e is_active (seção 8.4).
 */
class UpdatePropertyRequest extends StorePropertyRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('property'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = collect(parent::rules())
            ->map(fn (array $fieldRules) => ['sometimes', ...$fieldRules])
            ->all();

        // Sem `sometimes`: mandar só a latitude (ou só a longitude) também é recusado (6.11)
        $rules['latitude'] = parent::rules()['latitude'];
        $rules['longitude'] = parent::rules()['longitude'];

        // O formulário de edição não manda a faixa (pendência 17.1): sem exigir aqui
        $rules['mcmv_track'] = ['sometimes', 'nullable', Rule::in(['1', '2', '3'])];
        $rules['status'] = ['sometimes', 'required', Rule::in(Property::STATUSES)];
        $rules['is_active'] = ['sometimes', 'required', 'boolean'];

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    public function propertyData(): array
    {
        $data = parent::propertyData();

        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.*' => 'Situação do imóvel inválida.',
            'is_active.*' => 'Informe se o anúncio fica visível.',
        ];
    }
}
