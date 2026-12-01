<?php

declare(strict_types=1);

namespace App\Controllers\Authentication;

use App\Controllers\Controller;
use App\Models\User;
use App\Support\RawInput;
use Exhaust\Logging\Log;
use Exhaust\Response\Commands;
use Seba1rx\SessionAdmin\Exceptions\SessionAdminException;
use Exhaust\Session\SessionReopenException;

/**
 * DEMO login. It shows how the pieces fit (route, throttle, session creation,
 * dialogs); the credential logic is expected to be replaced by the implementer.
 * Keep: createUserSession() in try/catch, one generic failure message, secrets
 * read unaltered through RawInput.
 */
final class Authenticate extends Controller
{
    private const WRONG_CREDENTIALS = 'Wrong credentials';

    public function verifyCredentials(array $credentials): mixed
    {
        // read the secrets from the raw body: the payload is type-cast
        // ("123456" -> int, "TRUE" -> bool), which would alter the password
        $email = RawInput::string(app()->request, 'userEmail');
        $password = RawInput::string(app()->request, 'userPassword');

        if ($email === null || $password === null || $email === '' || $password === '') {
            return $this->fail();
        }

        $execution = User::checkCredentials($email, $password);

        if (!$execution['is_ok']) {
            return $this->dialog('error', 'Service unavailable', 'Please try again in a moment', 503);
        }

        if ($execution['data'] === false) {
            return $this->fail();
        }

        try {
            app()->sessionManager->createUserSession($execution['data']['id']);
        } catch (SessionAdminException | SessionReopenException $e) {
            Log::error('Login: could not create the user session: ' . $e->getMessage());
            try {
                app()->sessionManager->terminate();
            } catch (\Throwable) {
                // nothing else to do: the answer below does not authenticate
            }
            return $this->dialog('error', 'Could not log in', 'Please try again', 500);
        }

        Commands::script("
            Swal.fire({
                title: 'Logged in!',
                icon: 'success',
                showConfirmButton: false,
                timer: 1000,
                timerProgressBar: true
            }).then(() => { Engeen.route('/start'); });
        ");

        return Commands::all();
    }

    /** Same answer for every failure, so it does not reveal which emails exist. */
    private function fail(): mixed
    {
        return $this->dialog('error', self::WRONG_CREDENTIALS, 'Check your email and password', 401);
    }

    private function dialog(string $icon, string $title, string $text, int $status): mixed
    {
        Commands::dialog(type: $icon, options: Commands::dialogBuilder(icon: $icon, title: $title, text: $text));

        return Commands::toResponse($status);
    }
}
