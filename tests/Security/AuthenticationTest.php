<?php

declare(strict_types=1);

namespace tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use tests\Support\ServerTestCase;

final class AuthenticationTest extends ServerTestCase
{
    public function test_correct_login_authenticates(): void
    {
        $session = $this->login();

        $profile = $this->fetch('GET', '/profile', session: $session);
        $this->assertSame(200, $profile->status);
        $this->assertArrayHasKey('html', $profile->json(), 'the profile view is returned as html commands');
    }

    public function test_wrong_password_does_not_authenticate_nor_redirect(): void
    {
        $r = $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'nope']);

        $this->assertSame(401, $r->status);
        $this->assertStringNotContainsString('Logged in', $r->body);
        $this->assertStringNotContainsString('/start', $r->body);
        $this->assertSame([], $r->header('Location'));
        $this->assertNotSame(200, $this->fetch('GET', '/profile', session: $r->sessionId())->status);
        // the 401 of the login attempt is not a guard's: its dialog keeps the form (no route to /login)
        $dialog = $r->json()['dialog']['error'] ?? [];
        $this->assertSame('Wrong credentials', $dialog['title'] ?? null);
        $this->assertArrayNotHasKey('timer', $dialog);
        $this->assertArrayNotHasKey('buttons', $dialog);
    }

    public function test_unknown_user_gets_the_same_answer_as_a_wrong_password(): void
    {
        $wrong = $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'nope']);
        $unknown = $this->fetch('POST', '/login', ['userEmail' => 'ghost@engeen.test', 'userPassword' => 'nope']);

        $this->assertSame($wrong->status, $unknown->status);
        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertStringNotContainsString('Logged in', $unknown->body);
    }

    /** @return iterable<string, array{0: array|string}> */
    public static function malformedPayloads(): iterable
    {
        yield 'empty object' => [[]];
        yield 'missing password' => [['userEmail' => 'alice@engeen.test']];
        yield 'missing email' => [['userPassword' => 'correct horse']];
        yield 'password null' => [['userEmail' => 'alice@engeen.test', 'userPassword' => null]];
        yield 'password array' => [['userEmail' => 'alice@engeen.test', 'userPassword' => ['correct horse']]];
        yield 'email array' => [['userEmail' => ['alice@engeen.test'], 'userPassword' => 'correct horse']];
        yield 'password true' => [['userEmail' => 'alice@engeen.test', 'userPassword' => true]];
        yield 'password int' => [['userEmail' => 'num@engeen.test', 'userPassword' => 123456]];
        yield 'password float' => [['userEmail' => 'dec@engeen.test', 'userPassword' => 1.5]];
        yield 'empty strings' => [['userEmail' => '', 'userPassword' => '']];
        yield 'invalid json' => ['{"userEmail": "alice@engeen.test", "userPassword": '];
        yield 'plain text' => ['hello'];
    }

    #[DataProvider('malformedPayloads')]
    public function test_malformed_payload_does_not_authenticate(array|string $payload): void
    {
        $r = $this->fetch('POST', '/login', $payload);

        $this->assertGreaterThanOrEqual(400, $r->status);
        $this->assertLessThan(500, $r->status, 'malformed input must not be a server error');
        $this->assertStringNotContainsString('Logged in', $r->body);
        $this->assertSame([], $r->header('Location'));
        $this->assertNotSame(200, $this->fetch('GET', '/profile', session: $r->sessionId())->status);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function passwordsThatCastingWouldAlter(): iterable
    {
        yield '123456 would become int' => ['num@engeen.test', '123456'];
        yield '007 leading zeros' => ['zero@engeen.test', '007'];
        yield 'TRUE would become bool' => ['bool@engeen.test', 'TRUE'];
        yield '1.50 would become float 1.5' => ['dec@engeen.test', '1.50'];
    }

    #[DataProvider('passwordsThatCastingWouldAlter')]
    public function test_password_is_read_unaltered(string $email, string $password): void
    {
        $session = $this->login($email, $password);

        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);
    }

    public function test_altered_passwords_do_not_match(): void
    {
        foreach ([['dec@engeen.test', '1.5'], ['bool@engeen.test', 'true'], ['num@engeen.test', '123456.0']] as [$email, $password]) {
            $r = $this->fetch('POST', '/login', ['userEmail' => $email, 'userPassword' => $password]);
            $this->assertSame(401, $r->status, "{$email} / {$password}");
        }
    }

    public function test_guest_cookie_from_before_login_does_not_authenticate(): void
    {
        $guest = $this->guestSession();

        $authenticated = $this->login(session: $guest);

        $this->assertNotSame($guest, $authenticated, 'the session id must change at login');
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $authenticated)->status);
        $this->assertSame(401, $this->fetch('GET', '/profile', session: $guest)->status);
    }

    public function test_after_logout_no_earlier_cookie_authenticates(): void
    {
        $guest = $this->guestSession();
        $session = $this->login(session: $guest);
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);

        $logout = $this->fetch('POST', '/logout', session: $session);
        $this->assertSame(200, $logout->status);

        foreach ([$guest, $session, $logout->sessionId()] as $cookie) {
            if ($cookie === null) {
                continue;
            }
            $this->assertSame(401, $this->fetch('GET', '/profile', session: $cookie)->status, "cookie {$cookie} still authenticates");
        }
    }

    public function test_logout_is_not_available_by_get(): void
    {
        $session = $this->login();

        $r = $this->fetch('GET', '/logout', session: $session);

        $this->assertSame(405, $r->status);
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status, 'a GET must not end the session');
    }

    public function test_login_is_throttled_per_email_before_the_password_check(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(401, $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'bad' . $i])->status);
        }

        // blocked: not even the right password is checked
        $blocked = $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'correct horse']);

        $this->assertSame(429, $blocked->status);
        $this->assertNotEmpty($blocked->header('Retry-After'));
        $this->assertStringNotContainsString('Logged in', $blocked->body);
        $this->assertNotSame(200, $this->fetch('GET', '/profile', session: $blocked->sessionId())->status);

        // another account from the same IP is not blocked by alice's failures
        $this->login('num@engeen.test', '123456');
    }
}
