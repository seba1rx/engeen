<?php

declare(strict_types=1);

namespace tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Runs the real app behind `php -S` and talks to it with curl, so sessions,
 * cookies and redirects behave like in a browser. The database is
 * `engeen_test` (created on the MySQL of TEST_DB_*), never the app's own.
 *
 * TEST_APP_ROOT points the server at another checkout (used to run the
 * security tests against the pre-fix code).
 */
abstract class ServerTestCase extends TestCase
{
    protected const SESSION_COOKIE = 'SESSION';

    private static mixed $process = null;
    private static int $port = 0;
    private static string $logFile = '';
    private static string $appRoot = '';

    public static function setUpBeforeClass(): void
    {
        $repo = dirname(__DIR__, 2);
        self::$appRoot = getenv('TEST_APP_ROOT') ?: $repo;

        $env = static::serverEnvironment() + self::testEnvironment();
        if (static::usesDatabase()) {
            self::prepareDatabase($repo, $env);
        }

        self::$port = self::freePort();
        self::$logFile = sys_get_temp_dir() . '/engeen-test-server-' . self::$port . '.log';
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', self::$appRoot . '/public', $repo . '/tests/Support/router.php'];
        self::$process = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', self::$logFile, 'a'], 2 => ['file', self::$logFile, 'a']], $pipes, self::$appRoot, $env);

        for ($i = 0; $i < 50; $i++) {
            $sock = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.2);
            if ($sock) {
                fclose($sock);
                return;
            }
            usleep(100000);
        }
        self::fail('The test server did not start, see ' . self::$logFile);
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
        self::$process = null;
    }

    protected function setUp(): void
    {
        // login throttling counters live here: every test starts with a clean slate
        $this->clearThrottle();
    }

    protected function clearThrottle(): void
    {
        foreach ([self::$appRoot, dirname(__DIR__, 2)] as $root) {
            foreach (glob($root . '/storage/cache/*') ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|string|null $json array sent as JSON, string sent as is
     */
    protected function request(string $method, string $path, array $headers = [], array|string|null $json = null, ?string $session = null): Response
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        $body = null;
        if ($json !== null && $json !== '') {
            $body = is_string($json) ? $json : json_encode($json);
            $lines[] = 'Content-Type: application/json';
        }
        if ($session !== null) {
            $lines[] = 'Cookie: ' . self::SESSION_COOKIE . '=' . $session;
        }

        $responseHeaders = [];
        $ch = curl_init('http://127.0.0.1:' . self::$port . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $responseHeaders[] = rtrim($line);
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $out = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return new Response($status, $responseHeaders, $out === false ? '' : $out);
    }

    /**
     * SPA request, as engeen.js sends it: non-GET requests carry the session's
     * CSRF token (read from the shell's meta tag), unless $csrf is false.
     * Without a session it first opens a guest one, as a browser would.
     */
    protected function fetch(string $method, string $path, array|string|null $json = null, ?string $session = null, array $headers = [], bool $csrf = true): Response
    {
        if ($csrf && !in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) && !isset($headers['X-CSRF-Token'])) {
            $session ??= $this->guestSession();
            $headers['X-CSRF-Token'] = $this->csrfToken($session);
        }
        return $this->request($method, $path, $headers + ['X-Requested-With' => 'fetch'], $json, $session);
    }

    /** the CSRF token of a session, read from the meta tag of the shell */
    protected function csrfToken(string $session): string
    {
        $page = $this->navigate('/', $session);
        $this->assertMatchesRegularExpression('/<meta name="csrf-token" content="([^"]+)"/', $page->body, 'the shell must print the CSRF meta tag');
        preg_match('/<meta name="csrf-token" content="([^"]+)"/', $page->body, $m);
        return html_entity_decode($m[1]);
    }

    /** browser navigation */
    protected function navigate(string $path, ?string $session = null): Response
    {
        return $this->request('GET', $path, ['Accept' => 'text/html,application/xhtml+xml'], null, $session);
    }

    /** logs in and returns the id of the authenticated session */
    protected function login(string $email = 'alice@engeen.test', string $password = 'correct horse', ?string $session = null): string
    {
        $response = $this->fetch('POST', '/login', ['userEmail' => $email, 'userPassword' => $password], $session);
        $this->assertSame(200, $response->status, 'login failed: ' . $response->body);
        $id = $response->sessionId();
        $this->assertNotNull($id, 'login did not send a session cookie');
        return $id;
    }

    /** a guest session id, as a browser would get it on its first visit */
    protected function guestSession(): string
    {
        $id = $this->navigate('/')->sessionId();
        $this->assertNotNull($id);
        return $id;
    }

    /** Extra environment of the server of a test class (e.g. HTTPS=on). @return array<string, string> */
    protected static function serverEnvironment(): array
    {
        return [];
    }

    /** false for classes that test the app without a database (no MySQL needed) */
    protected static function usesDatabase(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    protected static function testEnvironment(): array
    {
        $env = array_filter(getenv(), 'is_string');
        return [
            'APP_ENV' => 'testing',
            'DB_HOST' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
            'DB_PORT' => getenv('TEST_DB_PORT') ?: '3306',
            'DB_DATABASE' => 'engeen_test',
            'DB_USERNAME' => getenv('TEST_DB_USERNAME') ?: 'root',
            'DB_PASSWORD' => getenv('TEST_DB_PASSWORD') ?: 'password',
            'LOGIN_THROTTLE_ATTEMPTS' => '5',
            'LOGIN_THROTTLE_PER_IP' => '50',
        ] + $env;
    }

    private static function prepareDatabase(string $repo, array $env): void
    {
        $cmd = [PHP_BINARY, $repo . '/tests/Support/prepare_db.php'];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repo, $env);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($p);
        if ($code !== 0 || !str_contains($out, 'ok')) {
            self::fail("Could not prepare engeen_test (is MySQL up? TEST_DB_* set?): {$out}");
        }
    }

    private static function freePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
