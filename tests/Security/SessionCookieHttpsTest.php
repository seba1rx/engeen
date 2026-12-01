<?php

declare(strict_types=1);

namespace tests\Security;

use tests\Support\ServerTestCase;

/** The same app behind HTTPS (the server is told so through the environment). */
final class SessionCookieHttpsTest extends ServerTestCase
{
    protected static function serverEnvironment(): array
    {
        return ['TEST_HTTPS' => '1'];
    }

    public function test_session_cookie_is_secure_under_https(): void
    {
        foreach ([$this->fetch('GET', '/'), $this->fetch('POST', '/login', ['userEmail' => 'alice@engeen.test', 'userPassword' => 'correct horse'])] as $r) {
            $cookies = $r->sessionCookies();
            $this->assertCount(1, $cookies, implode(' | ', $cookies));
            $this->assertStringContainsStringIgnoringCase('Secure', $cookies[0]);
            $this->assertStringContainsStringIgnoringCase('HttpOnly', $cookies[0]);
            $this->assertMatchesRegularExpression('/SameSite=(Lax|Strict)/i', $cookies[0]);
        }
    }
}
