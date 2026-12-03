<?php

declare(strict_types=1);

namespace tests\Security;

use tests\Support\ServerTestCase;

/** Pieces adopted from exhaust 1.3: CSRF, credential version, no-store, headers, Password. */
final class HardeningTest extends ServerTestCase
{
    public function test_post_with_a_token_of_another_session_is_refused(): void
    {
        $mine = $this->login();
        $other = $this->login('num@engeen.test', '123456');

        $r = $this->fetch('POST', '/logout', session: $mine, headers: ['X-CSRF-Token' => $this->csrfToken($other)]);

        $this->assertSame(419, $r->status);
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $mine)->status);
    }

    public function test_login_is_not_reachable_cross_site_without_the_spa_header(): void
    {
        // what a cross-site <form method=post> can send: no X-Requested-With, no token
        $r = $this->request('POST', '/login', ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'], 'userEmail=alice%40engeen.test&userPassword=correct+horse');

        $this->assertStringNotContainsString('Logged in', $r->body);
        $this->assertNotSame(200, $this->fetch('GET', '/profile', session: $r->sessionId())->status);
    }

    public function test_logout_without_csrf_token_does_not_end_the_session(): void
    {
        $session = $this->login();

        $this->assertSame(419, $this->fetch('POST', '/logout', session: $session, csrf: false)->status);
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);
    }

    public function test_csrf_token_is_stable_for_an_authenticated_session(): void
    {
        $session = $this->login();

        $this->assertSame($this->csrfToken($session), $this->csrfToken($session));
    }

    public function test_password_change_ends_sessions_opened_before_it(): void
    {
        $session = $this->login();
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);

        $this->pdo()->exec("UPDATE users SET credential_version = credential_version + 1 WHERE email = 'alice@engeen.test'");

        try {
            $r = $this->fetch('GET', '/profile', session: $session);
            $this->assertSame(401, $r->status);
            // the dialog explains it and every way of closing it goes to /login
            $this->assertStringContainsString('credentials changed', $r->json()['dialog']['error']['text'] ?? '');
            $this->assertSame("Engeen.route('/login')", $r->json()['dialog']['error']['timer']['callback'] ?? null);
            $this->assertSame(401, $this->fetch('GET', '/profile', session: $session)->status, 'the outdated session must be terminated');
            // a new login works with the new version
            $this->assertSame(200, $this->fetch('GET', '/profile', session: $this->login())->status);
        } finally {
            $this->pdo()->exec("UPDATE users SET credential_version = 1 WHERE email = 'alice@engeen.test'");
        }
    }

    public function test_authenticated_answers_are_not_cached(): void
    {
        $session = $this->login();

        foreach (['/start', '/profile'] as $path) {
            $cache = implode(',', $this->fetch('GET', $path, session: $session)->header('Cache-Control'));
            $this->assertStringContainsString('no-store', $cache, $path);
        }
        // the 401 of the protected area is not cached either
        $this->assertStringContainsString('no-store', implode(',', $this->fetch('GET', '/profile')->header('Cache-Control')));
    }

    public function test_security_headers_on_pages_and_errors(): void
    {
        foreach ([$this->navigate('/'), $this->fetch('GET', '/nope'), $this->fetch('GET', '/profile')] as $r) {
            $this->assertSame(['nosniff'], $r->header('X-Content-Type-Options'));
            $this->assertSame(['SAMEORIGIN'], $r->header('X-Frame-Options'));
            $this->assertNotEmpty($r->header('Referrer-Policy'));
        }
    }

    public function test_password_over_72_bytes_never_matches_by_prefix(): void
    {
        $long = str_repeat('a', 72);
        $this->pdo()->prepare("INSERT INTO users (email, password) VALUES ('long@engeen.test', ?)")
            ->execute([password_hash($long, PASSWORD_BCRYPT)]);

        try {
            // bcrypt alone would accept this: same first 72 bytes
            $r = $this->fetch('POST', '/login', ['userEmail' => 'long@engeen.test', 'userPassword' => $long . 'anything']);
            $this->assertSame(401, $r->status);
            $this->login('long@engeen.test', $long);
        } finally {
            $this->pdo()->exec("DELETE FROM users WHERE email = 'long@engeen.test'");
        }
    }

    private function pdo(): \PDO
    {
        return new \PDO(
            'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';dbname=engeen_test',
            getenv('TEST_DB_USERNAME') ?: 'root',
            getenv('TEST_DB_PASSWORD') ?: 'password',
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }
}
