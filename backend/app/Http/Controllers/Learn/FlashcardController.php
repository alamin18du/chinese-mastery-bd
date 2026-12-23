<?php

namespace App\Http\Controllers\Learn;

use App\Http\Controllers\Controller;
use App\Models\Flashcard;
use App\Models\FlashcardReview;
use App\Models\Lesson;
use App\Models\User;
use App\Models\Word;
use App\Services\Entitlements;
use App\Services\ProgressTracker;
use App\Services\Settings;
use App\Services\SrsScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FlashcardController extends Controller
{
    public function __construct(private SrsScheduler $srs, private ProgressTracker $progress, private Entitlements $access, private Settings $settings) {}

    /** Cards introduced since the learner's own midnight. */
    private function newToday(User $u): int
    {
        return FlashcardReview::where(['user_id' => $u->id, 'state_before' => 'new'])->where('reviewed_at', '>=', $this->progress->today($u)->utc())->count();
    }

    private function values(Flashcard $c): array
    {
        return ['state' => $c->state, 'step' => (int) $c->step, 'ease' => (float) $c->ease, 'interval_days' => (int) $c->interval_days, 'repetitions' => (int) $c->repetitions, 'lapses' => (int) $c->lapses];
    }

    public function queue(Request $r): JsonResponse
    {
        $u = $r->user();
        $due = $u->flashcards()->whereIn('state', ['learning', 'relearning', 'review'])->where('due_at', '<=', now());
        $newLeft = max(0, $u->profile->new_cards_per_day - $this->newToday($u));
        $with = ['word.translations', 'word.level', 'word.audio', 'word.sentences.translations', 'word.sentences.audio'];
        $cards = (clone $due)->with($with)->orderBy('due_at')->limit(30)->get();
        if ($cards->count() < 30 && $newLeft) {
            $cards = $cards->concat($u->flashcards()->with($with)->where('state', 'new')->orderBy('id')->limit(min($newLeft, 30 - $cards->count()))->get());
        }
        $now = CarbonImmutable::now();

        return response()->json([
            'due' => $due->count(), 'new_left' => min($newLeft, $u->flashcards()->where('state', 'new')->count()), 'total' => $u->flashcards()->count(),
            'next_due' => $u->flashcards()->whereNotNull('due_at')->where('due_at', '>', now())->min('due_at'),
            'cards' => $cards->map(fn ($c) => [
                'id' => $c->id, 'state' => $c->state, 'word_id' => $c->word_id, 'hanzi' => $c->word->simplified, 'pinyin' => $c->word->pinyin, 'meaning' => $c->word->meanings(), 'level' => $c->word->level->number,
                'audio' => $c->word->audio?->present(), 'example' => $c->word->sentences->first()?->present(), 'preview' => $this->srs->preview($this->values($c), $now),
            ])->values(),
        ]);
    }

    public function review(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['rating' => 'required|in:again,hard,good,easy', 'duration_ms' => 'nullable|integer|between:0,3600000']);
        $u = $r->user();
        $card = DB::transaction(function () use ($u, $id, $d) {
            $c = Flashcard::where('user_id', $u->id)->lockForUpdate()->findOrFail($id);
            abort_if($c->due_at?->isFuture(), 409, 'This card was already reviewed.');   // double tap, or two devices
            $before = $this->values($c);
            $n = $this->srs->next($before, $d['rating'], CarbonImmutable::now());
            $c->update($n + ['last_reviewed_at' => now()]);
            FlashcardReview::create([
                'flashcard_id' => $c->id, 'user_id' => $u->id, 'rating' => $d['rating'], 'state_before' => $before['state'], 'interval_before' => $before['interval_days'],
                'interval_after' => $n['interval_days'], 'ease_after' => $n['ease'], 'duration_ms' => $d['duration_ms'] ?? null, 'reviewed_at' => now(),
            ]);

            return $c;
        });
        $this->progress->activity($u, 1, 1);

        return response()->json(['state' => $card->state, 'due_at' => $card->due_at, 'interval_days' => $card->interval_days]);
    }

    /** Adds single words, a whole lesson, or the next unseen words of a level. */
    public function add(Request $r): JsonResponse
    {
        $d = $r->validate(['word_ids' => 'array|max:200', 'word_ids.*' => 'integer', 'lesson' => 'string', 'level' => 'integer|between:1,9', 'count' => 'integer|between:1,100']);
        $u = $r->user();
        $rank = $this->access->rank($u);
        $q = Word::visible()->where('access_rank', '<=', $rank)->whereNotIn('id', $u->flashcards()->select('word_id'));
        if (! empty($d['lesson'])) {
            $lesson = Lesson::visible()->where('code', $d['lesson'])->firstOrFail();
            $this->access->require($u, $lesson);
            $q->whereIn('id', $lesson->contents()->where('contentable_type', 'word')->select('contentable_id'));
        } elseif (! empty($d['level'])) {
            $q->forLevel($d['level'])->orderBy('sequence')->limit($d['count'] ?? 20);
        } else {
            $q->whereIn('id', $d['word_ids'] ?? []);
        }
        $ids = $q->pluck('id');
        $limit = $this->settings->get('flashcard_limits', [])[$rank] ?? null;   // plans without a limit have no entry
        $have = $u->flashcards()->count();
        if ($limit !== null && $have + $ids->count() > $limit) {
            $ids = $ids->take(max(0, $limit - $have));
            if ($ids->isEmpty()) {
                return response()->json(['message' => "Your plan holds $limit cards.", 'code' => 'plan_required', 'required_plan' => $rank === 0 ? 'basic' : 'premium'], 402);
            }
        }
        DB::table('flashcards')->insertOrIgnore($ids->map(fn ($id) => ['user_id' => $u->id, 'word_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());

        return response()->json(['added' => $ids->count(), 'total' => $u->flashcards()->count()], 201);
    }

    public function remove(Request $r, int $id): JsonResponse
    {
        $r->user()->flashcards()->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    public function stats(Request $r): JsonResponse
    {
        $u = $r->user();
        $today = $this->progress->today($u);
        $byRating = FlashcardReview::where('user_id', $u->id)->where('reviewed_at', '>=', now()->subDays(30))->groupBy('rating')->selectRaw('rating, count(*) n')->pluck('n', 'rating');

        return response()->json([
            'states' => $u->flashcards()->groupBy('state')->selectRaw('state, count(*) n')->pluck('n', 'state'),
            'mature' => $u->flashcards()->where('interval_days', '>=', 21)->count(),
            'reviewed_today' => FlashcardReview::where('user_id', $u->id)->where('reviewed_at', '>=', $today->utc())->count(),
            'ratings' => $byRating,
            'forecast' => collect(range(0, 6))->map(fn ($n) => ['day' => $today->addDays($n)->toDateString(), 'count' => $u->flashcards()->whereNotNull('due_at')
                ->when($n > 0, fn ($q) => $q->where('due_at', '>=', $today->addDays($n)->utc()))->where('due_at', '<', $today->addDays($n + 1)->utc())->count()]),
        ]);
    }
}
