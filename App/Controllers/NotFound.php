<?php

declare(strict_types=1);

namespace App\Controllers;

use Exhaust\Response\Commands;

/**
 * Answers async (engeen.js) requests to unknown paths. Exhaust sends the
 * commands with status 404, so the dialog is what the user sees.
 */
class NotFound
{

    public function __invoke(): array
    {
        Commands::log("error", "Route not found");
        Commands::dialog(
            type: 'error',
            options: Commands::dialogBuilder(
                icon: 'error',
                title: 'Not found',
                text: 'The page you asked for does not exist',
            ),
        );
        return Commands::all();
    }
}
