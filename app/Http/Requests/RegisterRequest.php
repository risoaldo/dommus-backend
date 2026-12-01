<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
            'phone' => is_string($this->phone) ? preg_replace('/\D/', '', $this->phone) : $this->phone,
            'creci' => is_string($this->creci) ? mb_strtoupper(trim($this->creci)) : $this->creci,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $needsCreci = in_array($this->input('account_type'), User::CRECI_ACCOUNT_TYPES, true);

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'phone' => ['required', 'string', new BrazilianPhone],
            'account_type' => ['required', Rule::in(User::ACCOUNT_TYPES)],
            'creci' => $needsCreci
                ? ['required', 'string', 'regex:'.User::CRECI_REGEX]
                : ['nullable'],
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
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso.',
            'password.required' => 'Informe a senha.',
            'password.min' => 'A senha deve ter pelo menos 6 caracteres.',
            'password.confirmed' => 'As senhas não conferem.',
            'phone.required' => 'Informe o WhatsApp com DDD.',
            'account_type.required' => 'Escolha o tipo de conta.',
            'account_type.in' => 'Escolha o tipo de conta.',
            'creci.required' => 'Informe o CRECI.',
            'creci.regex' => 'Informe um CRECI válido (ex: CE 12345-F).',
        ];
    }
}
