<?php

/*
 * Autenticação por JWT (docs/PLANO-JWT.md, seção 7).
 */
return [
    // base64 de 32 bytes aleatórios (php artisan jwt:secret). Nunca reaproveitar o APP_KEY.
    'secret' => env('JWT_SECRET'),
    'key_id' => env('JWT_KEY_ID', 'k1'),

    // Chave anterior, aceita só para validar durante a troca de chave (seção 7.2)
    'previous_secret' => env('JWT_PREVIOUS_SECRET'),
    'previous_key_id' => env('JWT_PREVIOUS_KEY_ID'),

    'algorithm' => 'HS256',
    'issuer' => env('JWT_ISSUER', env('APP_URL', 'http://localhost')),
    'audience' => env('JWT_AUDIENCE', 'dommus-web'),

    // Validade do token de acesso, em minutos
    'access_ttl' => (int) env('JWT_ACCESS_TTL', 15),

    // Validade do refresh token desde o último uso, em dias
    'refresh_ttl_days' => (int) env('JWT_REFRESH_TTL_DAYS', 30),

    // Tolerância de relógio, em segundos
    'leeway' => (int) env('JWT_LEEWAY', 30),

    // Janela em que um refresh recém-trocado ainda devolve o mesmo par novo (abas simultâneas, seção 4.4)
    'refresh_grace_seconds' => 10,
];
