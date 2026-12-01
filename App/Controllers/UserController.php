<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Support\AuthSession;
use Exhaust\Exceptions\UnauthorizedHttpException;
use Exhaust\Response\Commands;

class UserController extends Controller
{

    public function index(): array
    {
        return [];
    }

    public function create(): array
    {
        return [];
    }

    public function store(): array
    {
        return [];
    }

    public function show(string $id): array
    {
        return [];
    }

    public function edit(mixed $id): array
    {
        $html_content = app()->render(
            'user/show.html.twig',
            [
                "app" => app(),
            ]
        );

        Commands::html("div_user_edit", $html_content);
        return Commands::all();
    }

    public function update(string $id): array
    {
        return [];
    }

    public function destroy(string $id): array
    {
        return [];
    }

    public function showUserProfile(): array
    {
        $user = User::find(AuthSession::userId())
            ?? throw new UnauthorizedHttpException(null, 'Authentication required');
        $user->person = $user->person();
        $user->activeProfile = $user->activeProfile();
        $user->profiles = $user->profiles();

        $html_content = app()->render(
            'main/user_profile.html.twig',
            [
                "user" => $user,
            ]
        );

        Commands::html("content_section", $html_content);
        return Commands::all();
    }
}
