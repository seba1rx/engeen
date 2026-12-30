<?php

// Base path of the app from Exhaust\Support\Paths (APP_ROOT, else the parent of
// the web root, else the current directory). Define APP_ROOT in public/index.php
// and in bin/engeen so the web server and the CLI resolve the same directory.
$base_path = \Exhaust\Support\Paths::base();
$tpl_engine_conf = app()->conf->template_engine->configuration;
$templatesBaseDir = [
    "{$base_path}/{$tpl_engine_conf->pathToTemplates}",
    "{$base_path}/{$tpl_engine_conf->pathToFrameworkTemplates}",
];
$compilationDir = "{$base_path}/{$tpl_engine_conf->pathToCompilation}";

$loader = new \Twig\Loader\FilesystemLoader($templatesBaseDir);
$twig = new \Twig\Environment($loader, [
    'cache' => $compilationDir,
    // 'cache' => false, // disable the cache
    'debug' => $tpl_engine_conf->options->debug,
    // Outside production an edited template is recompiled on the next request. In production
    // templates are compiled once: empty storage/templates_compile/ on every deploy.
    'auto_reload' => !\Exhaust\Config\Env::isProduction(),
    'strict_variables' => $tpl_engine_conf->options->strict_variables,
]);
$twig->addGlobal(name: 'DEBUG_FRONTEND', value: DEBUG_FRONTEND);

// {{ csrf_meta() }} prints <meta name="csrf-token">; engeen.js sends it as X-CSRF-Token.
// A function, not a global: the token lives in the session, which starts after this file.
$twig->addFunction(new \Twig\TwigFunction('csrf_meta', static fn (): string => \Exhaust\Security\Csrf::metaTag(), ['is_safe' => ['html']]));

// {{ realtime().websocket }}, .tabmanager, .url: the optional real-time switches (never a secret)
$twig->addFunction(new \Twig\TwigFunction('realtime', static fn (): array => \App\Support\Realtime::client()));

return $twig;