<?php

declare(strict_types=1);

use App\Support\BusinessClock;
use Illuminate\Support\Facades\Schedule;

Schedule::command('charges:generate')->dailyAt('00:10')->timezone(BusinessClock::TIMEZONE)->withoutOverlapping();
Schedule::command('leases:deadlines')->dailyAt('06:30')->timezone(BusinessClock::TIMEZONE)->withoutOverlapping();
Schedule::command('payments:reconcile')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('notices:send')->everyFiveMinutes()->timezone(BusinessClock::TIMEZONE)->between('07:00', '22:00')->withoutOverlapping();
