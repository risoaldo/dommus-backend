<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->phone)) {
            $this->merge(['phone' => preg_replace('/\D/', '', $this->phone)]);
        }

        if (is_string($this->name)) {
            $this->merge(['name' => trim($this->name)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isMcmv = $this->boolean('is_mcmv');
        $yesNo = Rule::in(['yes', 'no', 'unsure']);

        return [
            'consent' => ['accepted'],
            'consent_text' => ['required', 'string', 'max:5000'],
            'consent_version' => ['required', 'string', 'max:20'],
            'property_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', new BrazilianPhone],
            'is_mcmv' => ['nullable', 'boolean'],
            'monthly_income' => $isMcmv ? ['required', 'numeric', 'gt:0', 'max:9999999999'] : ['nullable'],
            'income_type' => $isMcmv ? ['nullable', Rule::in(['formal', 'informal', 'retired', 'mixed'])] : ['nullable'],
            'has_fgts' => $isMcmv ? ['nullable', $yesNo] : ['nullable'],
            'owns_property' => $isMcmv ? ['nullable', $yesNo] : ['nullable'],
            'down_payment' => $isMcmv ? ['nullable', 'numeric', 'min:0', 'max:9999999999'] : ['nullable'],
            'timeframe' => $isMcmv ? ['required', Rule::in(['now', '6_months', '1_year', 'researching'])] : ['nullable'],
            'message' => ['nullable', 'string', 'max:500'],
            'simulated_track' => $isMcmv ? ['nullable', Rule::in(['1', '2', '3', '4'])] : ['nullable'],
            'simulated_installment' => $isMcmv ? ['nullable', 'numeric', 'min:0', 'max:9999999999'] : ['nullable'],
        ];
    }

    /**
     * Sem os campos de perfil MCMV quando a pessoa não marcou o programa (seção 6.9).
     *
     * @return array<string, mixed>
     */
    public function leadData(): array
    {
        $data = $this->safe()->only([
            'name', 'phone', 'message', 'consent_text', 'consent_version', ...Lead::MCMV_FIELDS,
        ]);
        $data['is_mcmv'] = $this->boolean('is_mcmv');

        foreach (Lead::MCMV_FIELDS as $field) {
            $data[$field] = $data['is_mcmv'] ? ($data[$field] ?? null) : null;
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.*' => 'É preciso autorizar o envio dos dados.',
            'consent_text.*' => 'É preciso autorizar o envio dos dados.',
            'consent_version.*' => 'É preciso autorizar o envio dos dados.',
            'property_id.*' => 'Este anúncio não está mais disponível.',
            'name.*' => 'Informe seu nome.',
            'phone.required' => 'Informe o WhatsApp com DDD.',
            'phone.string' => 'Informe o WhatsApp com DDD.',
            'monthly_income.*' => 'Informe a renda familiar.',
            'timeframe.*' => 'Escolha quando pretende comprar.',
            'income_type.*' => 'Escolha o tipo de renda.',
            'has_fgts.*' => 'Responda sobre o FGTS.',
            'owns_property.*' => 'Responda se já tem imóvel.',
            'down_payment.*' => 'Informe um valor de entrada válido.',
            'message.*' => 'A mensagem pode ter no máximo 500 caracteres.',
            'simulated_track.*' => 'Faixa simulada inválida.',
            'simulated_installment.*' => 'Parcela simulada inválida.',
        ];
    }
}
