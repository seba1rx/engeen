<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use Exhaust\Logging\Logger;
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

    public function showLogin(): array
    {
        $html_content = app()->render(
            'login/login.html.twig',
            [
                "app_info" => app()->conf->website->app_info,
            ]
        );

        Commands::echo(html: $html_content);
        return Commands::all();
    }

    public function logout(): array
    {
        app()->terminate_session = true;

        $dialog = Commands::dialogBuilder(
            icon: 'info',
            title: 'Session terminated',
            text: 'Your session has finished',
            btn_confirm: [
                'text' => 'Ok',
                'callback' => "Exhaust.route('/login')",
            ],
        );
        Commands::dialog(type: 'info', options: $dialog);
        return Commands::all();
    }

    public function showStartPage(): array
    {
        $user = User::where('id', '=', $_SESSION['user_id'])->get()->first();
        $user->person = $user->person();
        $user->activeProfile = $user->activeProfile();

        $html_content = app()->render(
            template: 'main/starter.html.twig',
            context: [
                "app_info" => app()->conf->website->app_info,
                "user" => $user,
                "app" => app()->request,
            ]
        );

        Commands::echo(html: $html_content);
        return Commands::all();
    }
}
