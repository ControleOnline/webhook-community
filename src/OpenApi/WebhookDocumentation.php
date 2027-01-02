<?php

declare(strict_types=1);

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use App\Webhook\Routes;

/**
 * Adds the webhook routes to the standard API Platform documentation. Public text only: which address each
 * provider uses. Never how deliveries are stored, verified or limited (api-platform-integration#455, security).
 */
final class WebhookDocumentation implements OpenApiFactoryInterface
{
    private const PROVIDERS = [
        'ifood' => 'iFood', 'food99' => '99Food', 'mercadolivre' => 'Mercado Livre', 'mercadolivre_app' => 'Mercado Livre',
        'uber' => 'Uber', 'whatsapp' => 'WhatsApp', 'whatsapp_verify' => 'WhatsApp', 'whatsapp_cloud' => 'WhatsApp Cloud API',
        'whatsapp_cloud_verify' => 'WhatsApp Cloud API', 'github' => 'GitHub', 'asaas' => 'Asaas', 'clicksign' => 'Clicksign',
        'transcription' => 'Transcrição',
    ];

    public function __construct(private readonly OpenApiFactoryInterface $decorated)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $paths = $openApi->getPaths();

        foreach (Routes::ALL as $name => [$method, $path, $documented]) {
            if (!$documented) {
                continue;
            }
            $provider = self::PROVIDERS[$name];
            $parameters = [];
            if (str_contains($path, '{appDomain}')) {
                $parameters[] = new Parameter('appDomain', 'path', 'Domínio do aplicativo da loja.', true);
            }
            if (str_contains($path, '{id}')) {
                $parameters[] = new Parameter('id', 'path', 'Identificador informado no cadastro do webhook.', true);
            }
            $operation = $method === 'GET'
                ? new Operation(
                    operationId: 'webhook_' . $name,
                    tags: ['Webhooks'],
                    responses: ['200' => new Response('Verificação concluída.')],
                    summary: 'Verificação do endereço (' . $provider . ')',
                    description: 'Usado pelo ' . $provider . ' ao cadastrar o endereço de notificações.',
                    parameters: $parameters,
                )
                : new Operation(
                    operationId: 'webhook_' . $name,
                    tags: ['Webhooks'],
                    responses: ['200' => new Response('Recebido.'), '202' => new Response('Recebido.')],
                    summary: 'Notificações do ' . $provider,
                    description: 'Endereço para o ' . $provider . ' enviar notificações.',
                    parameters: $parameters,
                );

            $item = $paths->getPath($path) ?? new PathItem();
            $paths->addPath($path, $method === 'GET' ? $item->withGet($operation) : $item->withPost($operation));
        }

        return $openApi;
    }
}
