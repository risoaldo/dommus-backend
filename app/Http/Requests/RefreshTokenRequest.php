<?php

namespace App\Http\Requests;

use App\Services\Jwt\AuthSessionService;
use Illuminate\Foundation\Http\FormRequest;

class RefreshTokenRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'refresh_token' => ['required', 'string', 'starts_with:'.AuthSessionService::REFRESH_PREFIX, 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'refresh_token.*' => 'Sessão inválida. Entre de novo.',
        ];
    }
}
