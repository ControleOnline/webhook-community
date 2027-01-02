<?php

declare(strict_types=1);

namespace App\Controller;

use App\Webhook\Routes;
use App\Webhook\Settings;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands the delivery to the receiver module (controleonline/integration, webhook-receiver/) exactly as its own
 * front controller did: raw path/query/body and the HTTP_* headers, so the stored document and its id are the same.
 */
final class WebhookController
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->settings->enabled()) {
            return self::json(503, '{"accepted":false,"error":"receiver disabled"}', ['Retry-After' => '60']);
        }

        $server = $request->server;
        $headers = [];
        foreach ($server->all() as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_') && is_scalar($value)) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        // Apache with PHP as CGI/FPM drops Authorization; .htaccess hands it over under these names.
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if ((string) $server->get($key, '') !== '') {
                $headers['authorization'] = (string) $server->get($key);
                break;
            }
        }
        if ($server->has('CONTENT_TYPE')) {
            $headers['content-type'] = (string) $server->get('CONTENT_TYPE');
        }

        $path = (string) parse_url((string) $server->get('REQUEST_URI', '/'), PHP_URL_PATH);
        [$status, $body, $extra] = \WebhookReceiver\build($this->settings->env())->handle(
            $request->getMethod(),
            Routes::canonical($path),
            (string) $server->get('QUERY_STRING', ''),
            $headers,
            $request->getContent(),
        );

        if (isset($body['__raw'])) {
            return new Response((string) $body['__raw'], $status, $extra + ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
        }

        return self::json($status, (string) json_encode($body, JSON_UNESCAPED_SLASHES), $extra);
    }

    /** @param array<string, string> $headers */
    private static function json(int $status, string $body, array $headers = []): Response
    {
        return new Response($body, $status, $headers + ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }
}
