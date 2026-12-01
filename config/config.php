<?php
$dbconf = [
    "driver" => "mysql",
    "database" => env("DB_DATABASE"),
    "charset" => "utf8mb4",
    "collation" => env("DB_COLLATION", "utf8mb4_0900_ai_ci"),
    "port" => env("DB_PORT", "3306"),
    "host" => env("DB_HOST", "127.0.0.1"),
    "user" => env("DB_USERNAME"),
    "password" => env("DB_PASSWORD"),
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
    ],
    "session" => [
        'sessionLifetime' => 1800,
    ],
    "request" => [
        /**
         * Paths the app ignores so the web server handles them directly
         * (e.g. static assets like js, css, images).
         */
        "ignore" => [
            "assets"
        ],
    ],
    "access" => [
        "validate_remote_request_address" => false,
        "allowed_remote_request_addresses" => [
            "0.0.0.0",
        ],
    ],
    "websocket" => [
        "library" => "thruway",
        "service_ip" => "0.0.0.0",
        "service_port" => "9090",
        "service_url" => "dev.fw.local",
        "service_protocol" => "wss",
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
    ]
];
