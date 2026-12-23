<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The one place that decides what a learner may open. Always computed on the server from dates. */
class Entitlements
{
    /** @var array<int, ?Subscription> */
    private array $cache = [];

    public function current(?User $user): ?Subscription
    {
        if (! $user) {
            return null;
        }

        return $this->cache[$user->id] ??= Subscription::with('plan')
            ->where('user_id', $user->id)
            ->whereIn('status', ['active', 'cancelled'])   // cancelled keeps access until the paid period ends
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->get()->sortByDesc(fn ($s) => $s->plan->rank)->first();
    }

    public function rank(?User $user): int
    {
        if ($user?->hasPermission('admin.access')) {
            return 99;
        }

        return $this->current($user)?->plan->rank ?? 0;
    }

    public function allows(?User $user, Model|int $content): bool
    {
        return $this->rank($user) >= ($content instanceof Model ? $content->access_rank : $content);
    }

    /** Stops the request with the plan the learner would need. */
    public function require(?User $user, Model|int $content): void
    {
        $rank = $content instanceof Model ? $content->access_rank : $content;
        if ($this->rank($user) < $rank) {
            abort(response()->json([
                'message' => 'This content needs a higher plan.',
                'code' => 'plan_required',
                'required_plan' => Plan::where('rank', '>=', $rank)->orderBy('rank')->value('code'),
            ], 402));
        }
    }

    public function forget(User $user): void
    {
        unset($this->cache[$user->id]);
    }
}
