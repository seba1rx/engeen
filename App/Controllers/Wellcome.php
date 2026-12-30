<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Support\AuthSession;
use App\Support\Realtime;
use Exhaust\Exceptions\UnauthorizedHttpException;
use Exhaust\Logging\Log;
use Exhaust\Response\Commands;

class Wellcome extends Controller
{

    public function showLandingPage(): array
    {
        $html_content = app()->render(
            'landing/landing.html.twig',
            []
        );

        Commands::echo(html: $html_content);
        return Commands::all();
    }

    /**
     * The login form; a user who is already logged in goes to the start page instead.
     *
     * /login has no `credentials` guard: an outdated session still counts as logged in here
     * and is sent to /start, whose guard ends it (401, dialog to /login); the next /login
     * then shows the form. One extra hop, no loop.
     *
     * @return array the commands: the form (echo), or the route to /start
     */
    public function showLogin(): array
    {
        if (AuthSession::isAuthenticated()) {
            Commands::script("Engeen.route('/start')");
            return Commands::all();
        }

        $html_content = app()->render(
            'login/login.html.twig',
            [
                "app_info" => app()->conf->website->app_info,
            ]
        );

        Commands::echo(html: $html_content);
        return Commands::all();
    }

    /**
     * Ends the session (POST /logout). The session manager buries the id and
     * starts a new guest one, so no earlier cookie authenticates again.
     */
    public function logout(): array
    {
        try {
            // websocket on: closes this session's connections first (a failure never blocks the logout)
            Realtime::endSession();
        } catch (\Throwable $e) {
            Log::error('Logout: the websocket session could not be ended: ' . $e->getMessage());
        }
        try {
            app()->sessionManager->terminate();
        } catch (\Throwable $e) {
            Log::error('Logout: terminate() failed: ' . $e->getMessage());
        }

        $dialog = Commands::dialogBuilder(
            icon: 'info',
            title: 'Session terminated',
            text: 'Your session has finished',
            btn_confirm: [
                'text' => 'Ok',
                'callback' => "Engeen.route('/login')",
            ],
            // Escape (or the time running out) runs this one: the page behind is no longer theirs
            timer: ['time' => 5000, 'callback' => "Engeen.route('/login')"],
        );
        Commands::dialog(type: 'info', options: $dialog);
        return Commands::all();
    }

    public function showStartPage(): array
    {
        $user = User::find(AuthSession::userId())
            ?? throw new UnauthorizedHttpException(null, 'Authentication required');
        $user->person = $user->person();
        $user->activeProfile = $user->activeProfile();

        $html_content = app()->render(
            template: 'main/starter.html.twig',
            context: [
                "app_info" => app()->conf->website->app_info,
                "user" => $user,
            ]
        );

        Commands::echo(html: $html_content);
        return Commands::all();
    }
}
