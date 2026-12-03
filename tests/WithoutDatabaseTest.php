<?php

declare(strict_types=1);

namespace tests;

use tests\Support\ServerTestCase;

/**
 * The skeleton works out of the box: no .env, no MySQL. Pages that do not read
 * data answer normally; the demo login explains what it needs instead of failing.
 * Needs no database, so it runs (and must pass) even when MySQL is down.
 */
final class WithoutDatabaseTest extends ServerTestCase
{
    protected static function usesDatabase(): bool
    {
        return false;
    }

    protected static function serverEnvironment(): array
    {
        // empty values win over a developer's .env (the repository is immutable)
        return ['APP_ENV' => 'local', 'DB_DATABASE' => '', 'DB_USERNAME' => '', 'DB_PASSWORD' => ''];
    }

    public function test_the_shell_and_public_pages_answer(): void
    {
        $shell = $this->navigate('/');
        $this->assertSame(200, $shell->status, $shell->body);
        $this->assertStringContainsString('csrf-token', $shell->body);
        $this->assertStringNotContainsString('could not boot', $shell->body);

        foreach (['/', '/login', '/documentation'] as $path) {
            $this->assertSame(200, $this->navigate($path)->status, "navigate {$path}");
            $this->assertSame(200, $this->fetch('GET', $path)->status, "fetch {$path}");
        }
    }

    public function test_health_and_readiness_answer(): void
    {
        $this->assertSame(200, $this->request('GET', '/health')->status);
        $this->assertSame(200, $this->request('GET', '/ready')->status, 'no database configured means nothing to check');
    }

    public function test_login_explains_that_it_needs_a_database(): void
    {
        $r = $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'correct horse']);

        $this->assertSame(503, $r->status, $r->body);
        $this->assertStringContainsString('Database not configured', $r->body);
        $this->assertStringNotContainsString('Logged in', $r->body);
        $this->assertSame(401, $this->fetch('GET', '/profile', session: $r->sessionId())->status);
    }

    public function test_login_without_a_valid_csrf_token_answers_419(): void
    {
        $guest = $this->guestSession();
        $credentials = ['userEmail' => 'alice@engeen.test', 'userPassword' => 'correct horse'];

        $none = $this->fetch('POST', '/login', $credentials, session: $guest, csrf: false);
        $this->assertSame(419, $none->status, $none->body);
        $this->assertStringNotContainsString('Database not configured', $none->body, 'the controller must not run');

        $foreign = $this->fetch('POST', '/login', $credentials, session: $guest, headers: ['X-CSRF-Token' => $this->csrfToken($this->guestSession())]);
        $this->assertSame(419, $foreign->status, 'the token of another session is refused');
    }

    public function test_a_guest_keeps_its_csrf_token_across_requests(): void
    {
        $guest = $this->guestSession();
        $this->assertSame($this->csrfToken($guest), $this->csrfToken($guest));
    }

    public function test_repeated_attempts_are_not_throttled_failures(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->assertSame(503, $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'x' . $i])->status);
        }
    }

    public function test_protected_and_unknown_routes_keep_their_answers(): void
    {
        $this->assertSame(401, $this->fetch('GET', '/start')->status);
        $this->assertSame(404, $this->fetch('GET', '/nope')->status);
    }
}
