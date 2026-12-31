<?php

declare(strict_types=1);

// Lista fechada do que o host expõe. Tudo fora daqui responde 404 no front controller.
// Rota nova entra aqui, em scripts/openapi.py e em tests/routes_test.php.
return [
    'GET /',
    'GET /docs',
    'GET /openapi.json',
    'POST /webhook/ifood',
    'POST /webhook/99food',
    'POST /oauth/mercadolivre/notifications',
    'POST /{appDomain}/oauth/mercadolivre/notifications',
    'POST /webhook/uber',
    'GET /webhook/whatsapp',
    'POST /webhook/whatsapp',
    'GET /webhook/whatsapp-cloud',
    'POST /webhook/whatsapp-cloud',
    'POST /webhook/github',
    'POST /github/webhook',
    'POST /oauth/github/notifications',
    'POST /webhook/asaas/return/{id}',
    'POST /webhook/clicksign',
    'POST /webhook/transcription',
];
