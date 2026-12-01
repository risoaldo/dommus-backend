<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && is_string($this->phone)) {
            $this->merge(['phone' => preg_replace('/\D/', '', $this->phone)]);
        }

        if ($this->has('creci') && is_string($this->creci)) {
            $this->merge(['creci' => mb_strtoupper(trim($this->creci))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $needsCreci = in_array($this->user()?->account_type, User::CRECI_ACCOUNT_TYPES, true);

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', new BrazilianPhone],
            'bio' => ['sometimes', 'nullable', 'string', 'max:300'],
            'creci' => $needsCreci
                ? ['sometimes', 'required', 'string', 'regex:'.User::CRECI_REGEX]
                : ['sometimes', 'nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'name.min' => 'Informe o nome.',
            'phone.required' => 'Informe o WhatsApp com DDD.',
            'bio.max' => 'A apresentação pode ter no máximo 300 caracteres.',
            'creci.required' => 'Informe o CRECI.',
            'creci.regex' => 'Informe um CRECI válido (ex: CE 12345-F).',
        ];
    }
}
