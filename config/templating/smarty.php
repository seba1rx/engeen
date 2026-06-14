<?php

use \Smarty\Smarty;

if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $base_path = __DIR__ . "/../../";
} else {
    $base_path = rtrim($_SERVER['DOCUMENT_ROOT'], "public");
    $base_path = rtrim($base_path, "/");
}

$tpl_engine_conf = app()->conf->template_engine->configuration;

$smarty = new Smarty();
$smarty->cache_lifetime = 300;
$smarty->setTemplateDir([
    "{$base_path}/{$tpl_engine_conf->pathToTemplates}",
    "{$base_path}/{$tpl_engine_conf->pathToFrameworkTemplates}",
]);
$smarty->setCompileDir("{$base_path}/{$tpl_engine_conf->pathToCompilation}");
$smarty->setCacheDir("{$base_path}/{$tpl_engine_conf->pathToCache}");

return $smarty;
