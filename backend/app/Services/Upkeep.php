<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\TestAttempt;
use App\Notifications\SubscriptionExpiring;

/** Regular housekeeping. Each part is safe to repeat. A server runs them from routes/console.php, Vercel once a day over HTTP. */
class Upkeep
{
    public function __construct(private AttemptService $attempts) {}

    public function expireSubscriptions(): void
    {
        Subscription::whereIn('status', ['active', 'cancelled'])->where('ends_at', '<=', now())->update(['status' => 'expired']);
    }

    public function remindExpiring(): void
    {
        Subscription::with('user', 'plan')->where('status', 'active')->whereNull('reminded_at')->whereBetween('ends_at', [now(), now()->addDays(3)])->each(function ($s) {
            $s->update(['reminded_at' => now()]);
            $s->user->notify(new SubscriptionExpiring($s));
        });
    }

    public function closeOverdueTests(): void
    {
        TestAttempt::where('status', 'in_progress')->where('expires_at', '<', now()->subMinute())->each(fn ($a) => $this->attempts->submit($a));
    }
}
