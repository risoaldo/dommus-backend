<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PropertyImagesRequest extends FormRequest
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
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.config('dommus.max_images_per_property')],
            'images.*' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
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
            'images.required' => 'Envie pelo menos uma foto.',
            'images.array' => 'Envie pelo menos uma foto.',
            'images.min' => 'Envie pelo menos uma foto.',
            'images.max' => 'O anúncio pode ter no máximo :max fotos.',
            'images.*.max' => 'Cada foto pode ter no máximo 2 MB.',
            'images.*.uploaded' => 'Cada foto pode ter no máximo 2 MB.',
            'images.*.*' => 'As fotos precisam ser imagens JPG, PNG ou WebP.',
        ];
    }
}
