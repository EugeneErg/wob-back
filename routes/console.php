<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
 * Checking runs.
 *
 * The board shows only what has been checked, so without this nobody ever sees
 * anybody else's time. Needs `php artisan schedule:work` in development, or the
 * usual cron line calling `schedule:run` every minute on a server.
 *
 * Without overlapping, because a replay of a long story takes longer than the
 * minute between passes.
 */
Schedule::command('wob:verify-runs')
    ->everyMinute()
    ->withoutOverlapping(60)
    ->when(static fn (): bool => (string) config('wob.verifier.endpoint') !== '');
