<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LogoutRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Opcional: permite sair mesmo com o JWT já expirado
            'refresh_token' => ['nullable', 'string', 'max:200'],
        ];
    }
}
