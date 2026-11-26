<?php

namespace App\Http\Requests;

use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePropertyRequest extends FormRequest
{
    /**
     * Permissão antes da validação: a equipe recebe 403, não erros de campo.
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', Property::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isMcmvSale = $this->boolean('accepts_financing') && $this->input('transaction_type') !== 'rent';

        return [
            'title' => ['required', 'string', 'min:10', 'max:150'],
            'description' => ['required', 'string', 'min:30', 'max:5000'],
            'type' => ['required', Rule::in(Property::TYPES)],
            'transaction_type' => ['required', Rule::in(Property::TRANSACTION_TYPES)],
            'price' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'rent_price' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'area' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:999'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:999'],
            'parking_spaces' => ['nullable', 'integer', 'min:0', 'max:999'],
            'street' => ['required', 'string', 'max:150'],
            'number' => ['nullable', 'string', 'max:20'],
            'neighborhood' => ['required', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'size:2', 'alpha'],
            'zip_code' => ['required', 'string', 'max:9'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'show_exact_location' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array', 'max:30'],
            'features.*' => ['string', 'max:50'],
            'accepts_financing' => ['nullable', 'boolean'],
            'mcmv_track' => $isMcmvSale ? ['required', Rule::in(['1', '2', '3'])] : ['nullable'],
            'mcmv_down_payment' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    /**
     * Campos aceitos, sem os protegidos (seção 12) e com os padrões do cadastro.
     *
     * @return array<string, mixed>
     */
    public function propertyData(): array
    {
        $data = $this->safe()->except(['features']);

        if ($this->has('features')) {
            $data['features'] = array_values($this->input('features') ?? []);
        }

        foreach (['bedrooms', 'bathrooms', 'parking_spaces'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = 0;
            }
        }

        foreach (['city' => 'Icó', 'state' => 'CE'] as $field => $default) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = $default;
            }
        }

        if (array_key_exists('accepts_financing', $data)) {
            $data['accepts_financing'] = (bool) $data['accepts_financing'];
        }

        if (array_key_exists('show_exact_location', $data)) {
            $data['show_exact_location'] = $data['show_exact_location'] === null
                ? true
                : (bool) $data['show_exact_location'];
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Informe o título do anúncio.',
            'title.min' => 'O título precisa ter pelo menos 10 caracteres.',
            'title.max' => 'O título pode ter no máximo 150 caracteres.',
            'description.required' => 'Escreva a descrição do imóvel.',
            'description.min' => 'A descrição precisa ter pelo menos 30 caracteres.',
            'description.max' => 'A descrição pode ter no máximo 5000 caracteres.',
            'type.*' => 'Escolha o tipo do imóvel.',
            'transaction_type.*' => 'Escolha se é venda ou aluguel.',
            'price.*' => 'Informe um preço válido.',
            'rent_price.*' => 'Informe um valor de aluguel válido.',
            'area.*' => 'Informe a área do imóvel.',
            'bedrooms.*' => 'Informe um número de quartos válido.',
            'bathrooms.*' => 'Informe um número de banheiros válido.',
            'parking_spaces.*' => 'Informe um número de vagas válido.',
            'street.*' => 'Informe a rua.',
            'number.*' => 'O número pode ter no máximo 20 caracteres.',
            'neighborhood.*' => 'Informe o bairro.',
            'city.*' => 'Informe a cidade.',
            'state.*' => 'Informe a sigla do estado (ex: CE).',
            'zip_code.*' => 'Informe o CEP.',
            'latitude.required_with' => 'Informe a latitude e a longitude juntas.',
            'longitude.required_with' => 'Informe a latitude e a longitude juntas.',
            'latitude.*' => 'A localização no mapa é inválida.',
            'longitude.*' => 'A localização no mapa é inválida.',
            'show_exact_location.*' => 'Informe se a localização no mapa é exata ou aproximada.',
            'features.array' => 'Lista de características inválida.',
            'features.max' => 'Escolha no máximo 30 características.',
            'features.*.*' => 'Cada característica pode ter no máximo 50 caracteres.',
            'accepts_financing.*' => 'Informe se aceita Minha Casa Minha Vida.',
            'mcmv_track.*' => 'Escolha a faixa do programa.',
            'mcmv_down_payment.*' => 'Informe um valor de entrada válido.',
        ];
    }
}
