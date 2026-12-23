<?php

namespace App\Http\Controllers\Learn;

use App\Http\Controllers\Controller;
use App\Models\Test;
use App\Models\TestAttempt;
use App\Services\AttemptService;
use App\Services\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttemptController extends Controller
{
    public function __construct(private AttemptService $attempts, private Entitlements $access) {}

    public function start(Request $r, string $slug): JsonResponse
    {
        $test = Test::visible()->with('testQuestions')->where('slug', $slug)->firstOrFail();
        $this->access->require($r->user(), $test);

        return response()->json(['id' => $this->attempts->start($r->user(), $test)->id], 201);
    }

    private function mine(Request $r, int $id): TestAttempt
    {
        return TestAttempt::where('user_id', $r->user()->id)->findOrFail($id);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        $a = $this->mine($r, $id);
        if ($a->status === 'in_progress' && $a->isOver()) {
            $a = $this->attempts->submit($a);
        }

        return response()->json(['data' => $this->attempts->present($a)]);
    }

    public function answer(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['question_id' => 'required|integer', 'response' => 'present|nullable']);
        $x = $d['response'];
        abort_unless($x === null || is_int($x) || (is_string($x) && mb_strlen($x) <= 500) || (is_array($x) && count($x) <= 40 && array_filter($x, 'is_int') === $x), 422, 'That answer cannot be read.');
        $this->attempts->answer($this->mine($r, $id), $d['question_id'], $x);

        return response()->json(['ok' => true]);
    }

    public function submit(Request $r, int $id): JsonResponse
    {
        $a = $this->attempts->submit($this->mine($r, $id));

        return response()->json(['data' => $this->attempts->present($a->fresh())]);
    }

    public function history(Request $r): JsonResponse
    {
        $p = TestAttempt::with('test.translations', 'test.level')->where('user_id', $r->user()->id)->latest('id')->paginate(20);

        return response()->json(['data' => $p->getCollection()->map(fn ($a) => [
            'id' => $a->id, 'status' => $a->status, 'title' => $a->test->text('title'), 'kind' => $a->test->kind, 'level' => $a->test->level->number,
            'score' => $a->score, 'max_score' => $a->max_score, 'started_at' => $a->started_at, 'submitted_at' => $a->submitted_at,
        ]), 'meta' => ['page' => $p->currentPage(), 'pages' => $p->lastPage(), 'total' => $p->total()]]);
    }
}
