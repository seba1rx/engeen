<?php

declare(strict_types=1);

namespace App\Controllers\Authentication;

use App\Controllers\Controller;
use App\Models\User;
use Exhaust\Response\Commands;

final class Authenticate extends Controller
{

    public function verifyCredentials(array $credentials): array
    {
        $execution = User::checkCredentials($credentials['userEmail'], $credentials['userPassword']);

        $success = "
            Swal.fire({
                title: 'Logged in!',
                icon: 'success',
                showConfirmButton: false,
                timer: 1000,
                timerProgressBar: true
            }).then((result) => {
                window.location.href = '/start';
            });
        ";

        $fail = "
            Swal.fire({
                title: 'Wrong credentials',
                icon: 'error',
            });
        ";

        if ($execution['is_ok']) {
            if ($execution['data'] !== false) {
                app()->sessionManager->createUserSession($execution['data']['id']);
            }
            Commands::script($success);
        } else {
            Commands::script($fail);
        }

        return Commands::all();
    }
}
