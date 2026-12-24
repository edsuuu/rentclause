<?php

declare(strict_types=1);

use App\Support\BusinessClock;
use Illuminate\Support\Facades\Schedule;

Schedule::command('charges:generate')->dailyAt('00:10')->timezone(BusinessClock::TIMEZONE)->withoutOverlapping();
