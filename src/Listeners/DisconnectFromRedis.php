<?php

namespace Scalpels\Graft\Listeners;

/**
 * Closes an Octane worker's Redis connections after each request.
 */
class DisconnectFromRedis
{
    public function handle($event): void
    {
        if (! $event->sandbox->resolved('redis')) {
            return;
        }

        foreach ($event->sandbox->make('redis')->connections() ?? [] as $connection) {
            method_exists($connection, 'disconnect')
                ? $connection->disconnect()
                : $connection->client()->disconnect();
        }
    }
}
