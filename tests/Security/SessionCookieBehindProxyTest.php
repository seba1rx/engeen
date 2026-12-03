<?php

declare(strict_types=1);

namespace tests\Security;

use tests\Support\ServerTestCase;

/**
 * Behind a load balancer that terminates TLS, PHP sees plain HTTP. The session cookie gets
 * Secure only when the balancer (TRUSTED_PROXIES) says the client used HTTPS.
 */
final class SessionCookieBehindProxyTest extends ServerTestCase
{
    protected static function serverEnvironment(): array
    {
        // the test client connects from 127.0.0.1: it plays the load balancer
        return ['TRUSTED_PROXIES' => '127.0.0.1'];
    }

    public function test_https_reported_by_a_trusted_proxy_makes_the_cookie_secure(): void
    {
        $cookies = $this->fetch('GET', '/', headers: ['X-Forwarded-Proto' => 'https'])->sessionCookies();

        $this->assertCount(1, $cookies, implode(' | ', $cookies));
        $this->assertStringContainsStringIgnoringCase('Secure', $cookies[0]);
        $this->assertMatchesRegularExpression('/SameSite=Lax/i', $cookies[0]);
    }

    public function test_plain_http_through_the_proxy_has_no_secure_flag(): void
    {
        $cookies = $this->fetch('GET', '/', headers: ['X-Forwarded-Proto' => 'http'])->sessionCookies();

        $this->assertCount(1, $cookies, implode(' | ', $cookies));
        $this->assertStringNotContainsStringIgnoringCase('Secure', $cookies[0]);
        $this->assertMatchesRegularExpression('/SameSite=Lax/i', $cookies[0]);
    }
}
