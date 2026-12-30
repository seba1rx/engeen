<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A real-time switch (config "websocket" / "tabmanager") is on but what it needs is missing:
 * the package, the database or a secret. Thrown at boot by Realtime::boot(); the message says
 * what to install or set.
 */
final class RealtimeNotReady extends \RuntimeException
{
}
