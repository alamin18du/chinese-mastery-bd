<?php

namespace App\Services\Payments;

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements;

class SubscriptionService
{
    public function __construct(private Entitlements $entitlements) {}

    /**
     * Same plan: added to the end. Higher plan: starts now and the unused days are converted by price.
     * Lower plan: starts when the current one ends. Call inside a transaction that holds the user row.
     */
    public function grant(User $user, Plan $plan, int $days, string $origin): Subscription
    {
        $open = Subscription::with('plan')->where('user_id', $user->id)->whereIn('status', ['active', 'cancelled'])
            ->where('ends_at', '>', now())->orderBy('ends_at')->get();

        if ($same = $open->firstWhere('plan_id', $plan->id)) {
            $same->update(['ends_at' => $same->ends_at->copy()->addDays($days), 'status' => 'active', 'cancelled_at' => null, 'reminded_at' => null]);
            $this->entitlements->forget($user);

            return $same;
        }

        $start = now();
        if ($higher = $open->filter(fn ($s) => $s->plan->rank > $plan->rank)->last()) {
            $start = $higher->ends_at;
        } else {
            foreach ($open as $lower) {
                $left = max(0, now()->max($lower->starts_at)->diffInDays($lower->ends_at));
                $days += (int) floor($left * $this->valueRatio($lower->plan, $plan));
                $lower->update(['status' => 'replaced', 'ends_at' => now()]);
            }
        }
        $s = Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'origin' => $origin,
            'starts_at' => $start, 'ends_at' => $start->copy()->addDays($days),
        ]);
        $this->entitlements->forget($user);

        return $s;
    }

    /** How much of a day on the new plan one day of the old plan is worth. */
    private function valueRatio(Plan $old, Plan $new): float
    {
        $p = PlanPrice::whereIn('plan_id', [$old->id, $new->id])->where('interval', 'monthly')->get()->groupBy('currency')
            ->first(fn ($g) => $g->count() === 2)?->keyBy('plan_id');

        return $p && $p[$new->id]->amount_minor > 0 ? min(1, $p[$old->id]->amount_minor / $p[$new->id]->amount_minor) : 0;
    }

    public function cancel(Subscription $s): void
    {
        $s->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }

    /** Takes back the days a refunded payment had bought. */
    public function revokeDays(Subscription $s, int $days): void
    {
        $end = $s->ends_at->copy()->subDays($days);
        $s->update($end->isPast() ? ['ends_at' => now(), 'status' => 'refunded'] : ['ends_at' => $end]);
        $this->entitlements->forget($s->user);
    }
}
