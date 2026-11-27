<?php

namespace App\Jobs;

class QueueConnection
{
    public static function sharesApplicationTransaction(): bool
    {
        return config('queue.default') === 'database'
            && (config('queue.connections.database.connection') ?? config('database.default')) === config('database.default');
    }
}
