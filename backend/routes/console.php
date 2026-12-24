<?php

use App\Services\Upkeep;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn (Upkeep $u) => $u->expireSubscriptions())->hourly()->name('expire-subscriptions')->withoutOverlapping();
Schedule::call(fn (Upkeep $u) => $u->remindExpiring())->dailyAt('04:00')->name('remind-expiring')->withoutOverlapping();
Schedule::call(fn (Upkeep $u) => $u->closeOverdueTests())->everyFiveMinutes()->name('close-overdue-tests')->withoutOverlapping();
