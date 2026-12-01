<?php

declare(strict_types=1);

namespace tests\Security;

use tests\Support\ServerTestCase;

final class SessionCookieTest extends ServerTestCase
{
    public function test_guest_gets_exactly_one_session_cookie_with_httponly_and_samesite(): void
    {
        $this->assertHardenedSingleCookie($this->fetch('GET', '/')->sessionCookies());
        $this->assertHardenedSingleCookie($this->navigate('/')->sessionCookies());
    }

    public function test_login_sends_exactly_one_session_cookie(): void
    {
        $guest = $this->guestSession();

        $r = $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'correct horse'], $guest);

        $this->assertHardenedSingleCookie($r->sessionCookies());
    }

    public function test_requests_of_an_authenticated_session_send_one_hardened_cookie(): void
    {
        $session = $this->login();

        $this->assertHardenedSingleCookie($this->fetch('GET', '/profile', session: $session)->sessionCookies());
    }

    public function test_logout_sends_exactly_one_session_cookie(): void
    {
        $session = $this->login();

        $this->assertHardenedSingleCookie($this->fetch('POST', '/logout', session: $session)->sessionCookies());
    }

    public function test_a_session_id_the_server_never_issued_is_not_adopted(): void
    {
        // use_strict_mode: PHP must not accept an id chosen by the client (session fixation)
        $planted = bin2hex(random_bytes(16));

        $r = $this->fetch('GET', '/', session: $planted);

        $this->assertNotSame($planted, $r->sessionId());
    }

    private function assertHardenedSingleCookie(array $cookies, bool $secure = false): void
    {
        $this->assertCount(1, $cookies, 'exactly one session cookie expected, got: ' . implode(' | ', $cookies));
        $this->assertStringContainsStringIgnoringCase('HttpOnly', $cookies[0]);
        $this->assertMatchesRegularExpression('/SameSite=(Lax|Strict)/i', $cookies[0]);
        if ($secure) {
            $this->assertStringContainsStringIgnoringCase('Secure', $cookies[0]);
        }
    }
}
