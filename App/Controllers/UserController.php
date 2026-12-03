<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Support\AuthSession;
use Exhaust\Exceptions\NotFoundHttpException;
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

    /**
     * Edit form of a user (demo fragment).
     *
     * @param mixed $id path segment {id}
     * @return array the commands that put the form in #content_section
     * @throws NotFoundHttpException when {id} is not a positive integer or the user does not exist
     */
    public function edit(mixed $id): array
    {
        // {id} comes from the URL: only an existing user has an edit form
        $digits = is_int($id) || is_string($id) ? (string) $id : '';
        // canonical ids only: /users/01/edit is not /users/1/edit
        if (preg_match('/^[1-9][0-9]*$/', $digits) !== 1 || User::find((int) $digits) === null) {
            throw new NotFoundHttpException('User not found');
        }
        $id = (int) $digits;

        // never pass app() or the request to a view: App::$conf holds credentials
        $html_content = app()->render(
            'user/show.html.twig',
            [
                "id" => (int) $id,
            ]
        );

        Commands::html("content_section", $html_content);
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
