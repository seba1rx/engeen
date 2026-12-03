<?php

declare(strict_types=1);

namespace tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use tests\Support\ServerTestCase;

final class ProtectedRoutesTest extends ServerTestCase
{
    /** @return iterable<string, array{0: string}> */
    public static function protectedPaths(): iterable
    {
        yield '/start' => ['/start'];
        yield '/profile' => ['/profile'];
        yield '/users/1/edit' => ['/users/1/edit'];
    }

    #[DataProvider('protectedPaths')]
    public function test_async_without_session_gets_401_and_no_content(string $path): void
    {
        $r = $this->fetch('GET', $path);

        $this->assertSame(401, $r->status);
        $this->assertArrayHasKey('dialog', $r->json(), 'engeen.js needs a dialog to explain it');
        $this->assertArrayNotHasKey('echo', $r->json());
        $this->assertArrayNotHasKey('html', $r->json());
    }

    #[DataProvider('protectedPaths')]
    public function test_async_with_a_guest_cookie_gets_401(string $path): void
    {
        $this->assertSame(401, $this->fetch('GET', $path, session: $this->guestSession())->status);
    }

    #[DataProvider('protectedPaths')]
    public function test_navigation_without_session_does_not_carry_protected_content(string $path): void
    {
        $r = $this->navigate($path);

        $this->assertStringNotContainsString('Logout', $r->body);
        $this->assertStringNotContainsString('user_profile', $r->body);
        $this->assertStringNotContainsString('@engeen.test', $r->body);
        // the public shell (landing) is the only thing a browser gets
        $this->assertContains($r->status, [200, 302, 401]);
        if ($r->status === 302) {
            $this->assertSame(['/login'], $r->header('Location'));
        }
    }

    public function test_authenticated_user_reaches_the_views(): void
    {
        $session = $this->login();

        $this->assertSame(200, $this->fetch('GET', '/start', session: $session)->status);
        $this->assertSame(200, $this->fetch('GET', '/profile', session: $session)->status);
    }

    public function test_editing_a_user_that_does_not_exist_is_a_404(): void
    {
        $session = $this->login();

        $this->assertSame(200, $this->fetch('GET', '/users/1/edit', session: $session)->status);
        foreach (['/users/abc/edit', '/users/0/edit', '/users/-1/edit', '/users/01/edit', '/users/1.5/edit', '/users/999999/edit'] as $path) {
            $r = $this->fetch('GET', $path, session: $session);
            $this->assertSame(404, $r->status, $path);
            $this->assertStringNotContainsString('Edit user', $r->body, $path);
        }
    }

    public function test_the_shell_is_public_and_loads_the_requested_view_by_fetch(): void
    {
        $r = $this->navigate('/login');

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('engeen.js', $r->body);
        // the fetch of the view lives in the shell script: the page loads it and boots it
        $this->assertStringContainsString('/assets/app/shell.js', $r->body);
        $this->assertStringContainsString('EngeenShell.boot()', $r->body);
        $shell = $this->request('GET', '/assets/app/shell.js');
        $this->assertSame(200, $shell->status);
        $this->assertStringContainsString('X-Requested-With', $shell->body);
    }
}
