<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Test;
use App\Models\TestAnswer;
use App\Models\TestAttempt;
use App\Models\User;
use App\Support\Pinyin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttemptService
{
    public function __construct(private ProgressTracker $progress) {}

    /** Continues an unfinished attempt, or starts a new one with its questions frozen. */
    public function start(User $user, Test $test): TestAttempt
    {
        $open = TestAttempt::where(['user_id' => $user->id, 'test_id' => $test->id, 'status' => 'in_progress'])->latest('id')->first();
        if ($open && ! $open->isOver()) {
            return $open;
        }
        if ($open) {
            $this->submit($open);
        }

        $set = $test->random_count ? $this->draw($test) : $test->testQuestions
            ->map(fn ($q) => ['id' => $q->question_id, 'section' => $q->section, 'points' => $q->points])->all();
        abort_if($set === [], 422, 'This test has no questions yet.');

        return TestAttempt::create([
            'user_id' => $user->id, 'test_id' => $test->id, 'question_set' => $set, 'started_at' => now(),
            'expires_at' => $test->duration_seconds ? now()->addSeconds($test->duration_seconds) : null,
        ]);
    }

    private function draw(Test $test): array
    {
        return Question::visible()->where('level_id', $test->level_id)->where('skill', $test->skill)
            ->where('format', '!=', 'passage')   // these only make sense under their article
            ->inRandomOrder()->limit($test->random_count)->get(['id', 'skill'])
            ->map(fn ($q) => ['id' => $q->id, 'section' => $q->skill, 'points' => 1])->all();
    }

    public function answer(TestAttempt $attempt, int $questionId, mixed $response): void
    {
        abort_if($attempt->status !== 'in_progress', 409, 'This attempt is already submitted.');
        if ($attempt->isOver()) {
            $this->submit($attempt);
            abort(409, 'Time is up. The attempt was submitted.');
        }
        abort_unless(collect($attempt->question_set)->contains('id', $questionId), 422, 'That question is not part of this attempt.');
        TestAnswer::updateOrCreate(['test_attempt_id' => $attempt->id, 'question_id' => $questionId], ['response' => $response]);
    }

    public function submit(TestAttempt $attempt): TestAttempt
    {
        return DB::transaction(function () use ($attempt) {
            $attempt = TestAttempt::with('answers', 'test.lesson', 'user')->lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status === 'submitted') {
                return $attempt;
            }
            $questions = $this->questions($attempt);
            $answers = $attempt->answers->keyBy('question_id');
            $score = $max = 0;
            $sections = [];
            foreach ($attempt->question_set as $row) {
                $q = $questions[$row['id']];
                $a = $answers[$row['id']] ?? new TestAnswer(['test_attempt_id' => $attempt->id, 'question_id' => $row['id']]);
                $a->is_correct = $this->isCorrect($q, $a->response);
                $a->points = $a->is_correct ? $row['points'] : 0;
                $a->save();
                $score += $a->points;
                $max += $row['points'];
                $s = &$sections[$row['section']];
                $s ??= ['correct' => 0, 'total' => 0];
                $s['correct'] += (int) $a->is_correct;
                $s['total']++;
                unset($s);
            }
            $attempt->update([
                'status' => 'submitted', 'submitted_at' => $attempt->isOver() ? $attempt->expires_at : now(),
                'score' => $score, 'max_score' => $max, 'breakdown' => $sections,
            ]);
            $this->progress->activity($attempt->user);
            $passed = $max > 0 && $score * 100 >= $max * $attempt->test->pass_percent;
            if ($passed && $attempt->test->lesson) {
                $this->progress->mark($attempt->user, $attempt->test->lesson, 'completed');
            }

            return $attempt;
        });
    }

    public function isCorrect(Question $q, mixed $response): bool
    {
        if ($response === null || $response === '' || $response === []) {
            return false;
        }

        return match ($q->type) {
            'choice' => is_int($response) && $response === $q->answer,
            // Pieces are compared as text, so two equal pieces may be swapped freely.
            'order' => is_array($response) && count($response) === count($q->options) && count(array_unique($response)) === count($response)
                && Pinyin::plainText(implode('', array_map(fn ($i) => $q->options[$i]['zh'] ?? '', $response))) === Pinyin::plainText((string) $q->answer),
            'text' => is_string($response) && in_array(Pinyin::plainText($response), array_map(Pinyin::plainText(...), (array) $q->answer), true),
            default => false,
        };
    }

    /** @return Collection<int, Question> keyed by id */
    public function questions(TestAttempt $attempt): Collection
    {
        return Question::with('translations', 'audio')->findMany(array_column($attempt->question_set, 'id'))->keyBy('id');
    }

    public function present(TestAttempt $attempt): array
    {
        $attempt->loadMissing('answers', 'test.translations', 'test.level');
        $done = $attempt->status === 'submitted';
        $questions = $this->questions($attempt);
        $answers = $attempt->answers->keyBy('question_id');

        return [
            'id' => $attempt->id, 'status' => $attempt->status,
            'test' => ['slug' => $attempt->test->slug, 'title' => $attempt->test->text('title'), 'kind' => $attempt->test->kind, 'level' => $attempt->test->level->number, 'pass_percent' => $attempt->test->pass_percent],
            'started_at' => $attempt->started_at, 'submitted_at' => $attempt->submitted_at,
            'seconds_left' => $attempt->expires_at && ! $done ? max(0, (int) now()->diffInSeconds($attempt->expires_at)) : null,
            'score' => $attempt->score, 'max_score' => $attempt->max_score, 'breakdown' => $attempt->breakdown,
            'questions' => collect($attempt->question_set)->map(function ($row) use ($questions, $answers, $done) {
                $q = $questions[$row['id']];
                $a = $answers[$row['id']] ?? null;

                return [
                    'id' => $q->id, 'section' => $row['section'], 'type' => $q->type, 'format' => $q->format,
                    'stem_zh' => $q->stem_zh, 'stem_pinyin' => $q->stem_pinyin, 'prompt' => $q->text('prompt'),
                    'script' => $q->audio_script, 'audio' => $q->audio?->present(), 'options' => $q->options,
                    'response' => $a?->response,
                ] + ($done ? [
                    'answer' => $q->answer, 'is_correct' => (bool) $a?->is_correct, 'explanation' => $q->text('explanation'),
                ] : []);
            })->all(),
        ];
    }
}
