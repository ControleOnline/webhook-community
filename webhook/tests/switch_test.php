<?php

declare(strict_types=1);

// Transition switch (webhook/deploy/index.php) over real HTTP: php webhook/tests/switch_test.php
$home = sys_get_temp_dir() . '/webhook-home-' . bin2hex(random_bytes(6));
foreach (['public_html', 'webhook/public', 'webhook-app/public'] as $dir) {
    mkdir("$home/$dir", 0700, true);
}
copy(dirname(__DIR__) . '/deploy/index.php', "$home/public_html/index.php");
file_put_contents("$home/webhook/public/index.php", '<?php echo "legacy";');
file_put_contents("$home/webhook-app/public/index.php", '<?php echo "app";');

$failures = 0;
$run = static function (string $providers, array $expect) use ($home, &$failures): void {
    file_put_contents("$home/config.php", '<?php return ' . var_export(['WEBHOOK_APP_PROVIDERS' => $providers], true) . ';');
    $port = random_int(20000, 40000);
    $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$home/public_html/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, "$home/public_html", ['PATH' => (string) getenv('PATH')]);
    for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); ++$i) {
        usleep(50000);
    }
    foreach ($expect as $path => $target) {
        $got = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'content' => '{}']]));
        $ok = $got === $target;
        echo ($ok ? 'ok   ' : 'FAIL ') . "[$providers] $path -> $target" . ($ok ? '' : " (got $got)") . "\n";
        $failures += $ok ? 0 : 1;
    }
    proc_terminate($server);
    proc_close($server);
};

$run('', ['/' => 'app', '/docs' => 'app', '/users' => 'app', '/ifood' => 'legacy', '/webhook/ifood' => 'legacy',
    '/app.example.com/mercadolivre' => 'legacy', '/asaas/return/9' => 'legacy', '/github/webhook' => 'legacy']);
$run('ifood', ['/ifood' => 'app', '/webhook/ifood' => 'app', '/99food' => 'legacy', '/whatsapp-cloud' => 'legacy']);
$run('ifood, mercadolivre', ['/oauth/mercadolivre/notifications' => 'app', '/app.example.com/oauth/mercadolivre/notifications' => 'app', '/uber' => 'legacy']);
$run('*', ['/uber' => 'app', '/webhook/transcription' => 'app', '/oauth/github/notifications' => 'app']);
unlink("$home/webhook/public/index.php");
$run('', ['/ifood' => 'app']);

array_map('unlink', array_merge(glob("$home/*/*/*.php") ?: [], glob("$home/*/*.php") ?: [], glob("$home/*.php") ?: []));
exit($failures === 0 ? 0 : 1);
