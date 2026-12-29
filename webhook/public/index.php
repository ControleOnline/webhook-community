<?php

declare(strict_types=1);

// Front controller do fork: a raiz mostra a documentação; todo o resto é do receptor
// (api-platform-integration/webhook-receiver, sem alteração).

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if (in_array($method, ['GET', 'HEAD'], true) && in_array($path, ['/', '/docs', '/openapi.json'], true)) {
    require __DIR__ . '/docs.php';
    render_docs($path === '/openapi.json' || str_starts_with((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json'));
    return;
}

// Pacote publicado: <home>/webhook-receiver. Repositório: webhook/receiver (scripts/fetch-receiver.sh).
foreach ([dirname(__DIR__, 2) . '/webhook-receiver', dirname(__DIR__) . '/receiver'] as $dir) {
    if (is_file($dir . '/public/index.php')) {
        require $dir . '/public/index.php';
        return;
    }
}

http_response_code(503);
header('Retry-After: 60');
header('Content-Type: application/json');
echo '{"accepted":false,"error":"receiver not installed"}';
