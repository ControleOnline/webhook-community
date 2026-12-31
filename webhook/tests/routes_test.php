<?php

declare(strict_types=1);

// Rotas de webhook com um Firestore falso (em memória) e por HTTP real (php -S + spool).
// Sem Composer: php webhook/tests/routes_test.php (depois de scripts/fetch-receiver.sh).

$root = dirname(__DIR__);
require $root . '/receiver/src/Receiver.php';
require $root . '/receiver/src/Firestore.php';

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
};

$fake = new class () {
    /** @var array<string, array> */
    public array $documents = [];

    public function write(string $provider, string $id, array $document): void
    {
        WebhookReceiver\Firestore::fields($document); // o documento precisa ser serializável
        $this->documents["webhooks/$provider/events/$id"] = $document;
    }
};
$receiver = new WebhookReceiver\Receiver($fake->write(...), static fn (string $name): string => '');

$routes = [
    '/webhook/ifood' => ['ifood', 202],
    '/webhook/99food' => ['food99', 200],
    '/oauth/mercadolivre/notifications' => ['mercadolivre', 200],
    '/app.example.com/oauth/mercadolivre/notifications' => ['mercadolivre', 200],
    '/webhook/uber' => ['uber', 200],
    '/webhook/whatsapp' => ['whatsapp', 200],
    '/webhook/whatsapp-cloud' => ['whatsapp_cloud', 200],
    '/webhook/github' => ['github', 200],
    '/github/webhook' => ['github', 200],
    '/oauth/github/notifications' => ['github', 200],
    '/webhook/asaas/return/123' => ['asaas', 202],
    '/webhook/clicksign' => ['clicksign', 200],
    '/webhook/transcription' => ['transcription', 200],
];
foreach ($routes as $path => [$provider, $expected]) {
    [$status, $body] = $receiver->handle('POST', $path, '', ['content-type' => 'application/json'], '{"test":true}');
    $stored = $fake->documents["webhooks/$provider/events/" . ($body['id'] ?? '')] ?? null;
    $check($status === $expected && ($stored['path'] ?? null) === $path && $stored['body'] === '{"test":true}', "grava $path -> $provider ($status)");
}

$spec = json_decode((string) file_get_contents($root . '/public/openapi.json'), true);
$canonical = require $root . '/public/aliases.php';
foreach ($spec['paths'] as $path => $operations) {
    if (isset($operations['post'])) {
        $sample = strtr($path, ['{appDomain}' => 'app.example.com', '{id}' => '123']);
        $check(WebhookReceiver\Receiver::provider('POST', $canonical($sample)) !== null, "documentada e atendida: $path");
    }
}
foreach (array_keys(WebhookReceiver\Receiver::ROUTES) as $pattern) {
    $documented = false;
    foreach (array_keys($spec['paths']) as $path) {
        $documented = $documented || preg_match($pattern, strtr($path, ['{appDomain}' => 'x', '{id}' => '1'])) === 1;
    }
    $check($documented, "atendida e documentada: $pattern");
}

// HTTP real: sem credencial o Firestore falha e o evento vai para o spool (disco) com 2xx.
$spool = sys_get_temp_dir() . '/webhook-spool-' . bin2hex(random_bytes(6));
$http = static function (bool $enabled, array $requests) use ($root, $spool): array {
    $port = random_int(20000, 40000);
    $env = ['PATH' => (string) getenv('PATH'), 'WEBHOOK_RECEIVER_ENABLED' => $enabled ? '1' : '0', 'WEBHOOK_SPOOL_DIR' => $spool, 'WEBHOOK_RECEIVER_CONFIG' => '/nonexistent'];
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $root . '/public/index.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, $env);
    for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); ++$i) {
        usleep(50000);
    }
    $out = [];
    foreach ($requests as [$method, $path]) {
        $body = file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => [
            'method' => $method, 'ignore_errors' => true, 'header' => 'Content-Type: application/json', 'content' => $method === 'POST' ? '{"test":1}' : '',
        ]]));
        preg_match('#\s(\d{3})#', $http_response_header[0], $m);
        $out[] = [(int) $m[1], (string) $body];
    }
    proc_terminate($server);
    proc_close($server);

    return $out;
};

// URL curta: atendida e gravada com o caminho que a API conhece.
foreach (['/ifood' => '/webhook/ifood', '/mercadolivre' => '/oauth/mercadolivre/notifications',
    '/app.example.com/mercadolivre' => '/app.example.com/oauth/mercadolivre/notifications',
    '/asaas/return/7' => '/webhook/asaas/return/7', '/github/webhook' => '/github/webhook'] as $short => $long) {
    $check($canonical($short) === $long, "caminho curto $short -> $long");
}
$short = $http(true, [['POST', '/github?x=1']]);
$stored = json_decode((string) file_get_contents((glob("$spool/*.json") ?: [''])[0]), true);
$check($short[0][0] === 200 && str_contains((string) json_encode($stored, JSON_UNESCAPED_SLASHES), '"path":"/webhook/github","query":"x=1"'), 'POST /github grava como /webhook/github');
array_map('unlink', glob("$spool/*") ?: []);

[$docs, $json, $event] = $http(true, [['GET', '/'], ['GET', '/openapi.json'], ['POST', '/webhook/ifood']]);
$check($docs[0] === 200 && str_contains($docs[1], '/webhook/ifood') && str_contains($docs[1], '<h1>'), 'raiz mostra a documentação');
$check($json[0] === 200 && isset(json_decode($json[1], true)['paths']), '/openapi.json');
$check($event[0] === 202 && str_contains($event[1], '"spooled":true') && count(glob("$spool/*.json") ?: []) === 1, 'POST por HTTP é guardado');

[$docs, $event] = $http(false, [['GET', '/'], ['POST', '/webhook/ifood']]);
$check($docs[0] === 200, 'documentação no ar com o receptor desligado');
$check($event[0] === 503, 'receptor desligado responde 503');

// A lista de rotas do host é exatamente esta: webhooks, raiz e documentação.
$expectedRoutes = [
    'GET /', 'GET /docs', 'GET /openapi.json',
    'POST /ifood', 'POST /99food', 'POST /mercadolivre', 'POST /{appDomain}/mercadolivre', 'POST /uber',
    'GET /whatsapp', 'POST /whatsapp', 'GET /whatsapp-cloud', 'POST /whatsapp-cloud',
    'POST /github', 'POST /asaas/return/{id}', 'POST /clicksign', 'POST /transcription',
    'POST /webhook/ifood', 'POST /webhook/99food',
    'POST /oauth/mercadolivre/notifications', 'POST /{appDomain}/oauth/mercadolivre/notifications',
    'POST /webhook/uber',
    'GET /webhook/whatsapp', 'POST /webhook/whatsapp', 'GET /webhook/whatsapp-cloud', 'POST /webhook/whatsapp-cloud',
    'POST /webhook/github', 'POST /github/webhook', 'POST /oauth/github/notifications',
    'POST /webhook/asaas/return/{id}', 'POST /webhook/clicksign',
    'POST /webhook/transcription',
];
$routesList = require $root . '/public/routes.php';
$check($routesList === $expectedRoutes, 'routes.php não tem rota fora da lista de webhook + raiz/docs');

$documented = [];
foreach ($spec['paths'] as $path => $operations) {
    foreach (array_keys($operations) as $verb) {
        $documented[] = strtoupper($verb) . ' ' . $path;
    }
}
$webhooks = array_values(array_diff($expectedRoutes, ['GET /', 'GET /docs', 'GET /openapi.json']));
sort($documented);
sort($webhooks);
$check($documented === $webhooks, 'a documentação tem só (e todas) as rotas de webhook');

$foreign = ['/users', '/people', '/orders', '/products', '/integrations', '/invoices', '/token', '/mcp', '/oauth/authorize',
    '/oauth/mercadolivre/return', '/notifications', '/health', '/index.php', '/webhook/N8N',
    '/webhook/health/ifood', '/webhook/internal/v1/batch', '/integrations/trello/webhook', '/docs.jsonopenapi', '/contexts/Entrypoint'];
$requests = [];
foreach ($foreign as $path) {
    $requests[] = ['GET', $path];
    $requests[] = ['POST', $path];
}
$leaks = [];
foreach ($http(true, $requests) as $i => [$status]) {
    if ($status !== 404) {
        $leaks[] = implode(' ', $requests[$i]) . " => $status";
    }
}
$check($leaks === [], 'endpoints da API respondem 404 ' . implode(', ', $leaks));

array_map('unlink', glob("$spool/*") ?: []);
@rmdir($spool);
exit($failures === 0 ? 0 : 1);
