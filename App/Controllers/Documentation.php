<?php

declare(strict_types=1);

namespace App\Controllers;

use Composer\InstalledVersions;
use Exhaust\Contracts\TemplateBlueprint;
use Exhaust\Exceptions\NotFoundHttpException;
use Exhaust\Facades\Templating\BladeFacade;
use Exhaust\Facades\Templating\PistonFacade;
use Exhaust\Facades\Templating\PlatesFacade;
use Exhaust\Facades\Templating\SmartyFacade;
use Exhaust\Facades\Templating\TwigFacade;
use Exhaust\Response\Commands;

/**
 * The /documentation page, and the live demo of the template engines in it.
 */
final class Documentation extends Controller
{
    /** engine => [facade, template name in that engine's notation] */
    private const ENGINES = [
        'twig' => [TwigFacade::class, 'demos/twig/demo.html.twig'],
        'blade' => [BladeFacade::class, 'demos.blade.demo'],
        'smarty' => [SmartyFacade::class, 'demos/smarty/demo.tpl'],
        'plates' => [PlatesFacade::class, 'framework::demos/plates/demo'],
        'piston' => [PistonFacade::class, 'demos/piston/demo.php'],
    ];

    public function show(): array
    {
        $versions = [];
        foreach (['seba1rx/exhaust', 'seba1rx/sessionadmin'] as $package) {
            $versions[$package] = InstalledVersions::isInstalled($package)
                ? InstalledVersions::getPrettyVersion($package)
                : 'not installed';
        }

        Commands::echo(html: app()->render('landing/documentation.html.twig', [
            'versions' => $versions,
            'engine' => conf()->template_engine->use,
            'engines' => array_keys(self::ENGINES),
        ]));

        return Commands::all();
    }

    /**
     * GET /documentation/engines/{engine}: renders the same data with another
     * engine than the configured one, through its facade, into #engine_demo.
     */
    public function engineDemo(string $engine): array
    {
        [$facade, $template] = self::ENGINES[$engine] ?? throw new NotFoundHttpException("Unknown template engine '{$engine}'");

        /** @var TemplateBlueprint $renderer */
        $renderer = new $facade();
        $html = $renderer->render($template, [
            'title' => 'Rendered with ' . ucfirst($engine),
            'items' => ['Routes', 'Commands', 'Sessions'],
            'userInput' => '<script>alert("xss")</script>',
            'showTip' => true,
            'tip' => 'the input above is escaped, not executed',
        ]);

        Commands::html('engine_demo', $html);
        return Commands::all();
    }
}
