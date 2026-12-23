<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\TestAttempt;
use App\Models\User;
use App\Models\Word;
use App\Services\AttemptService;
use App\Services\ProgressTracker;
use App\Services\Settings;
use App\Support\Pinyin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningTest extends TestCase
{
    public function test_content_matches_the_official_counts(): void
    {
        foreach ([1 => [300, 246, 70], 2 => [200, 125, 78], 3 => [500, 284, 96]] as $n => $want) {
            $level = DB::table('levels')->where('number', $n)->value('id');
            $this->assertSame($want, [DB::table('words')->where('level_id', $level)->count(), DB::table('characters')->where('level_id', $level)->count(), DB::table('grammar_points')->where('level_id', $level)->count()]);
        }
        $this->assertSame(0, DB::table('words')->whereNotNull('human_verified_at')->count(), 'drafts must not be marked as reviewed');
        foreach (['bn', 'en'] as $l) {
            $this->assertSame(1000, DB::table('word_translations')->where('locale', $l)->count());
            $this->assertSame(1701, DB::table('sentence_translations')->where('locale', $l)->count());
        }
    }

    public function test_every_question_can_be_answered_correctly(): void
    {
        $svc = app(AttemptService::class);
        Question::chunk(500, function ($qs) use ($svc) {
            foreach ($qs as $q) {
                $right = match ($q->type) {
                    'choice' => $q->answer,
                    'text' => $q->answer[0],
                    'order' => $this->solve($q),
                };
                $this->assertTrue($svc->isCorrect($q, $right), $q->code);
                if ($q->type === 'choice') {
                    $shown = array_map('serialize', $q->options);
                    $this->assertCount(count($shown), array_unique($shown), "$q->code repeats an option");
                    $this->assertFalse($svc->isCorrect($q, ($q->answer + 1) % count($q->options)), $q->code);
                }
            }
        });
    }

    /** Finds the order that spells the answer. */
    private function solve(Question $q): array
    {
        $left = Pinyin::plainText($q->answer);
        $go = function (string $left, array $used) use (&$go, $q) {
            if (count($used) === count($q->options)) {
                return $left === '' ? $used : null;
            }
            foreach ($q->options as $i => $o) {
                $t = Pinyin::plainText($o['zh']);
                if (! in_array($i, $used, true) && str_starts_with($left, $t) && ($r = $go(substr($left, strlen($t)), [...$used, $i]))) {
                    return $r;
                }
            }

            return null;
        };

        return $go($left, []) ?? $this->fail("$q->code cannot be solved");
    }

    public function test_dictionary_finds_hanzi_pinyin_english_and_bengali(): void
    {
        foreach (['你好' => '你好', 'nihao' => '你好', 'nǐ hǎo' => '你好', 'ni3hao3' => '你好', 'teacher' => '老师', 'শিক্ষক' => '老师', '電腦' => '电脑'] as $q => $want) {
            $this->assertSame($want, $this->getJson('/api/v1/dictionary?q='.urlencode($q))->assertOk()->json('data.0.hanzi'), $q);
        }
        $this->getJson('/api/v1/dictionary?q='.urlencode('学'))->assertJsonPath('data.0.hanzi', '学');
        $this->assertSame([], $this->getJson('/api/v1/dictionary?q=%25')->json('data'));
        $this->getJson('/api/v1/dictionary?q='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_filters_and_daily_words(): void
    {
        $this->getJson('/api/v1/words?level=2')->assertJsonPath('meta.total', 200);
        $this->getJson('/api/v1/words?level=1&pos=verb&sort=pinyin')->assertOk()->assertJsonPath('data.0.level', 1);
        $a = $this->getJson('/api/v1/words/daily?level=1')->assertJsonCount(10, 'data')->json('data');
        $this->assertSame($a, $this->getJson('/api/v1/words/daily?level=1')->json('data'));
    }

    public function test_paid_content_is_withheld_from_free_learners(): void
    {
        $w = Word::where('access_rank', 2)->first();
        $this->getJson("/api/v1/words/$w->id")->assertJsonPath('data.locked', true)->assertJsonPath('data.sentences', []);
        $g = DB::table('grammar_points')->where('access_rank', 2)->value('id');
        $this->getJson("/api/v1/grammar/$g")->assertJsonPath('data.explanation', [])->assertJsonPath('data.practice', []);
        $q = Question::where(['questionable_type' => 'grammar', 'questionable_id' => $g])->first();
        $u = User::factory()->create();
        $this->actingAs($u)->postJson("/api/v1/questions/$q->id/check", ['response' => 0])->assertStatus(402)->assertJsonPath('required_plan', 'premium');
        $this->postJson('/api/v1/tests/hsk-3-mock-1/attempts')->assertStatus(402);
        $this->postJson('/api/v1/flashcards', ['lesson' => 'L3-01'])->assertStatus(402);
        $this->getJson('/api/v1/lessons/L3-01')->assertJsonPath('data.words', []);
    }

    public function test_answers_never_leave_before_submission(): void
    {
        $g = $this->getJson('/api/v1/grammar/'.DB::table('grammar_points')->where('access_rank', 0)->value('id'))->json('data.practice');
        $this->assertNotEmpty($g);
        $this->assertArrayNotHasKey('answer', $g[0]);
        $u = User::factory()->create();
        $id = $this->actingAs($u)->postJson('/api/v1/tests/hsk-1-mock-1/attempts')->assertCreated()->json('id');
        $a = $this->getJson("/api/v1/attempts/$id")->assertOk()->json('data');
        $this->assertCount(40, $a['questions']);
        foreach ($a['questions'] as $q) {
            $this->assertArrayNotHasKey('answer', $q);
            $this->assertArrayNotHasKey('explanation', $q);
        }
        $this->actingAs(User::factory()->create())->getJson("/api/v1/attempts/$id")->assertNotFound();
    }

    public function test_a_quiz_is_scored_and_completes_its_lesson(): void
    {
        $u = User::factory()->create();
        $id = $this->actingAs($u)->postJson('/api/v1/tests/quiz-l1-01/attempts')->json('id');
        $this->postJson('/api/v1/tests/quiz-l1-01/attempts')->assertJsonPath('id', $id);
        $set = TestAttempt::find($id)->question_set;
        foreach ($set as $i => $row) {
            $q = Question::find($row['id']);
            $r = match ($q->type) {
                'choice' => $q->answer, 'text' => $q->answer[0], 'order' => $this->solve($q)
            };
            if ($i < 9) {
                $this->putJson("/api/v1/attempts/$id/answers", ['question_id' => $q->id, 'response' => $r])->assertOk();
            }
        }
        $this->putJson("/api/v1/attempts/$id/answers", ['question_id' => 999999, 'response' => 1])->assertUnprocessable();
        $this->postJson("/api/v1/attempts/$id/submit")->assertOk()->assertJsonPath('data.score', 9)->assertJsonPath('data.max_score', 12);
        $this->postJson("/api/v1/attempts/$id/submit")->assertJsonPath('data.score', 9);
        $this->putJson("/api/v1/attempts/$id/answers", ['question_id' => $set[0]['id'], 'response' => 1])->assertStatus(409);
        $this->getJson('/api/v1/me/dashboard')->assertJsonPath('course.done', 1)->assertJsonPath('streak', 1)->assertJsonPath('continue.code', 'L1-02');
    }

    public function test_late_answers_are_refused_and_the_test_closes(): void
    {
        $u = User::factory()->create();
        $id = $this->actingAs($u)->postJson('/api/v1/tests/hsk-1-mock-1/attempts')->json('id');
        $q = TestAttempt::find($id)->question_set[0]['id'];
        $this->travel(33)->minutes();
        $this->putJson("/api/v1/attempts/$id/answers", ['question_id' => $q, 'response' => 0])->assertStatus(409);
        $this->getJson("/api/v1/attempts/$id")->assertJsonPath('data.status', 'submitted');
    }

    public function test_flashcards_queue_review_and_limits(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/api/v1/flashcards', ['lesson' => 'L1-01'])->assertCreated()->assertJsonPath('added', 20);
        $this->postJson('/api/v1/flashcards', ['lesson' => 'L1-01'])->assertJsonPath('added', 0);
        $q = $this->getJson('/api/v1/flashcards')->assertJsonPath('new_left', 10)->assertJsonCount(10, 'cards')->json('cards');
        $this->postJson("/api/v1/flashcards/{$q[0]['id']}/review", ['rating' => 'easy'])->assertJsonPath('interval_days', 4);
        $this->postJson("/api/v1/flashcards/{$q[0]['id']}/review", ['rating' => 'easy'])->assertStatus(409);
        $this->getJson('/api/v1/flashcards')->assertJsonPath('new_left', 9);
        $this->assertDatabaseHas('flashcard_reviews', ['user_id' => $u->id, 'rating' => 'easy', 'state_before' => 'new']);
        $this->travel(5)->days();
        $this->getJson('/api/v1/flashcards')->assertJsonPath('due', 1)->assertJsonPath('cards.0.id', $q[0]['id']);
        $this->postJson('/api/v1/flashcards', ['level' => 1, 'count' => 100])->assertJsonPath('total', 50);
        $this->postJson('/api/v1/flashcards', ['level' => 1, 'count' => 5])->assertStatus(402);
        $this->actingAs(User::factory()->create())->postJson("/api/v1/flashcards/{$q[1]['id']}/review", ['rating' => 'good'])->assertNotFound();
        $this->assertSame(50, Flashcard::where('user_id', $u->id)->count());
    }

    public function test_recordings_are_private(): void
    {
        Storage::fake('local');
        $u = User::factory()->create();
        $prompt = DB::table('speaking_prompts')->where('access_rank', 0)->value('id');
        $wav = "RIFF\x24\x00\x00\x00WAVEfmt \x10\x00\x00\x00\x01\x00\x01\x00\x40\x1f\x00\x00\x80\x3e\x00\x00\x02\x00\x10\x00data\x00\x00\x00\x00";
        $file = UploadedFile::fake()->createWithContent('a.wav', $wav);
        $id = $this->actingAs($u)->post('/api/v1/me/recordings', ['prompt_id' => $prompt, 'audio' => $file, 'transcript' => '我叫小明'], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('match_percent', null)->json('id');
        $this->post('/api/v1/me/recordings', ['prompt_id' => $prompt, 'audio' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->get("/api/v1/me/recordings/$id/audio")->assertOk();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/me/recordings/$id/audio")->assertNotFound();
    }

    public function test_human_review_switch_hides_drafts(): void
    {
        app(Settings::class)->set('require_human_review', true);
        $this->getJson('/api/v1/words')->assertJsonPath('meta.total', 0);
        Word::where('code', 'V-0147')->update(['human_verified_at' => now()]);
        $this->getJson('/api/v1/words')->assertJsonPath('meta.total', 1);
    }

    public function test_certificate_needs_every_lesson(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/api/v1/me/certificates', ['course' => 'hsk-1'])->assertUnprocessable();
        foreach (Lesson::where('code', 'like', 'L1-%')->get() as $l) {
            app(ProgressTracker::class)->mark($u, $l, 'completed');
        }
        $serial = $this->postJson('/api/v1/me/certificates', ['course' => 'hsk-1'])->assertOk()->json('data.serial');
        $this->getJson("/api/v1/certificates/$serial")->assertJsonPath('data.level', 1);
    }

    public function test_all_public_pages_answer_without_lazy_loading(): void
    {
        foreach (['bootstrap', 'announcements', 'words/random', 'words/'.Word::first()->id, 'topics?level=1', 'characters?level=1', 'characters/'.urlencode('你'), 'pinyin', 'grammar?level=1', 'courses', 'courses/hsk-1', 'lessons/L1-01', 'articles', 'articles/read-1-001', 'articles/dlg-1-001', 'dictation?level=1', 'speaking', 'writing', 'tests', 'tests/hsk-1-mock-1', 'plans', 'posts', 'posts/hsk-3-levels-1-to-3', 'pages/privacy', 'sitemap'] as $p) {
            $this->getJson("/api/v1/$p")->assertOk();
        }
    }
}
