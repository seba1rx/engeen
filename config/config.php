<?php
$websocketEnabled = (bool) env("WEBSOCKET_ENABLED", false);

$dbconf = [
    "driver" => "mysql",
    "database" => env("DB_DATABASE"),
    "charset" => "utf8mb4",
    "collation" => env("DB_COLLATION", "utf8mb4_0900_ai_ci"),
    "port" => env("DB_PORT", "3306"),
    "host" => env("DB_HOST", "127.0.0.1"),
    "user" => env("DB_USERNAME"),
    "password" => env("DB_PASSWORD"),
    // time zone of the database session ("-04:00", "America/Santiago"); null keeps the server's
    "timezone" => env("DB_TIMEZONE") ?: null,
];

return [
    "debug" => [
        /**
         * Enables console.log output of request/response data in the frontend JS client.
         * @see public/assets/js/engeen.js
         */
        "frontend" => false,
        /**
         * Includes backend execution metadata in the response object.
         */
        "backend" => false,
        /**
         * Appends executed DB queries to the response when enabled.
         */
        "database" => false,
    ],
    "exception" => [
        "show_detail" => false,
        "show_trace" => true,
        // Error dialog of async requests. Placeholders: {status}, {reason}, {message}.
        // text null = the message, or a generic text for hidden server errors.
        "dialog" => [
            "title" => "{reason}",
            "text" => null,
        ],
    ],
    "routing" => [
        // null follows debug.backend. Run `php bin/engeen route:check` in CI.
        "check_ambiguity" => null,
        // Invokable controller for async requests to unknown paths (answered with 404).
        "not_found_controller" => App\Controllers\NotFound::class,
    ],
    "session" => [
        'sessionLifetime' => 1800,
        // Session cookie. secure: null = Secure when the request is HTTPS or comes through a
        // proxy of request.trusted_proxies with X-Forwarded-Proto: https; true/false force it.
        // sameSite: 'Lax', 'Strict' or 'None' ('None' is sent only with Secure).
        'secure' => null,
        'sameSite' => 'Lax',
        // Mode of routes that do not set one: 'write' or 'readonly'. Keep 'write'
        // unless every route is audited; never readonly on login, logout or password change.
        'default_mode' => 'write',
    ],
    "request" => [
        // Global CSRF check of every non-GET SPA request, POST /login included (419 on
        // mismatch). engeen.js sends the token of the csrf-token meta tag. Needs
        // sessionadmin >= 3.0.4 (guest sessions keep their token). api and raw routes are
        // not checked: their clients authenticate otherwise. Keep it on.
        "csrf" => true,
        // Your reverse proxies / load balancers (IPs or CIDR). Only behind them is
        // X-Forwarded-For trusted to find the client IP (throttles, logs).
        // Example: env("TRUSTED_PROXIES") as "10.0.0.0/8,172.16.0.0/12".
        "trusted_proxies" => array_values(array_filter(array_map("trim", explode(",", (string) env("TRUSTED_PROXIES", ""))))),
        // Path prefixes that are a public API (API_PREFIXES="/api/", comma separated): no PHP
        // session there and every error, 404/405 included, is JSON. `auth` and `credentials`
        // need a session, so protect those routes with `token` or your own middleware.
        // With websocket on, "centrifugo" is added: /centrifugo/* is called by Centrifugo without
        // a cookie, and a forged connect must not create a session file.
        "api_prefixes" => array_values(array_unique(array_merge(
            array_filter(array_map("trim", explode(",", (string) env("API_PREFIXES", "")))),
            $websocketEnabled ? ["centrifugo"] : [],
        ))),
        /**
         * Paths the app ignores so the web server handles them directly
         * (e.g. static assets like js, css, images).
         */
        "ignore" => [
            "assets"
        ],
        // Fields that are text even when they look like a number or a boolean ("007",
        // "1.10"): the payload keeps the string as sent, at any depth. Names or "prefix*".
        "text_fields" => [],
        // 1.0 compatibility (JSON null -> ''), removed in exhaust 2.0. Leave false.
        "legacy_null_as_empty_string" => false,
    ],
    "maintenance" => [
        // seconds for Retry-After on the maintenance/construction 503, null to omit
        "retry_after" => null,
    ],
    "access" => [
        "validate_remote_request_address" => false,
        "allowed_remote_request_addresses" => [
            "0.0.0.0",
        ],
    ],
    // Optional real time (seba1rx/exhaust-websocket + Centrifugo): server push to the browser.
    // Off by default; the app works the same without it. Turning it on needs the package, a
    // database and Centrifugo: see /documentation (Real time) and the llms.txt recipe.
    // Secrets come from .env / the environment, never from this file.
    "websocket" => [
        "enabled" => $websocketEnabled,
        // what the browser connects to: ws(s)://host[:port]/connection/websocket
        "url" => env("WEBSOCKET_URL", ""),
        // Centrifugo's internal API (loopback only, never published)
        "api_url" => env("WEBSOCKET_API_URL", "http://127.0.0.1:8444"),
        "api_key" => env("WEBSOCKET_API_KEY"),
        // signs the single-use connection tickets (at least 32 bytes)
        "ticket_key" => env("WEBSOCKET_TICKET_KEY"),
        // Centrifugo sends it on every call to /centrifugo/* (at least 16 characters)
        "proxy_secret" => env("WEBSOCKET_PROXY_SECRET"),
        // how often Centrifugo renews each connection against PHP, in seconds
        "refresh_seconds" => (int) env("WEBSOCKET_REFRESH_SECONDS", 60),
        // must match `php bin/engeen websocket:table --prefix=`
        "table_prefix" => "ws_",
        // tenant of the logged-in user for the package's channels. A one-company app keeps a
        // fixed name; with tenancy (llms.txt recipe 11) set null: your Tenant resolver decides.
        "tenant" => "app",
    ],
    // Optional per-tab session data (seba1rx/tabmanager). Off by default. With websocket on too,
    // the cleanup asks the websocket which tabs are alive, and a removed tab is told at once.
    "tabmanager" => [
        "enabled" => (bool) env("TABMANAGER_ENABLED", false),
        // seconds an inactive tab keeps its data before the cleanup removes it (0 = never)
        "cleanup_seconds" => (int) env("TABMANAGER_CLEANUP_SECONDS", 1800),
    ],
    "jwt" => [
        "uses_token" => false,
        "token_type" => "bearer",
        "token_hash" => null,
    ],
    "template_engine" => [
        /**
         * Supported engines: piston | twig | smarty | blade | plates
         */
        "use" => "twig",
        "configuration" => [
            "pathToTemplates" => "/resources/templates/",
            "pathToFrameworkTemplates" => "/resources/engeen_templates/",
            "pathToCompilation" => "/storage/templates_compile/",
            "pathToCache" => "/storage/templates_cache/",
            "options" => [
                "debug" => false,
                "strict_variables" => true,
            ],
            "shouldMinifyOutput" => false,
        ],
        "default" => [
            "main" => "/landing/landing.html.twig"
        ],
    ],
    "DB" => [
        // credentials come from .env / the environment, never from this file
        "use" => \Exhaust\Config\Env::isProduction() ? "production" : "development",
        "environment" => [
            "development" => $dbconf,
            "production" => $dbconf,
        ],
    ],
    "mailing" => [
        "use_mailing" => false,
        "default_account" => "default",
        "accounts" => [
            "default" => [
                "account" => "demo@example.com",
                "alias" => "Engeen App",
                "password" => env("MAIL_PASSWORD", ""),
            ],
        ],
    ],
    "website" => [
        "app_url" => "dev.engeen.local",
        "app_info" => [
            "language" => "es",
            "title" => "Engeen",
            "app_name" => "Engeen Framework",
            "app_description" => "PHP framework",
            "tag_icon" => "img/favicon.ico",
            "copyright_year" => "2025",
            "copyright_text" => "Sebastian Basilio",
        ],
    ],
    "constants" => [
        // "MY_STRING_CONSTANT" => "some value",
        // "MY_BOOL_CONSTANT" => TRUE,
        // "MY_INT_CONSTANT" => 123,
    ],
    // API-only mode: no template engine, every route behaves like ->api()
    "headless" => false,
    // Built-in liveness (/health) and readiness (/ready) endpoints
    "health" => [
        "enabled" => true,
        "live_path" => "/health",
        "ready_path" => "/ready",
    ],
];
