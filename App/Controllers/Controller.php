<?php

declare(strict_types=1);

namespace App\Controllers;

class Controller
{

    /**
     * Determines whether the routing system may invoke the action after middleware evaluation.
     */
    public bool $procedeToAction = true;

    public function __construct(array $middlewares)
    {
        $this->invokeBeforeMiddlewares($middlewares, app()->request->payload);
    }

    public function invokeBeforeMiddlewares(array $middlewares, \stdClass $payload = new \stdClass): void
    {
        foreach ($middlewares as $className) {
            $fullClassName = "\App\Middlewares\\" . $className;
            $middleware = new $fullClassName();
            $middleware($payload);
        }

        if (app()->terminate_session) {
            if (!isset(app()->response)) app()->response = new \stdClass;
        }
    }
}
