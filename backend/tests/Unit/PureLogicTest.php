<?php

namespace Tests\Unit;

use App\Services\SrsScheduler;
use App\Services\Totp;
use App\Support\Pinyin;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PureLogicTest extends TestCase
{
    private function card(array $x = []): array
    {
        return $x + ['state' => 'new', 'step' => 0, 'ease' => 2.5, 'interval_days' => 0, 'repetitions' => 0, 'lapses' => 0];
    }

    public function test_new_card_passes_two_steps_then_moves_to_days(): void
    {
        $s = new SrsScheduler;
        $now = CarbonImmutable::parse('2026-01-01 10:00');
        $a = $s->next($this->card(), 'good', $now);
        $this->assertSame('learning', $a['state']);
        $this->assertEquals($now->addMinutes(10), $a['due_at']);
        $b = $s->next($a, 'good', $now);
        $this->assertSame(['review', 1], [$b['state'], $b['interval_days']]);
        $this->assertSame(4, $s->next($this->card(), 'easy', $now)['interval_days']);
    }

    public function test_review_intervals_grow_in_button_order_and_a_lapse_shrinks_them(): void
    {
        $s = new SrsScheduler;
        $now = CarbonImmutable::now();
        foreach ([1, 2, 10, 60] as $days) {
            $c = $this->card(['state' => 'review', 'interval_days' => $days]);
            [$h, $g, $e] = array_map(fn ($r) => $s->next($c, $r, $now)['interval_days'], ['hard', 'good', 'easy']);
            $this->assertTrue($days < $h && $h < $g && $g < $e, "$days: $h $g $e");
        }
        $l = $s->next($this->card(['state' => 'review', 'interval_days' => 20]), 'again', $now);
        $this->assertSame(['relearning', 1, 10, 2.3], [$l['state'], $l['lapses'], $l['interval_days'], $l['ease']]);
        $this->assertSame(10, $s->next($l, 'good', $now)['interval_days']);
    }

    public function test_ease_and_interval_stay_in_range(): void
    {
        $s = new SrsScheduler;
        $now = CarbonImmutable::now();
        $this->assertSame(1.3, $s->next($this->card(['state' => 'review', 'interval_days' => 5, 'ease' => 1.3]), 'again', $now)['ease']);
        $this->assertSame(365, $s->next($this->card(['state' => 'review', 'interval_days' => 300]), 'easy', $now)['interval_days']);
    }

    #[DataProvider('rfc6238')]
    public function test_totp_matches_the_rfc_vectors(int $time, string $code): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';   // "12345678901234567890"
        $t = new Totp;
        $this->assertSame($code, $t->code($secret, intdiv($time, 30)));
        $step = $t->verify($secret, $code, null, $time);
        $this->assertNotNull($step);
        $this->assertNull($t->verify($secret, $code, $step, $time), 'a used code must not work twice');
    }

    public static function rfc6238(): array
    {
        return [[59, '287082'], [1111111109, '081804'], [1234567890, '005924'], [20000000000, '353130']];
    }

    public function test_pinyin_is_normalised(): void
    {
        foreach (['nǐ hǎo', 'ni3 hao3', "Nǐ'hǎo", 'NIHAO'] as $x) {
            $this->assertSame('nihao', Pinyin::normalise($x));
        }
        $this->assertSame(Pinyin::normalise('nǚ'), Pinyin::normalise('nv'));
        $this->assertSame('你好吗', Pinyin::plainText(' 你好，吗？ '));
    }
}
