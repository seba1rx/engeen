<?php

if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $base_path = __DIR__ . "/../../";
} else {
    $base_path = rtrim($_SERVER['DOCUMENT_ROOT'], "public");
    $base_path = rtrim($base_path, "/");
}

$tpl_engine_conf = app()->conf->template_engine->configuration;

$templatesBaseDir = [
    "{$base_path}/{$tpl_engine_conf->pathToTemplates}",
    "{$base_path}/{$tpl_engine_conf->pathToFrameworkTemplates}",
];
$compilationDir = "{$base_path}/{$tpl_engine_conf->pathToCompilation}";

$loader = new \Twig\Loader\FilesystemLoader($templatesBaseDir);
$twig = new \Twig\Environment($loader, [
    'cache' => $compilationDir,
    'debug' => $tpl_engine_conf->options->debug,
    'strict_variables' => $tpl_engine_conf->options->strict_variables,
]);
$twig->addGlobal(name: 'DEBUG_FRONTEND', value: DEBUG_FRONTEND);

return $twig;
