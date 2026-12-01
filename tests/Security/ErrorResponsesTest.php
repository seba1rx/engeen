<?php

declare(strict_types=1);

namespace tests\Security;

use tests\Support\ServerTestCase;

final class ErrorResponsesTest extends ServerTestCase
{
    public function test_async_unknown_path_is_a_404_dialog(): void
    {
        $r = $this->fetch('GET', '/does-not-exist');

        $this->assertSame(404, $r->status);
        $this->assertArrayHasKey('dialog', $r->json());
    }

    public function test_async_wrong_method_is_a_405_dialog(): void
    {
        $r = $this->fetch('DELETE', '/login');

        $this->assertSame(405, $r->status);
        $this->assertArrayHasKey('dialog', $r->json());
        $this->assertContains('POST', array_map('trim', explode(',', $r->header('Allow')[0] ?? '')));
    }

    public function test_navigation_unknown_path_falls_back_to_the_shell(): void
    {
        $r = $this->navigate('/does-not-exist');

        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('engeen.js', $r->body);
    }

    public function test_navigation_post_to_unknown_path_is_a_404_page(): void
    {
        $r = $this->request('POST', '/does-not-exist', ['Accept' => 'text/html'], '');

        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('text/html', $r->header('Content-Type')[0] ?? '');
    }

    public function test_navigation_wrong_method_is_a_405_page(): void
    {
        $r = $this->request('DELETE', '/login', ['Accept' => 'text/html']);

        $this->assertSame(405, $r->status);
    }

    public function test_errors_do_not_leak_internal_details(): void
    {
        $r = $this->fetch('POST', '/login', '{"userEmail": ');

        $this->assertStringNotContainsString('/home/', $r->body);
        $this->assertStringNotContainsString('SQLSTATE', $r->body);
        $this->assertStringNotContainsString('Stack trace', $r->body);
    }
}
