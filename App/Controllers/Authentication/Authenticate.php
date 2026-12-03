<?php

declare(strict_types=1);

namespace App\Controllers\Authentication;

use App\Controllers\Controller;
use App\Models\User;
use Exhaust\Logging\Log;
use Exhaust\Response\Commands;
use Exhaust\Security\CredentialVersion;
use Exhaust\Security\LoginThrottle;
use Exhaust\Session\SessionReopenException;
use Seba1rx\SessionAdmin\Exceptions\SessionAdminException;

/**
 * DEMO login. It shows how the pieces fit (throttle, credential check, session
 * creation, credential version, dialogs); the credential logic is expected to
 * be replaced by the implementer. Keep: the attempt is counted BEFORE the
 * password check, createUserSession() in try/catch, one generic failure
 * message, secrets read unaltered with Request::rawString().
 */
final class Authenticate extends Controller
{
    private const WRONG_CREDENTIALS = 'Wrong credentials';

    public function verifyCredentials(array $credentials): mixed
    {
        $request = app()->request;

        // read the secrets as sent: the payload is type-cast ("123456" -> int, "TRUE" -> bool)
        $email = $request->rawString('userEmail');
        $password = $request->rawString('userPassword');

        if ($email === null || $password === null || $email === '' || $password === '') {
            return $this->fail();
        }

        // counted BEFORE the password check: concurrent guesses can not exceed the limit
        $throttle = self::throttle();
        $attempt = $throttle->attempt($email, $request->clientIp());
        if ($attempt === null) {
            $seconds = $throttle->retryAfter($email, $request->clientIp());
            Commands::header('Retry-After', (string) $seconds);
            return $this->dialog('error', 'Too many attempts', "Try again in {$seconds} seconds", 429);
        }

        $execution = User::checkCredentials($email, $password);

        if (!$execution['is_ok']) {
            return $this->dialog('error', 'Service unavailable', 'Please try again in a moment', 503);
        }

        if ($execution['data'] === false) {
            return $this->fail();   // the attempt stays counted
        }

        try {
            app()->sessionManager->createUserSession($execution['data']['id']);
            CredentialVersion::remember((int) $execution['data']['credential_version']);
        } catch (SessionAdminException | SessionReopenException $e) {
            Log::error('Login: could not create the user session: ' . $e->getMessage());
            try {
                app()->sessionManager->terminate();
            } catch (\Throwable) {
                // nothing else to do: the answer below does not authenticate
            }
            return $this->dialog('error', 'Could not log in', 'Please try again', 500);
        }

        $attempt->succeeded();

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

    /**
     * LOGIN_THROTTLE_ATTEMPTS failures per email + IP in 15 minutes, and
     * LOGIN_THROTTLE_PER_IP failures per IP across emails (credential stuffing).
     * Counters live in storage/cache (one host); several hosts need a shared store.
     */
    private static function throttle(): LoginThrottle
    {
        return new LoginThrottle(
            maxAttempts: (int) env('LOGIN_THROTTLE_ATTEMPTS', 5),
            decaySeconds: 900,
            maxPerIp: (int) env('LOGIN_THROTTLE_PER_IP', 50),
        );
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
