<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvatarRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * O front do upload só lê o "message" (seção 8.5).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.*' => 'A foto precisa ser uma imagem de até 2 MB.',
        ];
    }
}
