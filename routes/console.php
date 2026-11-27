<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('questionforge:media:prune')->hourly()->withoutOverlapping();

Schedule::command('questionforge:ai:prune')->daily()->withoutOverlapping();

Schedule::command('questionforge:exports:prune')->daily()->withoutOverlapping();

Schedule::command('questionforge:imports:prune')->daily()->withoutOverlapping();
