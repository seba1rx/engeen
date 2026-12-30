<?php

declare(strict_types=1);

namespace tests\Realtime;

use tests\Support\ServerTestCase;

/**
 * The optional real time is off by default and then the app does not depend on its packages:
 * no class of theirs is loaded, no route, script or command of theirs exists. Needs no database.
 */
final class RealtimeOffTest extends ServerTestCase
{
    protected static function usesDatabase(): bool
    {
        return false;
    }

    protected static function serverEnvironment(): array
    {
        return ['APP_ENV' => 'local', 'DB_DATABASE' => '', 'DB_USERNAME' => '', 'DB_PASSWORD' => '', 'WEBSOCKET_ENABLED' => '', 'TABMANAGER_ENABLED' => ''];
    }

    public function test_the_boot_loads_no_class_of_the_optional_packages(): void
    {
        $env = ['APP_ENV' => 'local', 'DB_DATABASE' => '', 'WEBSOCKET_ENABLED' => '', 'TABMANAGER_ENABLED' => ''] + array_filter(getenv(), 'is_string');
        $p = proc_open([PHP_BINARY, __DIR__ . '/realtime_off_probe.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $env);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($p), $out . $err);

        $result = json_decode(trim($out), true);
        $this->assertIsArray($result, $out . $err);
        $this->assertSame([], $result['loaded'], 'with both switches off the app must work without the packages');
        $this->assertSame([], $result['commands']);
    }

    public function test_no_realtime_route_answers(): void
    {
        $this->assertSame(404, $this->request('POST', '/websocket/ticket', ['X-Requested-With' => 'fetch'], ['tab' => 'abcdefgh'])->status);
        $this->assertSame(404, $this->request('POST', '/tabs/new-tab', ['X-Requested-With' => 'fetch'], ['tab_id' => '7f1c1b52-6a43-4c5e-9d7e-2b1a3c4d5e6f'])->status);
        $this->assertSame(404, $this->request('POST', '/centrifugo/connect', ['X-Requested-With' => 'fetch'], [])->status);
    }

    public function test_pages_carry_no_realtime_script(): void
    {
        foreach (['/', '/login'] as $path) {
            $body = $this->fetch('GET', $path)->body . $this->navigate($path)->body;
            $this->assertStringNotContainsString('tabmanager', $body, $path);
            $this->assertStringNotContainsString('centrifuge', $body, $path);
            $this->assertStringNotContainsString('realtime.js', $body, $path);
        }
    }
}
