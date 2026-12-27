<?php

declare(strict_types=1);

namespace tests;

use tests\Support\ServerTestCase;

/** The models of the skeleton against the tables of its own migrations. */
final class ModelsTest extends ServerTestCase
{
    public function test_a_person_can_be_saved_with_timestamps(): void
    {
        $env = static::testEnvironment();
        $p = proc_open([PHP_BINARY, __DIR__ . '/Support/create_person.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($p);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('1965-03-04', $out);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/m', $out);
    }
}
