<?php

use App\Models\Subscription;
use App\Models\TestAttempt;
use App\Notifications\SubscriptionExpiring;
use App\Services\AttemptService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    Subscription::whereIn('status', ['active', 'cancelled'])->where('ends_at', '<=', now())->update(['status' => 'expired']);
})->hourly()->name('expire-subscriptions')->withoutOverlapping();

Schedule::call(function () {
    Subscription::with('user', 'plan')->where('status', 'active')->whereNull('reminded_at')->whereBetween('ends_at', [now(), now()->addDays(3)])->each(function ($s) {
        $s->update(['reminded_at' => now()]);
        $s->user->notify(new SubscriptionExpiring($s));
    });
})->dailyAt('04:00')->name('remind-expiring')->withoutOverlapping();

Schedule::call(function (AttemptService $attempts) {
    TestAttempt::where('status', 'in_progress')->where('expires_at', '<', now()->subMinute())->each(fn ($a) => $attempts->submit($a));
})->everyFiveMinutes()->name('close-overdue-tests')->withoutOverlapping();
