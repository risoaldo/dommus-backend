<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_filter(array_map('trim', explode(',', env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://localhost:4173')))),
    // Regex opcional (com delimitadores), para o desenvolvimento: o front aberto por 127.0.0.1,
    // pelo IP da rede (celular) ou em outra porta. Vazio em produção, onde só valem as origens acima.
    'allowed_origins_patterns' => array_filter([env('CORS_ALLOWED_ORIGIN_PATTERNS')]),
    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept'],
    'exposed_headers' => [],
    'max_age' => 3600,
    'supports_credentials' => false,
];
