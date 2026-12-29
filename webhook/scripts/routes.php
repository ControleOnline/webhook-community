<?php

declare(strict_types=1);

// Equivalente ao debug:router: todas as rotas que o host expõe.
foreach (require dirname(__DIR__) . '/public/routes.php' as $route) {
    [$method, $path] = explode(' ', $route, 2);
    printf("%-5s %s\n", $method, $path);
}
