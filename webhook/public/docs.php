<?php

declare(strict_types=1);

/** Documentação da raiz, gerada de openapi.json. Sem JavaScript e sem dependências. */
function render_docs(bool $json): void
{
    $source = (string) file_get_contents(__DIR__ . '/openapi.json');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=300');
    if ($json) {
        header('Content-Type: application/json');
        echo $source;
        return;
    }
    $spec = json_decode($source, true, 32, JSON_THROW_ON_ERROR);
    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">',
    '<meta name="viewport" content="width=device-width, initial-scale=1">',
    '<title>', $e($spec['info']['title']), '</title><style>',
    'body{font-family:system-ui,sans-serif;max-width:60rem;margin:2rem auto;padding:0 1rem;line-height:1.5;color:#1b1f24;background:#fff}',
    'section{border:1px solid #d0d7de;border-radius:8px;padding:.75rem 1rem;margin:.75rem 0}h2{font-size:1rem;margin:0;overflow-wrap:anywhere}',
    '.m{display:inline-block;min-width:3.5rem;font-weight:700;color:#0b6e4f}p{margin:.4rem 0 0}',
    '</style></head><body><h1>', $e($spec['info']['title']), '</h1><p>', $e($spec['info']['description']), '</p>',
    '<p><a href="/openapi.json">openapi.json</a></p>';
    foreach ($spec['paths'] as $path => $operations) {
        foreach ($operations as $method => $op) {
            $codes = [];
            foreach ($op['responses'] as $code => $response) {
                $codes[] = $code . ' ' . $response['description'];
            }
            echo '<section><h2><span class="m">', $e(strtoupper($method)), '</span> ', $e($path), '</h2><p>',
            $e($op['summary']), '</p><p><small>', $e(implode(' · ', $codes)), '</small></p></section>';
        }
    }
    echo '</body></html>';
}
