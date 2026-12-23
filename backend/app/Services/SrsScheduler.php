<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * SM-2 family scheduler. Pure: card values in, card values out.
 * New cards pass two short steps, then move to day-based review. A lapse sends the card through relearning.
 */
class SrsScheduler
{
    public const RATINGS = ['again', 'hard', 'good', 'easy'];

    private const STEPS = [1, 10];          // minutes

    private const RELEARN_MINUTES = 10;

    private const MAX_INTERVAL = 365;

    /**
     * @param  array{state:string, step:int, ease:float, interval_days:int, repetitions:int, lapses:int}  $c
     * @return array{state:string, step:int, ease:float, interval_days:int, repetitions:int, lapses:int, due_at:CarbonImmutable}
     */
    public function next(array $c, string $rating, CarbonImmutable $now): array
    {
        return match ($c['state']) {
            'review' => $this->review($c, $rating, $now),
            'relearning' => $this->relearn($c, $rating, $now),
            default => $this->learn($c, $rating, $now),
        };
    }

    /** Label for each button, e.g. ['again' => ['minutes' => 1], 'good' => ['days' => 3]]. */
    public function preview(array $c, CarbonImmutable $now): array
    {
        $out = [];
        foreach (self::RATINGS as $r) {
            $n = $this->next($c, $r, $now);
            $out[$r] = $n['state'] === 'review' ? ['days' => $n['interval_days']] : ['minutes' => (int) round($now->diffInMinutes($n['due_at']))];
        }

        return $out;
    }

    private function learn(array $c, string $rating, CarbonImmutable $now): array
    {
        $c['state'] = 'learning';
        if ($rating === 'again') {
            $c['step'] = 0;
        } elseif ($rating === 'easy') {
            return $this->graduate($c, 4, $now);
        } elseif ($rating === 'good') {
            $c['step']++;
            if ($c['step'] >= count(self::STEPS)) {
                return $this->graduate($c, 1, $now);
            }
        }
        $minutes = $rating === 'hard' ? 6 : self::STEPS[$c['step']];

        return [...$c, 'due_at' => $now->addMinutes($minutes)];
    }

    private function relearn(array $c, string $rating, CarbonImmutable $now): array
    {
        if ($rating === 'again' || $rating === 'hard') {
            return [...$c, 'due_at' => $now->addMinutes($rating === 'again' ? 1 : self::RELEARN_MINUTES)];
        }

        return $this->graduate($c, max(1, $c['interval_days']) + ($rating === 'easy' ? 1 : 0), $now);
    }

    private function review(array $c, string $rating, CarbonImmutable $now): array
    {
        $i = max(1, $c['interval_days']);
        if ($rating === 'again') {
            return [
                ...$c, 'state' => 'relearning', 'step' => 0, 'lapses' => $c['lapses'] + 1,
                'ease' => $this->ease($c['ease'] - 0.20), 'interval_days' => max(1, (int) floor($i * 0.5)),
                'due_at' => $now->addMinutes(self::RELEARN_MINUTES),
            ];
        }
        $hard = max($i + 1, (int) round($i * 1.2));
        $good = max($hard + 1, (int) round($i * $c['ease']));
        [$ease, $days] = match ($rating) {
            'hard' => [$c['ease'] - 0.15, $hard],
            'good' => [$c['ease'], $good],
            'easy' => [$c['ease'] + 0.15, max($good + 1, (int) round($i * $c['ease'] * 1.3))],
        };

        return $this->graduate([...$c, 'ease' => $this->ease($ease)], $days, $now);
    }

    private function graduate(array $c, int $days, CarbonImmutable $now): array
    {
        $days = min(self::MAX_INTERVAL, $days);

        return [...$c, 'state' => 'review', 'step' => 0, 'interval_days' => $days, 'repetitions' => $c['repetitions'] + 1, 'due_at' => $now->addDays($days)];
    }

    private function ease(float $e): float
    {
        return round(max(1.30, min(3.00, $e)), 2);
    }
}
