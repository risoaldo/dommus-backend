<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Telefone com DDD, só dígitos e sem o 55 (mesma regra do phoneError do front, docs/api-usuarios.md).
 * Celular: 11 dígitos com 9 depois do DDD. Fixo: 10 dígitos começando com 2 a 5 (WhatsApp Business).
 */
class BrazilianPhone implements ValidationRule
{
    /** DDDs em uso no Brasil (Anatel). */
    public const VALID_DDDS = [
        11, 12, 13, 14, 15, 16, 17, 18, 19,
        21, 22, 24, 27, 28,
        31, 32, 33, 34, 35, 37, 38,
        41, 42, 43, 44, 45, 46, 47, 48, 49,
        51, 53, 54, 55,
        61, 62, 63, 64, 65, 66, 67, 68, 69,
        71, 73, 74, 75, 77, 79,
        81, 82, 83, 84, 85, 86, 87, 88, 89,
        91, 92, 93, 94, 95, 96, 97, 98, 99,
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = is_string($value) || is_int($value) ? (string) $value : '';

        if (! preg_match('/^\d{10,11}$/', $digits)) {
            $fail('Número incompleto. Informe o DDD e o número, ex: (88) 99999-9999.');

            return;
        }

        if (! in_array((int) substr($digits, 0, 2), self::VALID_DDDS, true)) {
            $fail('DDD inválido.');

            return;
        }

        if (strlen($digits) === 11 && $digits[2] !== '9') {
            $fail('Celular precisa começar com 9 depois do DDD.');

            return;
        }

        if (strlen($digits) === 10 && ! in_array($digits[2], ['2', '3', '4', '5'], true)) {
            $fail('Número incompleto. Celular tem 9 dígitos depois do DDD.');
        }
    }
}
