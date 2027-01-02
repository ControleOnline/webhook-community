<?php

declare(strict_types=1);

// public_html/index.php on the Locaweb site (api-platform-integration#455).
// Transition switch, one provider at a time: the Symfony app (<home>/webhook-app) answers /, /docs, every unknown
// path and the providers listed in WEBHOOK_APP_PROVIDERS of <home>/config.php (comma separated slugs below, or "*");
// the other providers stay on the previous front controller (<home>/webhook) while it exists.
// Remove the switch (keep only the last require) once WEBHOOK_APP_PROVIDERS is "*" and <home>/webhook is deleted.
// No Composer here on purpose: loading the app's autoloader and then the previous receiver would declare its
// classes twice.

$home = dirname(__DIR__);
$legacy = $home . '/webhook/public/index.php';
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

$provider = match (true) {
    preg_match('#^/(?:webhook/)?(ifood|99food|uber|whatsapp-cloud|whatsapp|clicksign|transcription)$#D', $path, $m) === 1 => $m[1],
    preg_match('#^/(?:github|webhook/github|github/webhook|oauth/github/notifications)$#D', $path) === 1 => 'github',
    preg_match('#^/(?:webhook/)?asaas/return/[^/]+$#D', $path) === 1 => 'asaas',
    preg_match('#^/(?:[^/]+\.[^/]+/)?(?:mercadolivre|oauth/mercadolivre/notifications)$#D', $path) === 1 => 'mercadolivre',
    default => null,
};

if ($provider !== null && is_file($legacy)) {
    $config = is_file($home . '/config.php') ? (array) (require $home . '/config.php') : [];
    $moved = array_map('trim', explode(',', (string) (getenv('WEBHOOK_APP_PROVIDERS') ?: ($config['WEBHOOK_APP_PROVIDERS'] ?? ''))));
    if (!in_array('*', $moved, true) && !in_array($provider, $moved, true)) {
        require $legacy;
        return;
    }
}

require $home . '/webhook-app/public/index.php';
