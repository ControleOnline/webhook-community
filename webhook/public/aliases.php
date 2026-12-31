<?php

declare(strict_types=1);

// URLs curtas (o padrão deste host: webhook.controleonline.com/{provedor}) viram o caminho que o receptor grava
// e que o worker repete na API. Os caminhos /webhook/* e /oauth/* continuam atendidos para quem ainda os usa.
return static fn (string $path): string => (string) preg_replace(
    [
        '#^/(ifood|99food|uber|whatsapp|whatsapp-cloud|github|clicksign|transcription|asaas/return/[^/]+)$#D',
        '#^/mercadolivre$#D',
        // O domínio do app tem ponto: /webhook/mercadolivre e /oauth/mercadolivre não são tenants.
        '#^/([^/]+\.[^/]+)/mercadolivre$#D',
    ],
    ['/webhook/$1', '/oauth/mercadolivre/notifications', '/$1/oauth/mercadolivre/notifications'],
    $path,
);
