<?php
return [
    "debug" => [
        /**
         * Enables console.log output of request/response data in the frontend JS client.
         * @see public/assets/js/engeen.js
         */
        "frontend" => true,
        /**
         * Includes backend execution metadata in the response object.
         */
        "backend" => false,
        /**
         * Appends executed DB queries to the response when enabled.
         */
        "database" => true,
    ],
    "exception" => [
        "show_detail" => true,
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
        "use" => "development",
        "environment" => [
            "development" => [
                "driver" => "mysql",
                "database" => "engeen",
                "charset" => "utf8mb4",
                "collation" => "utf8mb4_0900_ai_ci",
                "port" => "3306",
                "host" => "host.docker.internal",
                "user" => "root",
                "password" => "password",
                "root_password" => "password",
            ],
            "production" => [
                "driver" => "mysql",
                "database" => "engeen",
                "charset" => "utf8mb4",
                "collation" => "utf8mb4_0900_ai_ci",
                "port" => "3306",
                "host" => "mysql",
                "user" => "root",
                "password" => "password",
                "root_password" => "password",
            ],
        ],
    ],
    "mailing" => [
        "use_mailing" => false,
        "default_account" => "default",
        "accounts" => [
            "default" => [
                "account" => "demo@example.com",
                "alias" => "Engeen App",
                "password" => "",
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
