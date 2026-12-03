<?php

declare(strict_types=1);

namespace App\Support;

use Exhaust\Request\Request;
use Exhaust\Response\Response;

/**
 * Response hook (app()->onResponse in bootstrap.php): the dialog of a 401 leads to /login.
 *
 * Inside the app (fetch), a 401 (guest, or a session ended because the password changed)
 * answers a dialog that explains it. Its Ok used to go nowhere, so the user stayed on the
 * page that was no longer theirs. The dialog now gets a "Log in" button and a timer, both
 * calling Engeen.route('/login'): the SweetAlert2 driver runs the timer callback on any close
 * a button does not handle (the timer, Escape), so every way out goes to the login.
 *
 * Only the 401 of a route guarded by `auth` or `credentials` changes. Other 401s are not about
 * a missing or ended session: the wrong credentials of POST /login keep their plain dialog, so
 * the user stays on the form with what they typed. Answers without a dialog (JSON of api
 * routes) and other statuses are left untouched.
 */
final class UnauthorizedLeadsToLogin
{
    private const TO_LOGIN = "Engeen.route('/login')";

    /**
     * @param Response $response
     * @param Request $request
     * @return Response|null null: the response is changed in place, or not at all
     */
    public function __invoke(Response $response, Request $request): ?Response
    {
        if ($response->getStatus() !== 401 || !self::isGuarded($request)) {
            return null;
        }
        $data = $response->getJson();
        if (!is_array($data) || !isset($data['dialog']) || !is_array($data['dialog'])) {
            return null;
        }

        foreach ($data['dialog'] as $type => $dialog) {
            if (!is_array($dialog)) {
                continue;
            }
            $dialog['buttons'] = ['confirm' => ['text' => 'Log in', 'callback' => self::TO_LOGIN]];
            $dialog['timer'] = ['time' => 5000, 'callback' => self::TO_LOGIN];
            $data['dialog'][$type] = $dialog;
        }
        $response->body(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return null;
    }

    /**
     * Tells whether the matched route runs the `auth` or `credentials` guard.
     *
     * @param Request $request
     * @return bool
     */
    private static function isGuarded(Request $request): bool
    {
        foreach ((array) ($request->route['pipeline'] ?? []) as $middleware) {
            if ($middleware === 'auth' || (is_string($middleware) && str_starts_with($middleware, 'credentials'))) {
                return true;
            }
        }
        return false;
    }
}
