<?php

declare(strict_types=1);

namespace tests;

use tests\Support\ServerTestCase;

final class ConsoleAndHealthTest extends ServerTestCase
{
    public function test_health_is_alive_and_json(): void
    {
        $r = $this->request('GET', '/health');

        $this->assertSame(200, $r->status);
        $this->assertSame('ok', $r->json()['status'] ?? null);
    }

    public function test_ready_checks_the_database(): void
    {
        $r = $this->request('GET', '/ready');

        $this->assertSame(200, $r->status, $r->body);
        $this->assertSame('ok', $r->json()['status'] ?? null);
    }

    public function test_routes_are_not_ambiguous(): void
    {
        [$code, $out] = $this->console('route:check');

        $this->assertSame(0, $code, $out);
    }

    public function test_route_list_shows_the_guards(): void
    {
        [$code, $out] = $this->console('route:list');

        $this->assertSame(0, $code, $out);
        $this->assertMatchesRegularExpression('/POST\s+\|\s+\/logout\s+\|.*csrf/', $out);
        $this->assertMatchesRegularExpression('/GET\s+\|\s+\/start\s+\|.*\|\s+auth, credentials:App\\\\Models\\\\User::currentCredentialVersion, csrf\s+\|/', $out);
        $this->assertDoesNotMatchRegularExpression('/GET\s+\|\s+\/logout/', $out, 'logout must be POST');
    }

    public function test_console_output_is_clean_and_generators_are_available(): void
    {
        [$code, $out] = $this->console('list');

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('Bootstrapping', $out);
        $this->assertStringContainsString('make:migration', $out);
        $this->assertStringContainsString('make:controller', $out);
    }

    /** @return array{0: int, 1: string} */
    private function console(string $command): array
    {
        $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => 'engeen_test', 'DB_HOST' => '127.0.0.1', 'DB_USERNAME' => getenv('TEST_DB_USERNAME') ?: 'root', 'DB_PASSWORD' => getenv('TEST_DB_PASSWORD') ?: 'password'] + array_filter(getenv(), 'is_string');
        $p = proc_open([PHP_BINARY, 'bin/engeen', $command], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
        $out = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        return [proc_close($p), $out];
    }
}
