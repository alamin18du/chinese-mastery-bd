<?php

namespace App\Services;

use App\Models\DailyActivity;
use App\Models\User;
use App\Models\UserProgress;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProgressTracker
{
    public function mark(User $user, Model $item, string $status, int $percent = 0, string $skill = ''): UserProgress
    {
        $p = UserProgress::firstOrNew([
            'user_id' => $user->id, 'trackable_type' => $item->getMorphClass(), 'trackable_id' => $item->getKey(), 'skill' => $skill,
        ]);
        $fresh = ! $p->exists || ($status === 'completed' && $p->status !== 'completed');
        // Finished work never goes backwards because the page was opened again.
        if ($p->status !== 'completed') {
            $p->status = $status;
            $p->percent = $status === 'completed' ? 100 : max((int) $p->percent, $percent);
            $p->completed_at = $status === 'completed' ? now() : null;
        }
        $p->save();
        if ($fresh) {
            $this->activity($user);
        }

        return $p;
    }

    public function activity(User $user, int $count = 1, int $reviews = 0): void
    {
        DB::table('daily_activities')->upsert(
            [['user_id' => $user->id, 'day' => $this->today($user)->toDateString(), 'activities' => $count, 'reviews' => $reviews]],
            ['user_id', 'day'],
            ['activities' => DB::raw("activities + $count"), 'reviews' => DB::raw("reviews + $reviews")],
        );
    }

    public function today(User $user): CarbonImmutable
    {
        return CarbonImmutable::now($user->profile?->timezone ?: 'UTC')->startOfDay();
    }

    /** Days in a row with at least one activity. Today still open does not break it. */
    public function streak(User $user): int
    {
        $days = DailyActivity::where('user_id', $user->id)->orderByDesc('day')->limit(400)->pluck('day')
            ->map(fn ($d) => $d->toDateString())->flip();
        $day = $this->today($user);
        if (! $days->has($day->toDateString())) {
            $day = $day->subDay();
        }
        for ($n = 0; $days->has($day->toDateString()); $n++) {
            $day = $day->subDay();
        }

        return $n;
    }
}
