<?php

declare(strict_types=1);

use App\Controller\WebhookController;
use App\Webhook\Routes;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// The closed list of what this host answers besides / and /docs (API Platform). Everything else is 404.
return static function (RoutingConfigurator $routes): void {
    foreach (Routes::ALL as $name => [$method, $path]) {
        $routes->add('webhook_' . $name, $path)
            ->controller(WebhookController::class)
            ->methods([$method])
            ->requirements(Routes::REQUIREMENTS)
            ->stateless();
    }
};
