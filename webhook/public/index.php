<?php

declare(strict_types=1);

// Front controller do fork: só atende o que está em routes.php. A raiz mostra a documentação; os
// webhooks vão para o receptor (api-platform-integration/webhook-receiver, sem alteração).

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$lookup = $method === 'HEAD' ? 'GET' : $method;
$allowed = false;
foreach (require __DIR__ . '/routes.php' as $route) {
    [$verb, $template] = explode(' ', $route, 2);
    if ($verb === $lookup && preg_match('#^' . preg_replace('#\\\{\w+\\\}#', '[^/]+', preg_quote($template, '#')) . '$#D', $path) === 1) {
        $allowed = true;
        break;
    }
}
if (!$allowed) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo '{"error":"not found"}';
    return;
}

if ($lookup === 'GET' && in_array($path, ['/', '/docs', '/openapi.json'], true)) {
    require __DIR__ . '/docs.php';
    render_docs($path === '/openapi.json' || str_starts_with((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json'));
    return;
}

// O receptor lê o REQUEST_URI: entrega a ele o caminho canônico (aliases.php).
$canonical = (require __DIR__ . '/aliases.php')($path);
if ($canonical !== $path) {
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $_SERVER['REQUEST_URI'] = $canonical . ($query === '' ? '' : '?' . $query);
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
