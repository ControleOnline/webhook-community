<?php

declare(strict_types=1);

// Webhook host checks through the real Symfony kernel (no mocks of our code): php webhook/tests/webhook_test.php
// Without Firestore credentials every store fails and the receiver keeps the event in the spool (local disk),
// which is how the stored document is inspected here.

use App\Kernel;
use App\Webhook\Routes;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$spool = sys_get_temp_dir() . '/webhook-spool-' . bin2hex(random_bytes(6));
$settings = [
    'APP_SECRET' => 'test', 'WEBHOOK_RECEIVER_CONFIG' => '/nonexistent', 'WEBHOOK_SPOOL_DIR' => $spool,
    'WEBHOOK_RECEIVER_ENABLED' => '1', 'WEBHOOK_SECRET_IFOOD' => 'ifood-secret', 'WHATSAPP_CLOUD_VERIFY_TOKEN' => 'verify-me',
    'WEBHOOK_SECRET_GITHUB' => 'gh-secret',
];
foreach ($settings as $name => $value) {
    $_SERVER[$name] = $_ENV[$name] = $value;
}
$cache = sys_get_temp_dir() . '/webhook-kernel-' . bin2hex(random_bytes(6));
$kernel = new class ('test', false, $cache) extends Kernel {
    public function __construct(string $env, bool $debug, private readonly string $tmp)
    {
        parent::__construct($env, $debug);
    }

    public function getCacheDir(): string
    {
        return $this->tmp . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->tmp . '/log';
    }
};
$kernel->boot();

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};
$http = static function (string $method, string $uri, string $body = '', array $server = []) use ($kernel) {
    $request = Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$env = static fn (string $name): string => trim((string) ($_SERVER[$name] ?? ''));
$direct = static function (string $method, string $uri, string $body, array $server) use ($env): array {
    $headers = ['content-type' => 'application/json'];
    foreach ($server as $key => $value) {
        if (str_starts_with($key, 'HTTP_')) {
            $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
        }
    }
    $path = (string) parse_url($uri, PHP_URL_PATH);

    return \WebhookReceiver\build($env)->handle($method, Routes::canonical($path), (string) parse_url($uri, PHP_URL_QUERY), $headers, $body);
};
$clearSpool = static function () use ($spool): void {
    array_map('unlink', glob("$spool/*") ?: []);
};

// 1. Every route answers exactly what the receiver module answers for the canonical path.
$keepalive = '{"code":"KEEPALIVE","merchantIds":["m1"]}';
$cases = [];
foreach (Routes::ALL as $name => [$method, $path]) {
    $uri = strtr($path, ['{appDomain}' => 'app.example.com', '{id}' => '123']);
    $cases[$name] = $method === 'GET'
        ? ['GET', $uri . '?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=42', '', []]
        : ['POST', $uri . '?x=1', '{"test":true}', []];
}
$cases['ifood_keepalive'] = ['POST', '/ifood', $keepalive, ['HTTP_X_IFOOD_SIGNATURE' => hash_hmac('sha256', $keepalive, 'ifood-secret')]];
$cases['ifood_keepalive_forged'] = ['POST', '/ifood', $keepalive, ['HTTP_X_IFOOD_SIGNATURE' => 'bad']];
$cases['github_signed'] = ['POST', '/github', '{"zen":1}', ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', '{"zen":1}', 'gh-secret')]];
$cases['whatsapp_verify_wrong'] = ['GET', '/whatsapp-cloud?hub.mode=subscribe&hub.verify_token=no&hub.challenge=1', '', []];
foreach ($cases as $name => [$method, $uri, $body, $server]) {
    $response = $http($method, $uri, $body, $server);
    [$status, $expected, $extra] = $direct($method, $uri, $body, $server);
    $expectedBody = isset($expected['__raw']) ? $expected['__raw'] : json_encode($expected, JSON_UNESCAPED_SLASHES);
    $sameHeaders = true;
    foreach ($extra as $header => $value) {
        $sameHeaders = $sameHeaders && $response->headers->get($header) === $value;
    }
    $check($response->getStatusCode() === $status && $response->getContent() === $expectedBody && $sameHeaders,
        "$method $uri answers like the receiver ($status)");
    $clearSpool();
}
$check($http('POST', '/ifood', $keepalive, $cases['ifood_keepalive'][3])->getContent() === '{"merchantIds":["m1"]}', 'iFood KEEPALIVE keeps the stores online');
$check($http('GET', '/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=42')->getContent() === '42', 'WhatsApp handshake returns the challenge');

// 2. The short URL is stored with the path the API knows, raw query and body untouched.
$clearSpool();
$response = $http('POST', '/github?x=1', '{"zen":1}', $cases['github_signed'][3]);
$stored = json_decode((string) @file_get_contents((glob("$spool/*.json") ?: [''])[0]), true);
$check($response->getStatusCode() === 200 && str_contains($response->getContent(), '"spooled":true'), 'event kept when the store is down');
$check(($stored['document']['path'] ?? null) === '/webhook/github' && ($stored['document']['query'] ?? null) === 'x=1'
    && ($stored['document']['body'] ?? null) === '{"zen":1}', 'POST /github stored as /webhook/github');
$clearSpool();
$http('POST', '/app.example.com/mercadolivre', '{"a":1}');
$stored = json_decode((string) @file_get_contents((glob("$spool/*.json") ?: [''])[0]), true);
$check(($stored['document']['path'] ?? null) === '/app.example.com/oauth/mercadolivre/notifications', 'tenant Mercado Livre path kept');
$clearSpool();

// 3. Receiver switched off: 503, nothing stored; docs stay up.
$_SERVER['WEBHOOK_RECEIVER_ENABLED'] = $_ENV['WEBHOOK_RECEIVER_ENABLED'] = '0';
$response = $http('POST', '/ifood', '{"test":1}');
$check($response->getStatusCode() === 503 && glob("$spool/*.json") === [], 'receiver off answers 503 and stores nothing');
$check($http('GET', '/', '', ['HTTP_ACCEPT' => 'application/ld+json'])->getStatusCode() === 200, 'docs up with the receiver off');
$_SERVER['WEBHOOK_RECEIVER_ENABLED'] = $_ENV['WEBHOOK_RECEIVER_ENABLED'] = '1';

// 4. / and /docs come from API Platform, like api-community.
$entry = $http('GET', '/', '', ['HTTP_ACCEPT' => 'application/ld+json']);
$check($entry->getStatusCode() === 200 && str_starts_with((string) $entry->headers->get('Content-Type'), 'application/ld+json')
    && isset(json_decode($entry->getContent(), true)['@context']), '/ is the API Platform entrypoint (ld+json)');
$html = $http('GET', '/docs', '', ['HTTP_ACCEPT' => 'text/html']);
$check($html->getStatusCode() === 200 && str_starts_with((string) $html->headers->get('Content-Type'), 'text/html'), '/docs renders the API Platform docs page');
$spec = $http('GET', '/docs.jsonopenapi');
$doc = json_decode($spec->getContent(), true);
$documented = [];
foreach ($doc['paths'] ?? [] as $path => $item) {
    foreach (array_keys($item) as $verb) {
        if (in_array($verb, ['get', 'post'], true)) {
            $documented[] = strtoupper($verb) . ' ' . $path;
        }
    }
}
$public = [];
foreach (Routes::ALL as [$method, $path, $isPublic]) {
    if ($isPublic) {
        $public[] = "$method $path";
    }
}
sort($documented);
sort($public);
$check($spec->getStatusCode() === 200 && $documented === $public, 'OpenAPI lists only (and all) the public webhook addresses');

// 5. Public docs never reveal internals (Luiz 2027-01-01).
// The docs page embeds API Platform's empty OAuth settings (tokenUrl, clientSecret): standard UI config, not ours.
$text = strtolower($spec->getContent() . preg_replace('#"oauth":\{[^}]*\}#', '', $html->getContent()) . $entry->getContent());
$leaks = array_filter(['firebase', 'firestore', 'assinatura', 'signature', 'hmac', '1 mb', '1mb', 'whisper', 'worker', 'token',
    'spool', '"401"', '"403"', '"413"', '"503"', 'secret'], static fn (string $word): bool => str_contains($text, $word));
$check($leaks === [], 'public docs without internal details ' . implode(', ', $leaks));

// 6. Nothing else of api-community or of the previous host is exposed.
$leaked = [];
foreach (['/users', '/people', '/orders', '/products', '/integrations', '/token', '/mcp', '/oauth/authorize',
    '/oauth/mercadolivre/return', '/health', '/openapi.json', '/webhook/N8N', '/webhook/health/ifood',
    '/webhook/internal/v1/batch', '/integrations/trello/webhook', '/mercadolivre/x', '/webhook/mercadolivre'] as $path) {
    foreach (['GET', 'POST'] as $method) {
        $status = $http($method, $path, '{}')->getStatusCode();
        if ($status !== 404 && $status !== 405) {
            $leaked[] = "$method $path => $status";
        }
    }
}
$check($leaked === [], 'other paths answer 404 ' . implode(', ', $leaked));

$clearSpool();
@rmdir($spool);
exit($failures === 0 ? 0 : 1);
