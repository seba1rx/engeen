<?php

declare(strict_types=1);

namespace tests\Security;

use App\Support\UnauthorizedLeadsToLogin;
use Exhaust\Request\Request;
use Exhaust\Response\Response;
use PHPUnit\Framework\TestCase;

/**
 * The response hook only changes the dialog of a 401: JSON clients (api routes) and other
 * statuses are left as they are.
 */
final class UnauthorizedLeadsToLoginTest extends TestCase
{
    /**
     * @param list<mixed> $pipeline middlewares of the matched route
     */
    private function run401(Response $response, array $pipeline = ['auth', 'credentials:App\Models\User::currentCredentialVersion', 'csrf']): Response
    {
        $request = Request::create('GET', '/start', ['X-Requested-With' => 'fetch']);
        $request->route = ['type' => 'spa', 'pipeline' => $pipeline];
        return (new UnauthorizedLeadsToLogin())($response, $request) ?? $response;
    }

    public function test_a_401_dialog_gets_a_way_to_login(): void
    {
        $r = $this->run401(Response::json(['dialog' => ['error' => ['title' => 'Unauthorized', 'text' => 'Log in']]], 401));

        $dialog = $r->getJson()['dialog']['error'];
        $this->assertSame(401, $r->getStatus());
        $this->assertSame('Log in', $dialog['text']);
        $this->assertSame(['text' => 'Log in', 'callback' => "Engeen.route('/login')"], $dialog['buttons']['confirm']);
        $this->assertSame("Engeen.route('/login')", $dialog['timer']['callback']);
    }

    public function test_answers_without_a_dialog_are_untouched(): void
    {
        $body = (string) json_encode(['error' => 'Authentication required', 'code' => 401]);
        $r = $this->run401(Response::json(['error' => 'Authentication required', 'code' => 401], 401));

        $this->assertSame($body, $r->getBody());
    }

    public function test_a_401_of_a_route_without_guard_is_untouched(): void
    {
        // POST /login answers 401 for wrong credentials: the user stays on the form
        $original = Response::json(['dialog' => ['error' => ['title' => 'Wrong credentials', 'text' => 'x']]], 401);
        $body = $original->getBody();

        $this->assertSame($body, $this->run401($original, ['csrf'])->getBody());
        $this->assertSame($body, $this->run401($original, [])->getBody());
    }

    public function test_a_401_of_the_credentials_guard_alone_leads_to_login(): void
    {
        $r = $this->run401(Response::json(['dialog' => ['error' => ['title' => 'Unauthorized', 'text' => 'x']]], 401), ['credentials:App\Models\User::currentCredentialVersion']);

        $this->assertSame("Engeen.route('/login')", $r->getJson()['dialog']['error']['timer']['callback']);
    }

    public function test_other_statuses_are_untouched(): void
    {
        $original = Response::json(['dialog' => ['error' => ['title' => 'Not Found', 'text' => 'x']]], 404);
        $body = $original->getBody();

        $this->assertSame($body, $this->run401($original)->getBody());
    }
}
