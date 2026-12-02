<?php

namespace App\Jobs;

class QueueConnection
{
    public static function sharesApplicationTransaction(?string $connection = null): bool
    {
        $connection ??= config('queue.default');

        return config("queue.connections.{$connection}.driver") === 'database'
            && (config("queue.connections.{$connection}.connection") ?? config('database.default')) === config('database.default');
    }
}
