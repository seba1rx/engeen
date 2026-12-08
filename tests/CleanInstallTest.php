<?php

declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * `composer create-project` of the committed files (a local copy, in a temp
 * folder) must produce an app that boots: .env created from .env.example,
 * routes valid, front controller answering. Needs composer and network
 * access to Packagist; skipped otherwise (SKIP_CLEAN_INSTALL=1 to skip).
 */
#[Group('slow')]
final class CleanInstallTest extends TestCase
{
    private string $tmp = '';
    /** @var resource|null */
    private $server = null;

    protected function setUp(): void
    {
        if (getenv('SKIP_CLEAN_INSTALL')) {
            $this->markTestSkipped('SKIP_CLEAN_INSTALL is set');
        }
        exec('composer --version 2>&1', $out, $code);
        if ($code !== 0) {
            $this->markTestSkipped('composer is not available');
        }
        $this->tmp = sys_get_temp_dir() . '/engeen-clean-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/source', 0775, true);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        if ($this->tmp !== '') {
            exec('rm -rf ' . escapeshellarg($this->tmp));
        }
    }

    public function test_create_project_from_a_local_copy_boots(): void
    {
        $repo = dirname(__DIR__);

        // only what git tracks: a real install has no vendor/, no composer.lock, no local files
        exec('cd ' . escapeshellarg($repo) . ' && git ls-files -z | xargs -0 -I{} cp --parents {} ' . escapeshellarg($this->tmp . '/source') . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        $this->assertFileDoesNotExist($this->tmp . '/source/composer.lock');

        $repository = json_encode(['type' => 'path', 'url' => $this->tmp . '/source', 'options' => ['symlink' => false]]);
        $cmd = sprintf(
            'cd %s && composer create-project seba1rx/engeen app --stability=dev --no-interaction --no-progress --repository=%s 2>&1',
            escapeshellarg($this->tmp),
            escapeshellarg($repository)
        );
        exec($cmd, $out, $code);
        $log = implode("\n", $out);
        if ($code !== 0 && preg_match('/curl error|Could not resolve|Failed to download|timed out/i', $log)) {
            $this->markTestSkipped('Packagist is not reachable: ' . substr($log, -300));
        }
        $this->assertSame(0, $code, $log);

        $app = $this->tmp . '/app';
        $this->assertFileExists($app . '/.env', 'post-create-project-cmd must create .env');
        $this->assertFileExists($app . '/vendor/autoload.php');

        // the stable constraints resolved to stable releases
        $lock = json_decode((string) file_get_contents($app . '/composer.lock'), true);
        $versions = array_column($lock['packages'], 'version', 'name');
        $this->assertMatchesRegularExpression('/^v?1\.(5\.[1-9]|[6-9]|[1-9][0-9])/', $versions['seba1rx/exhaust'] ?? '');
        $this->assertMatchesRegularExpression('/^v?3\.0\.[3-9]|^v?3\.[1-9]/', $versions['seba1rx/sessionadmin'] ?? '');

        exec('cd ' . escapeshellarg($app) . ' && php bin/engeen route:check 2>&1', $out2, $code);
        $this->assertSame(0, $code, implode("\n", $out2));

        $port = $this->freePort();
        $this->server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $app . '/public', $repo . '/tests/Support/router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $app
        );
        $this->waitFor($port);

        foreach (['/', '/health', '/login'] as $path) {
            $r = @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => ['ignore_errors' => true, 'header' => "X-Requested-With: fetch\r\n"]]));
            $this->assertNotFalse($r, "{$path} gave no answer");
            $this->assertStringContainsString('200', $http_response_header[0], "{$path}: " . $http_response_header[0]);
        }
    }

    private function freePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        return (int) substr($name, strrpos($name, ':') + 1);
    }

    private function waitFor(int $port): void
    {
        for ($i = 0; $i < 50; $i++) {
            if ($s = @fsockopen('127.0.0.1', $port, $e, $m, 0.2)) {
                fclose($s);
                return;
            }
            usleep(100000);
        }
        $this->fail('server did not start');
    }
}
