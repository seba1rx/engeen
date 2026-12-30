<?php

declare(strict_types=1);

namespace App\Support;

use Exhaust\Exceptions\UnauthorizedHttpException;
use Exhaust\Routing\Route;
use Exhaust\Scheduling\Schedule;
use Exhaust\Security\CredentialVersion;
use Exhaust\Tenancy\Tenant;
use ExhaustWebsocket\Exhaust\ConfigCommand;
use ExhaustWebsocket\Exhaust\CredentialVersionResolver;
use ExhaustWebsocket\Exhaust\MaintainCommand;
use ExhaustWebsocket\Exhaust\MetricsCommand;
use ExhaustWebsocket\Exhaust\Routes;
use ExhaustWebsocket\Exhaust\Services;
use ExhaustWebsocket\Exhaust\Session;
use ExhaustWebsocket\Exhaust\TableCommand;
use ExhaustWebsocket\Exhaust\Websocket;
use Illuminate\Database\Capsule\Manager as Capsule;
use Seba1rx\TabManager\Bridge\SessionAdminBridge;

/**
 * The optional real-time pieces in one place: seba1rx/exhaust-websocket (server push through
 * Centrifugo) and seba1rx/tabmanager (per-tab session data). Both are off by default
 * (config/config.php "websocket" and "tabmanager") and the app boots without either package
 * installed: nothing here touches a class of theirs unless its switch is on.
 *
 * With websocket on, the one-device rule of the package applies: the latest login of a user
 * ends the sessions of that user on other browsers.
 */
final class Realtime
{
    /**
     * The `credentials` middleware of the authenticated area (config/routes.php). With websocket
     * off it is the user's password version; on, it also checks the package's device lease.
     */
    public const CREDENTIALS = 'credentials:App\Support\Realtime::credentialVersion';

    /** Session key with the password version (users.credential_version) while websocket is on. */
    public const PASSWORD_VERSION_KEY = '_engeen_password_version';

    /**
     * @return bool whether config websocket.enabled is on
     */
    public static function websocketEnabled(): bool
    {
        return config('websocket.enabled', false) === true;
    }

    /**
     * @return bool whether config tabmanager.enabled is on
     */
    public static function tabmanagerEnabled(): bool
    {
        return config('tabmanager.enabled', false) === true;
    }

    /**
     * Boot step (bootstrap.php, after Eloquent): with websocket on, registers the package's
     * services, the `websocket` check of /ready (informative: 200 with Centrifugo down) and the
     * publication after the response. Does nothing when both switches are off.
     *
     * @return void the package is configured for this request
     * @throws RealtimeNotReady when a switch is on and what it needs is missing (the package,
     *         the database or a secret): a clear message at boot instead of a fatal error later
     */
    public static function boot(): void
    {
        if (self::tabmanagerEnabled() && !class_exists(SessionAdminBridge::class)) {
            throw new RealtimeNotReady('tabmanager.enabled is on but seba1rx/tabmanager is not installed: run `composer require seba1rx/tabmanager` or set TABMANAGER_ENABLED=false');
        }
        if (!self::websocketEnabled()) {
            return;
        }
        if (!class_exists(Websocket::class)) {
            throw new RealtimeNotReady('websocket.enabled is on but seba1rx/exhaust-websocket is not installed: run `composer require seba1rx/exhaust-websocket` or set WEBSOCKET_ENABLED=false');
        }
        if (!Database::isConfigured()) {
            throw new RealtimeNotReady('websocket.enabled needs a database (DB_* in .env): the package keeps its state in MySQL');
        }
        $missing = array_filter(
            ['WEBSOCKET_API_KEY' => 'api_key', 'WEBSOCKET_TICKET_KEY' => 'ticket_key', 'WEBSOCKET_PROXY_SECRET' => 'proxy_secret', 'WEBSOCKET_URL' => 'url'],
            static fn (string $key): bool => !is_string(config("websocket.{$key}")) || config("websocket.{$key}") === '',
        );
        if ($missing !== []) {
            throw new RealtimeNotReady('websocket.enabled is on but these are not set: ' . implode(', ', array_keys($missing)));
        }

        // the tenant must be known when the tab cleanup runs, inside activateSession(), so it
        // comes from the session through a resolver (never from the browser)
        $tenant = config('websocket.tenant');
        if (is_string($tenant) && $tenant !== '') {
            Tenant::resolveUsing(static fn (): ?string => AuthSession::isAuthenticated() ? $tenant : null);
        }

        try {
            $services = Services::create([
                'centrifugo_url' => (string) config('websocket.api_url'),
                'api_key' => (string) config('websocket.api_key'),
                'ticket_key' => (string) config('websocket.ticket_key'),
                'proxy_secret' => (string) config('websocket.proxy_secret'),
                'refresh_seconds' => max(1, (int) config('websocket.refresh_seconds', 60)),
                'table_prefix' => (string) config('websocket.table_prefix', 'ws_'),
            // the app's own connection, opened only when the package needs it (a forged ticket is
            // refused before any query): its outbox joins the app's transactions
            ], static fn (): \PDO => Capsule::connection()->getPdo());
        } catch (\InvalidArgumentException $e) {
            // a key too short, a bad table prefix: the package says which (never the value)
            throw new RealtimeNotReady('websocket configuration: ' . $e->getMessage(), 0, $e);
        }
        Websocket::use($services);
        Websocket::health();
        Websocket::flushAfterResponse();
    }

    /**
     * The tab handler for the session (bootstrap.php, before activateSession()), with the
     * websocket's presence and loss notice when websocket is on too.
     *
     * @return SessionAdminBridge|null null when tabmanager is off
     */
    public static function tabHandler(): ?SessionAdminBridge
    {
        if (!self::tabmanagerEnabled()) {
            return null;
        }
        $tabs = new SessionAdminBridge();
        if (self::websocketEnabled()) {
            Websocket::attachTabManager($tabs);
        }
        return $tabs;
    }

    /**
     * Routes of the switches that are on (config/routes.php): the package's /centrifugo/* and
     * /websocket/ticket, the demo notification, and the tabmanager endpoints on the app session
     * (tabmanager's own /tabmanager/* open another PHP session).
     *
     * @param Route $routes the app's route collection
     * @return void the routes are added
     */
    public static function routes(Route $routes): void
    {
        if (self::websocketEnabled()) {
            Routes::register($routes, ['csrf', self::CREDENTIALS]);
            $routes->post('/realtime/notify', [\App\Controllers\RealtimeController::class, 'notify'])
                ->name('realtime.notify')
                ->middleware(['auth', self::CREDENTIALS, 'csrf', 'ws.throttle:10,60,session'])
                ->noStore();
        }
        if (self::tabmanagerEnabled()) {
            // api(): fetch and sendBeacon calls without X-Requested-With or the CSRF header (the
            // session cookie is SameSite and every id is checked as a UUID v4)
            $routes->group(['prefix' => 'tabs', 'type' => 'api', 'no_store' => true], static function (Route $r): void {
                $r->post('/new-tab', [\App\Controllers\TabsController::class, 'newTab'])->name('tabs.new');
                $r->post('/heartbeat', [\App\Controllers\TabsController::class, 'heartbeat'])->name('tabs.heartbeat');
                $r->post('/tab-close', [\App\Controllers\TabsController::class, 'close'])->name('tabs.close');
                $r->get('/tab-status', [\App\Controllers\TabsController::class, 'status'])->name('tabs.status');
            });
        }
    }

    /**
     * Credential version resolver of the authenticated area (`credentials` middleware).
     *
     * Websocket off: the user's password version. On: the package's lease version (the latest
     * login wins), but only while the password version remembered at login is still current,
     * so a password change still ends every other session.
     *
     * @param int|string $id user id as stored in the session
     * @return int|null null ends the session (401)
     */
    public static function credentialVersion(int|string $id): ?int
    {
        $password = \App\Models\User::currentCredentialVersion($id);
        if (!self::websocketEnabled()) {
            return $password;
        }
        if ($password === null || ($_SESSION[self::PASSWORD_VERSION_KEY] ?? null) !== $password) {
            return null;
        }
        return (new CredentialVersionResolver())($id);
    }

    /**
     * Remembers the user's password version in the session (at login, or after the user's own
     * password change). Use it instead of CredentialVersion::remember(): with websocket on, the
     * package keeps its lease version under that key.
     *
     * @param int $passwordVersion users.credential_version
     * @return void the session keeps the version
     */
    public static function rememberCredentialVersion(int $passwordVersion): void
    {
        if (!self::websocketEnabled()) {
            CredentialVersion::remember($passwordVersion);
            return;
        }
        $manager = app()->sessionManager ?? null;
        if ($manager instanceof \Exhaust\Contracts\ReleasableSessionBlueprint && $manager->isReleased()) {
            $manager->write(static function () use ($passwordVersion): void {
                $_SESSION[self::PASSWORD_VERSION_KEY] = $passwordVersion;
            });
            return;
        }
        $_SESSION[self::PASSWORD_VERSION_KEY] = $passwordVersion;
    }

    /**
     * Right after the login (createUserSession()): takes the device lease of the user, which
     * ends that user's sessions on other browsers. Nothing when websocket is off.
     *
     * @return bool whether another device was replaced
     * @throws \Throwable when the lease can not be stored (database): the caller ends the session
     */
    public static function beginSession(): bool
    {
        if (!self::websocketEnabled()) {
            return false;
        }
        // one session = one device: the browser can not choose it
        return Session::begin(bin2hex(random_bytes(16)));
    }

    /**
     * Before the logout (terminate()): bumps the lease and closes the user's connections.
     * Nothing when websocket is off.
     *
     * @return void the connections of this session are cut
     */
    public static function endSession(): void
    {
        if (self::websocketEnabled()) {
            Session::end();
        }
    }

    /**
     * The user of the session as the package sees it.
     *
     * @return \ExhaustWebsocket\Identity
     * @throws UnauthorizedHttpException 401 without a logged-in user
     */
    public static function identity(): \ExhaustWebsocket\Identity
    {
        return Session::identity() ?? throw new UnauthorizedHttpException(null, 'Authentication required');
    }

    /**
     * Console commands of the package (config/console.php), only with websocket on.
     *
     * @return list<class-string>
     */
    public static function commands(): array
    {
        if (!self::websocketEnabled()) {
            return [];
        }
        return [MaintainCommand::class, TableCommand::class, ConfigCommand::class, MetricsCommand::class];
    }

    /**
     * Scheduled tasks of the package (config/console.php): websocket:maintain every minute.
     *
     * @param Schedule $schedule the app's schedule
     * @return void the task is added when websocket is on
     */
    public static function schedule(Schedule $schedule): void
    {
        if (self::websocketEnabled()) {
            Websocket::schedule($schedule);
        }
    }

    /**
     * What the templates need ({{ realtime() }} in Twig): only switches and the public URL,
     * never a secret.
     *
     * @return array{websocket: bool, tabmanager: bool, url: string}
     */
    public static function client(): array
    {
        return [
            'websocket' => self::websocketEnabled(),
            'tabmanager' => self::tabmanagerEnabled(),
            'url' => self::websocketEnabled() ? (string) config('websocket.url', '') : '',
        ];
    }
}
