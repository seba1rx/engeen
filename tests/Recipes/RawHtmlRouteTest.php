<?php

declare(strict_types=1);

namespace tests\Recipes;

use Exhaust\Response\Response;
use Exhaust\Routing\Route;
use Exhaust\Routing\Router;
use Exhaust\Testing\InteractsWithHttp;
use PHPUnit\Framework\TestCase;

/** Controller of the llms.txt recipe "A page with its own HTML on a browser GET". */
final class PrintableInvoice
{
    public function show(string $id): Response
    {
        return Response::html('<!DOCTYPE html><title>Invoice ' . htmlspecialchars($id) . '</title><h1>Invoice ' . htmlspecialchars($id) . '</h1>');
    }
}

/**
 * Keeps the llms.txt recipe honest: a browser GET to an `spa` route renders the
 * main template, so a page with its own HTML is a `->raw()` route.
 */
final class RawHtmlRouteTest extends TestCase
{
    use InteractsWithHttp;

    protected function router(): Router
    {
        $routes = new Route();
        $routes->get('/invoices/{id}/print', [PrintableInvoice::class, 'show'])->raw();
        return new Router($routes->all());
    }

    public function test_raw_route_answers_its_own_html_to_a_browser_get(): void
    {
        $r = $this->http('GET', '/invoices/42/print', ['Accept' => 'text/html']);

        $r->assertStatus(200);
        $this->assertStringContainsString('<h1>Invoice 42</h1>', $r->body());
        $this->assertStringContainsString('text/html', (string) $r->response->getHeader('Content-Type'));
    }
}
