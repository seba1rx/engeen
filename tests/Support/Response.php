<?php

declare(strict_types=1);

namespace tests\Support;

final class Response
{
    /** @param list<string> $headers raw header lines */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    /** @return list<string> */
    public function header(string $name): array
    {
        $found = [];
        foreach ($this->headers as $line) {
            if (stripos($line, $name . ':') === 0) {
                $found[] = trim(substr($line, strlen($name) + 1));
            }
        }
        return $found;
    }

    /** @return list<string> raw Set-Cookie values for the session cookie */
    public function sessionCookies(): array
    {
        return array_values(array_filter(
            $this->header('Set-Cookie'),
            static fn (string $c): bool => str_starts_with($c, 'SESSION=')
        ));
    }

    /** value of the session cookie sent by the server, or null */
    public function sessionId(): ?string
    {
        $cookies = $this->sessionCookies();
        if ($cookies === []) {
            return null;
        }
        return explode(';', substr($cookies[0], strlen('SESSION=')))[0];
    }

    public function json(): array
    {
        return json_decode($this->body, true) ?? [];
    }
}
