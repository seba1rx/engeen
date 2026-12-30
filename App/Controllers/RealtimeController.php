<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\Realtime;
use Exhaust\Response\Commands;
use ExhaustWebsocket\Channels;
use ExhaustWebsocket\Engeen\Push;
use ExhaustWebsocket\Exhaust\Websocket;

/**
 * DEMO of a server push (only routed with websocket on): the start page button asks for a
 * notification and it comes back through the websocket as a toast, in every tab of the user.
 * Replace it with your own publications (after the transaction that changed the data).
 */
final class RealtimeController extends Controller
{
    /**
     * POST /realtime/notify: queues a toast for the logged-in user. It is sent after the
     * response (Websocket::flushAfterResponse()); with Centrifugo down it waits in the outbox
     * for websocket:maintain and the request still succeeds.
     *
     * @return array the commands (a console line: the toast itself comes through the websocket)
     * @throws \Exhaust\Exceptions\UnauthorizedHttpException 401 without a logged-in user
     */
    public function notify(): array
    {
        $who = Realtime::identity();
        // plain text: the browser bridge sets it as text, never as HTML
        Websocket::services()->publisher->publish(Channels::user($who), Push::new()
            ->toast('info', 'Hello from the server, ' . date('H:i:s'), 4000)
            ->toArray());
        // an answer with a command (engeen.js warns about an empty one); the toast is not here
        Commands::log('info', 'Notification queued: it comes back through the websocket');

        return Commands::all();
    }
}
