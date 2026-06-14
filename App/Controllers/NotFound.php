<?php

declare(strict_types=1);

namespace App\Controllers;

use Exhaust\Response\Commands;

class NotFound
{

    public function __invoke(): array
    {
        Commands::log("error", "Route not found");
        return Commands::all();
    }
}
