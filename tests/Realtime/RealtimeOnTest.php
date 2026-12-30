<?php

declare(strict_types=1);

namespace tests\Realtime;

use tests\Support\ServerTestCase;

/**
 * Websocket and tabmanager on, against engeen_test, with NO Centrifugo running (its API points
 * at a closed port): login, tickets, notifications, tabs and logout must all work, because the
 * app never waits for the websocket server. The browser half (a real Centrifugo, toasts, a
 * removed tab) is tests/e2e/realtime.spec.ts.
 */
final class RealtimeOnTest extends ServerTestCase
{
    private const TAB = '7f1c1b52-6a43-4c5e-9d7e-2b1a3c4d5e6f';

    protected static function serverEnvironment(): array
    {
        return [
            'WEBSOCKET_ENABLED' => 'true',
            'TABMANAGER_ENABLED' => 'true',
            'WEBSOCKET_URL' => 'ws://localhost:9/connection/websocket',
            // nothing listens on port 9 (discard): Centrifugo is "down"
            'WEBSOCKET_API_URL' => 'http://127.0.0.1:9',
            'WEBSOCKET_API_KEY' => str_repeat('a', 24),
            'WEBSOCKET_TICKET_KEY' => str_repeat('k', 40),
            'WEBSOCKET_PROXY_SECRET' => str_repeat('p', 24),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('DELETE FROM ws_outbox');
        $this->pdo()->exec('DELETE FROM ws_leases');
    }

    public function test_the_start_page_loads_the_realtime_client(): void
    {
        $session = $this->login();
        $start = $this->fetch('GET', '/start', session: $session);

        $this->assertSame(200, $start->status, $start->body);
        $html = $start->json()['echo'] ?? '';
        $this->assertStringContainsString('id="realtime_card"', $html);
        $this->assertStringContainsString('/assets/libraries/centrifuge-5.8.0/centrifuge.js', $html);
        $this->assertStringContainsString('/assets/js/exhaust-websocket/exhaust-websocket-tabmanager.js', $html);
        $this->assertStringContainsString('data-url="ws://localhost:9/connection/websocket"', $html);
        $this->assertStringNotContainsString(str_repeat('a', 24), $html, 'no secret reaches the page');
        $this->assertStringNotContainsString(str_repeat('p', 24), $html, 'no secret reaches the page');
        // the tabmanager client is in the shell every navigation renders first
        $this->assertStringContainsString('/assets/js/tabmanager/seba1rx_tabmanagerclient.js', $this->navigate('/start', $session)->body);
    }

    public function test_a_logged_in_session_gets_a_ticket_and_a_guest_does_not(): void
    {
        $session = $this->login();
        $ticket = $this->fetch('POST', '/websocket/ticket', ['tab' => self::TAB], $session);
        $this->assertSame(200, $ticket->status, $ticket->body);
        $this->assertNotSame('', $ticket->json()['ticket'] ?? '');

        $this->assertSame(419, $this->fetch('POST', '/websocket/ticket', ['tab' => self::TAB], $session, csrf: false)->status);
        $this->assertSame(401, $this->fetch('POST', '/websocket/ticket', ['tab' => self::TAB])->status);
    }

    public function test_a_notification_is_queued_and_the_request_does_not_wait_for_centrifugo(): void
    {
        $session = $this->login();
        $started = microtime(true);
        $r = $this->fetch('POST', '/realtime/notify', null, $session);

        $this->assertSame(200, $r->status, $r->body);
        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM ws_outbox')->fetchColumn(), 'kept for websocket:maintain');
        $this->assertSame(401, $this->fetch('POST', '/realtime/notify')->status, 'guests can not publish');
    }

    public function test_ready_stays_200_with_centrifugo_down(): void
    {
        $r = $this->request('GET', '/ready');
        $this->assertSame(200, $r->status, $r->body);
        $this->assertStringContainsString('websocket', $r->body);
    }

    public function test_the_latest_login_ends_the_session_of_another_browser(): void
    {
        $first = $this->login();
        $second = $this->login();

        $this->assertSame(200, $this->fetch('GET', '/profile', session: $second)->status);
        $this->assertSame(401, $this->fetch('GET', '/profile', session: $first)->status);
    }

    public function test_a_password_change_still_ends_older_sessions(): void
    {
        $session = $this->login();
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);
        $this->pdo()->exec("UPDATE users SET credential_version = credential_version + 1 WHERE email = 'alice@engeen.test'");
        try {
            $this->assertSame(401, $this->fetch('GET', '/profile', session: $session)->status);
            $this->assertSame(200, $this->fetch('GET', '/profile', session: $this->login())->status);
        } finally {
            $this->pdo()->exec("UPDATE users SET credential_version = 1 WHERE email = 'alice@engeen.test'");
        }
    }

    public function test_logout_works_with_centrifugo_down_and_ends_the_tickets(): void
    {
        $session = $this->login();
        $logout = $this->fetch('POST', '/logout', null, $session);
        $this->assertSame(200, $logout->status, $logout->body);
        $this->assertStringContainsString('Session terminated', $logout->body);

        $this->assertSame(401, $this->fetch('GET', '/profile', session: $session)->status);
        // the old cookie no longer names a session: refused (419 with the token of a new guest one)
        $this->assertContains($this->fetch('POST', '/websocket/ticket', ['tab' => self::TAB], $session)->status, [401, 419]);
    }

    public function test_tab_endpoints_run_on_the_app_session(): void
    {
        $session = $this->login();
        $headers = ['X-TabManager-TabId' => self::TAB];

        $this->assertFalse($this->request('GET', '/tabs/tab-status', $headers, null, $session)->json()['indexed']);
        $this->assertSame(200, $this->request('POST', '/tabs/new-tab', [], ['tab_id' => self::TAB], $session)->status);
        $this->assertTrue($this->request('GET', '/tabs/tab-status', $headers, null, $session)->json()['indexed']);
        $this->assertSame(200, $this->request('POST', '/tabs/heartbeat', $headers, null, $session)->status);

        // another session does not see it, and an id that is not a UUID v4 is ignored
        $this->assertFalse($this->request('GET', '/tabs/tab-status', $headers, null, $this->guestSession())->json()['indexed']);
        $this->request('POST', '/tabs/new-tab', [], ['tab_id' => 'not-a-uuid'], $session);
        $this->assertFalse($this->request('GET', '/tabs/tab-status', ['X-TabManager-TabId' => 'not-a-uuid'], null, $session)->json()['indexed']);

        // tabs.js tells an ended session from a cleaned-up tab
        $this->assertTrue($this->request('GET', '/tabs/tab-status', $headers, null, $session)->json()['authenticated']);
        $this->assertFalse($this->request('GET', '/tabs/tab-status', $headers, null, $this->guestSession())->json()['authenticated']);
    }

    public function test_tabmanager_own_endpoints_are_off_and_reach_the_app_router(): void
    {
        // bootstrap.php defines TABMANAGER_ENDPOINTS=false: tabmanager's autoload bootstrap does
        // not answer with its native session; the app's router does (404)
        $r = $this->request('GET', '/tabmanager/tab-status', ['X-TabManager-TabId' => self::TAB, 'X-Requested-With' => 'fetch']);
        $this->assertSame(404, $r->status, $r->body);
        $this->assertStringNotContainsString('"indexed"', $r->body);
        $this->assertStringNotContainsString('PHPSESSID', implode("\n", $r->headers));
    }

    public function test_the_centrifugo_proxy_needs_the_secret_and_opens_no_session(): void
    {
        $r = $this->request('POST', '/centrifugo/connect', [], ['data' => ['ticket' => 'x']]);
        $this->assertContains($r->status, [401, 403], $r->body);
        $this->assertSame([], $r->sessionCookies(), '/centrifugo/* is under request.api_prefixes');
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
