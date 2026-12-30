<?php

declare(strict_types=1);

namespace App\Controllers\Authentication;

use App\Controllers\Controller;
use App\Models\User;
use App\Support\Database;
use App\Support\Realtime;
use Exhaust\Logging\Log;
use Exhaust\Response\Commands;
use Exhaust\Security\Csrf;
use Exhaust\Security\LoginThrottle;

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

        // the skeleton runs without a database; the demo login needs one
        // (checked before the throttle: these attempts are not failures)
        if (!Database::isConfigured()) {
            return $this->dialog(
                'info',
                'Database not configured',
                'The demo login needs a database: set DB_* in .env and run php bin/engeen migrate.',
                503,
            );
        }

        // counted BEFORE the password check: concurrent guesses can not exceed the limit
        $throttle = self::throttle();
        $attempt = $throttle->attempt($email, $request->clientIp());
        if ($attempt === null) {
            $seconds = $throttle->retryAfter($email, $request->clientIp());
            Commands::header('Retry-After', (string) $seconds);
            return $this->dialog('error', 'Too many attempts', "Try again in {$seconds} seconds", 429);
        }

        try {
            $execution = User::checkCredentials($email, $password);
        } catch (\Throwable $e) {
            // DatabaseHandler throws when the server can not be reached
            Log::error('Login: database unavailable: ' . $e->getMessage());
            $execution = ['is_ok' => false, 'data' => false];
        }

        if (!$execution['is_ok']) {
            return $this->dialog('error', 'Service unavailable', 'The database is not reachable. Please try again in a moment.', 503);
        }

        if ($execution['data'] === false) {
            return $this->fail();   // the attempt stays counted
        }

        try {
            app()->sessionManager->createUserSession($execution['data']['id']);
            Realtime::rememberCredentialVersion((int) $execution['data']['credential_version']);
            // websocket on: takes the device lease (the latest login wins); off: nothing
            Realtime::beginSession();
            // a token seen while logged out must not work for the logged-in user; the start
            // page (a full load right after this answer) prints the new one
            Csrf::rotate();
        } catch (\Throwable $e) {
            // SessionAdminException, SessionReopenException, or the websocket lease (database)
            Log::error('Login: could not create the user session: ' . $e::class . ': ' . $e->getMessage());
            try {
                app()->sessionManager->terminate();
            } catch (\Throwable) {
                // nothing else to do: the answer below does not authenticate
            }
            return $this->dialog('error', 'Could not log in', 'Please try again', 500);
        }

        $attempt->succeeded();

        // the form stays on screen during the dialog: disable it, a second submit would carry
        // the token that was just rotated (419)
        Commands::script("
            document.querySelectorAll('#login_form input, #login_form button').forEach((el) => { el.disabled = true; });
        ");
        // a dialog command, not Swal.fire() in a script: engeen.js closes the dialog layer after
        // a response without one, so a scripted dialog vanished at once.
        // However it closes it goes to /start: the button runs its callback, and the timer callback
        // runs on any other close (the timer, Enter, Escape; SweetAlert2 driver of exhaust 1.4.0+)
        Commands::dialog('success', Commands::dialogBuilder(
            icon: 'success',
            title: 'Logged in!',
            btn_confirm: ['text' => 'Continue', 'callback' => "Engeen.route('/start')"],
            timer: ['time' => 1000, 'callback' => "Engeen.route('/start')"],
        ));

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
