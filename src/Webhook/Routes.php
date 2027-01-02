<?php

declare(strict_types=1);

namespace App\Webhook;

/**
 * Webhook routes of webhook.controleonline.com. The short form (/{provider}) is the standard and the only one in
 * the public docs; the /webhook/* and /oauth/* paths stay answered because some provider consoles still use them.
 * The receiver (controleonline/integration, webhook-receiver/) only knows the long paths: canonical() maps the
 * short URL to the path it stores and the worker replays on the API.
 */
final class Routes
{
    /** name => [method, path, documented] */
    public const ALL = [
        'ifood' => ['POST', '/ifood', true],
        'food99' => ['POST', '/99food', true],
        'mercadolivre' => ['POST', '/mercadolivre', true],
        'mercadolivre_app' => ['POST', '/{appDomain}/mercadolivre', true],
        'uber' => ['POST', '/uber', true],
        'whatsapp_verify' => ['GET', '/whatsapp', true],
        'whatsapp' => ['POST', '/whatsapp', true],
        'whatsapp_cloud_verify' => ['GET', '/whatsapp-cloud', true],
        'whatsapp_cloud' => ['POST', '/whatsapp-cloud', true],
        'github' => ['POST', '/github', true],
        'asaas' => ['POST', '/asaas/return/{id}', true],
        'clicksign' => ['POST', '/clicksign', true],
        'transcription' => ['POST', '/transcription', true],
        // Previous paths, still configured in some provider consoles.
        'legacy_ifood' => ['POST', '/webhook/ifood', false],
        'legacy_food99' => ['POST', '/webhook/99food', false],
        'legacy_mercadolivre' => ['POST', '/oauth/mercadolivre/notifications', false],
        'legacy_mercadolivre_app' => ['POST', '/{appDomain}/oauth/mercadolivre/notifications', false],
        'legacy_uber' => ['POST', '/webhook/uber', false],
        'legacy_whatsapp_verify' => ['GET', '/webhook/whatsapp', false],
        'legacy_whatsapp' => ['POST', '/webhook/whatsapp', false],
        'legacy_whatsapp_cloud_verify' => ['GET', '/webhook/whatsapp-cloud', false],
        'legacy_whatsapp_cloud' => ['POST', '/webhook/whatsapp-cloud', false],
        'legacy_github' => ['POST', '/webhook/github', false],
        'legacy_github_alt' => ['POST', '/github/webhook', false],
        'legacy_github_oauth' => ['POST', '/oauth/github/notifications', false],
        'legacy_asaas' => ['POST', '/webhook/asaas/return/{id}', false],
        'legacy_clicksign' => ['POST', '/webhook/clicksign', false],
        'legacy_transcription' => ['POST', '/webhook/transcription', false],
    ];

    /** The app domain has a dot, so /webhook/mercadolivre and /oauth/mercadolivre are never tenants. */
    public const REQUIREMENTS = ['appDomain' => '[^/]+\.[^/]+', 'id' => '[^/]+'];

    public static function canonical(string $path): string
    {
        return (string) preg_replace(
            [
                '#^/(ifood|99food|uber|whatsapp|whatsapp-cloud|github|clicksign|transcription|asaas/return/[^/]+)$#D',
                '#^/mercadolivre$#D',
                '#^/([^/]+\.[^/]+)/mercadolivre$#D',
            ],
            ['/webhook/$1', '/oauth/mercadolivre/notifications', '/$1/oauth/mercadolivre/notifications'],
            $path,
        );
    }
}
