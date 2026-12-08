<?php

declare(strict_types=1);

namespace tests;

use tests\Support\ServerTestCase;

/** API_PREFIXES: paths without a session whose errors are JSON. Needs no database. */
final class ApiPrefixTest extends ServerTestCase
{
    protected static function usesDatabase(): bool
    {
        return false;
    }

    protected static function serverEnvironment(): array
    {
        return ['APP_ENV' => 'local', 'DB_DATABASE' => '', 'DB_USERNAME' => '', 'DB_PASSWORD' => '', 'API_PREFIXES' => '/api/'];
    }

    public function test_an_api_path_gets_json_and_no_session_cookie(): void
    {
        foreach ([$this->navigate('/api/nothing'), $this->fetch('GET', '/api/v1/nothing'), $this->request('POST', '/api/nothing')] as $response) {
            $this->assertSame(404, $response->status, $response->body);
            $this->assertSame(404, json_decode($response->body, true)['code'] ?? null, $response->body);
            $this->assertNull($response->sessionId(), 'an API client gets no session cookie');
        }
    }

    public function test_the_rest_of_the_app_keeps_its_session(): void
    {
        $shell = $this->navigate('/');

        $this->assertSame(200, $shell->status);
        $this->assertNotNull($shell->sessionId());
    }
}
