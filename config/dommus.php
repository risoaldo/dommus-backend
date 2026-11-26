<?php

return [
    // Seção 6.5: precisa bater com PARTICULAR_MAX_OPEN_LISTINGS do front
    'particular_max_open_listings' => (int) env('PARTICULAR_MAX_OPEN_LISTINGS', 2),

    // Seção 10: dia das visitas
    'metrics_timezone' => env('METRICS_TIMEZONE', 'America/Fortaleza'),

    'max_images_per_property' => 10,

    // Precisa bater com o MIN_PHOTOS do front (src/lib/propertyOptions.ts)
    'min_images_per_property' => 3,

    // Documentação em /docs/api: sempre liberada em APP_ENV=local; nos outros ambientes só com esta flag
    'api_docs_enabled' => (bool) env('API_DOCS_ENABLED', false),

    // Seção 6.7: nomes que não podem virar username
    'reserved_usernames' => ['admin', 'dashboard', 'api', 'login', 'cadastro', 'imoveis', 'imovel', 'corretor', 'sobre', 'contato', 'storage'],

    // Seção 10, "Pessoas no site agora": quem mandou sinal nesta janela conta como online
    'presence_window_seconds' => 90,

    // Seção 10: User-Agent de robô
    'bot_user_agents' => ['bot', 'crawler', 'spider', 'facebookexternalhit', 'whatsapp', 'telegrambot', 'slackbot', 'preview'],
];
