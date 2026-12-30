<?php

declare(strict_types=1);

/**
 * Run as a subprocess by RealtimeOffTest: boots the app as the CLI does, loads the routes,
 * the console config and the template switches, and prints the classes of the optional
 * packages that got loaded (none expected with both switches off).
 */

require __DIR__ . '/../../bootstrap.php';

require APP_ROOT . '/config/routes.php';
$console = require APP_ROOT . '/config/console.php';
$console['schedule'](new \Exhaust\Scheduling\Schedule());
\App\Support\Realtime::client();
\App\Support\Realtime::tabHandler();

$loaded = array_values(array_filter(
    get_declared_classes(),
    static fn (string $class): bool => str_starts_with($class, 'ExhaustWebsocket\\') || str_starts_with($class, 'Seba1rx\\TabManager\\'),
));
echo json_encode(['loaded' => $loaded, 'commands' => $console['commands']]), "\n";
