<?php

namespace App\Http\Controllers\Learn;

use App\Http\Controllers\Controller;
use App\Models\Bookmark;
use App\Models\Certificate;
use App\Models\Character;
use App\Models\Course;
use App\Models\DailyActivity;
use App\Models\GrammarPoint;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Question;
use App\Models\ReadingArticle;
use App\Models\ReferralReward;
use App\Models\SpeakingPrompt;
use App\Models\SpeakingRecording;
use App\Models\TestAnswer;
use App\Models\TestAttempt;
use App\Models\User;
use App\Models\UserProgress;
use App\Models\Word;
use App\Models\WritingPrompt;
use App\Models\WritingSubmission;
use App\Services\AttemptService;
use App\Services\Entitlements;
use App\Services\ProgressTracker;
use App\Services\Settings;
use App\Support\Pinyin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LearnerController extends Controller
{
    private const TRACKABLE = ['lesson' => Lesson::class, 'word' => Word::class, 'grammar' => GrammarPoint::class, 'character' => Character::class, 'article' => ReadingArticle::class, 'speaking' => SpeakingPrompt::class, 'writing' => WritingPrompt::class];

    public function __construct(private ProgressTracker $progress, private Entitlements $access) {}

    public function dashboard(Request $r): JsonResponse
    {
        $u = $r->user()->load('profile.currentLevel');
        $level = $u->profile->currentLevel ?? Level::where('status', 'published')->orderBy('number')->first();
        $rank = $this->access->rank($u);
        $today = $this->progress->today($u);
        $activity = DailyActivity::where('user_id', $u->id)->where('day', '>=', $today->subDays(29)->toDateString())->get()->keyBy(fn ($d) => $d->day->toDateString());

        $done = fn (string $type, string $skill = '') => UserProgress::where(['user_id' => $u->id, 'trackable_type' => $type, 'status' => 'completed', 'skill' => $skill]);
        $inLevel = fn ($q) => $level ? $q->where('level_id', $level->id) : $q;
        $of = fn ($count, $total) => ['done' => $count, 'total' => $total];
        $articles = fn (array $types, string $skill) => $of(
            $done('article', $skill)->whereIn('trackable_id', $inLevel(ReadingArticle::visible())->whereIn('type', $types)->select('id'))->count(),
            $inLevel(ReadingArticle::visible())->whereIn('type', $types)->count(),
        );
        $course = $level ? Course::visible()->with(['translations', 'lessons' => fn ($q) => $q->visible()->with('translations')])->where('level_id', $level->id)->first() : null;
        $finished = $course ? $done('lesson')->whereIn('trackable_id', $course->lessons->pluck('id'))->pluck('trackable_id')->flip() : collect();
        $next = $course?->lessons->first(fn ($l) => ! $finished->has($l->id));

        return response()->json([
            'level' => $level?->number, 'streak' => $this->progress->streak($u),
            'goal' => ['target' => $u->profile->daily_goal, 'done' => (int) ($activity[$today->toDateString()]->activities ?? 0)],
            'due_cards' => $u->flashcards()->whereIn('state', ['learning', 'relearning', 'review'])->where('due_at', '<=', now())->count(),
            'cards' => $u->flashcards()->count(),
            'continue' => $next ? ['code' => $next->code, 'title' => $next->text('title'), 'position' => $next->position, 'locked' => $next->access_rank > $rank] : null,
            'course' => $course ? ['slug' => $course->slug, 'title' => $course->text('title')] + $of($finished->count(), $course->lessons->count()) : null,
            'progress' => [
                'vocabulary' => $of($u->flashcards()->where('state', 'review')->whereIn('word_id', $inLevel(Word::visible())->select('id'))->count(), $inLevel(Word::visible())->count()),
                'grammar' => $of($done('grammar')->whereIn('trackable_id', $inLevel(GrammarPoint::visible())->select('id'))->count(), $inLevel(GrammarPoint::visible())->count()),
                'reading' => $articles(['article', 'story'], 'reading'),
                'listening' => $articles(['dialogue'], 'listening'),
                'speaking' => $of($done('speaking')->whereIn('trackable_id', $inLevel(SpeakingPrompt::visible())->select('id'))->count(), $inLevel(SpeakingPrompt::visible())->count()),
                'characters' => $of($done('character')->whereIn('trackable_id', $inLevel(Character::visible())->select('id'))->count(), $inLevel(Character::visible())->count()),
            ],
            'recent_tests' => TestAttempt::with('test.translations')->where(['user_id' => $u->id, 'status' => 'submitted'])->latest('submitted_at')->limit(5)->get()
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->test->text('title'), 'score' => $a->score, 'max_score' => $a->max_score, 'submitted_at' => $a->submitted_at]),
            'week' => collect(range(6, 0))->map(fn ($n) => ['day' => $d = $today->subDays($n)->toDateString(), 'count' => (int) ($activity[$d]->activities ?? 0)]),
            'analytics' => $rank >= 2 ? $this->analytics($u, $today, $activity) : null,
        ]);
    }

    /** Part of Premium: thirty days of activity, memory retention and weak areas. */
    private function analytics(User $u, $today, $activity): array
    {
        $reviews = DB::table('flashcard_reviews')->where('user_id', $u->id)->where('state_before', 'review')->where('reviewed_at', '>=', now()->subDays(30))
            ->selectRaw("count(*) n, sum(rating <> 'again') ok")->first();
        $answers = fn () => TestAnswer::query()->join('test_attempts as t', 't.id', '=', 'test_answers.test_attempt_id')->join('questions as q', 'q.id', '=', 'test_answers.question_id')
            ->where('t.user_id', $u->id)->where('t.status', 'submitted')->where('t.submitted_at', '>=', now()->subDays(90));

        return [
            'month' => collect(range(29, 0))->map(fn ($n) => ['day' => $d = $today->subDays($n)->toDateString(), 'count' => (int) ($activity[$d]->activities ?? 0)]),
            'retention' => $reviews->n >= 10 ? (int) round($reviews->ok * 100 / $reviews->n) : null,
            'skills' => $answers()->groupBy('q.skill')->selectRaw('q.skill, count(*) total, sum(is_correct) correct')->get()->map(fn ($s) => ['skill' => $s->skill, 'total' => (int) $s->total, 'correct' => (int) $s->correct]),
            'weak_grammar' => $answers()->where('q.questionable_type', 'grammar')->join('grammar_points as g', 'g.id', '=', 'q.questionable_id')
                ->groupBy('g.id', 'g.pattern')->havingRaw('sum(is_correct = 0) > 0')->orderByRaw('sum(is_correct = 0) desc')->limit(6)
                ->selectRaw('g.id, g.pattern, count(*) total, sum(is_correct = 0) wrong')->get()->map(fn ($g) => ['id' => $g->id, 'pattern' => $g->pattern, 'wrong' => (int) $g->wrong, 'total' => (int) $g->total]),
            'weak_words' => $u->flashcards()->with('word.translations')->where(fn ($q) => $q->where('lapses', '>=', 2)->orWhere('ease', '<', 2))->orderByDesc('lapses')->limit(12)->get()
                ->map(fn ($c) => ['id' => $c->word_id, 'hanzi' => $c->word->simplified, 'pinyin' => $c->word->pinyin, 'meaning' => $c->word->meanings(), 'lapses' => $c->lapses]),
        ];
    }

    private function find(string $type, int $id)
    {
        abort_unless(isset(self::TRACKABLE[$type]), 422, 'Unknown item type.');

        return self::TRACKABLE[$type]::visible()->findOrFail($id);
    }

    public function saveProgress(Request $r): JsonResponse
    {
        $d = $r->validate(['type' => 'required|string', 'id' => 'required|integer', 'status' => 'required|in:learning,completed', 'percent' => 'nullable|integer|between:0,100', 'skill' => 'nullable|in:reading,listening']);
        $item = $this->find($d['type'], $d['id']);
        $this->access->require($r->user(), $item);
        $p = $this->progress->mark($r->user(), $item, $d['status'], $d['percent'] ?? 0, $d['skill'] ?? '');

        return response()->json(['status' => $p->status, 'percent' => $p->percent]);
    }

    public function toggleBookmark(Request $r): JsonResponse
    {
        $d = $r->validate(['type' => 'required|string', 'id' => 'required|integer']);
        $item = $this->find($d['type'], $d['id']);
        $key = ['user_id' => $r->user()->id, 'bookmarkable_type' => $item->getMorphClass(), 'bookmarkable_id' => $item->id];
        $saved = Bookmark::where($key)->delete() === 0;
        if ($saved) {
            Bookmark::create($key);
        }

        return response()->json(['saved' => $saved]);
    }

    /** Checks one practice question outside a test. The answer is sent back only now. */
    public function checkAnswer(Request $r, int $id, AttemptService $attempts): JsonResponse
    {
        $q = Question::visible()->with('translations', 'questionable')->whereIn('questionable_type', ['grammar', 'article'])->findOrFail($id);
        $this->access->require($r->user(), $q->questionable);
        $r->validate(['response' => 'present']);
        if ($r->user()) {
            $this->progress->activity($r->user());
        }

        return response()->json(['correct' => $attempts->isCorrect($q, $r->input('response')), 'answer' => $q->answer, 'explanation' => $q->text('explanation')]);
    }

    // ---- speaking and writing --------------------------------------------------------------------------------

    public function recordings(Request $r): JsonResponse
    {
        return response()->json(['data' => SpeakingRecording::where('user_id', $r->user()->id)->latest('id')->limit(100)->get()
            ->map(fn ($x) => ['id' => $x->id, 'prompt_id' => $x->speaking_prompt_id, 'match_percent' => $x->match_percent, 'transcript' => $x->transcript, 'created_at' => $x->created_at, 'url' => "/api/v1/me/recordings/{$x->id}/audio"])]);
    }

    public function storeRecording(Request $r, Settings $settings): JsonResponse
    {
        $d = $r->validate([
            'prompt_id' => 'required|integer', 'transcript' => 'nullable|string|max:500',
            'audio' => 'required|file|max:5120|mimetypes:audio/webm,video/webm,audio/ogg,audio/mp4,video/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a',
        ]);
        $prompt = SpeakingPrompt::visible()->findOrFail($d['prompt_id']);
        $this->access->require($r->user(), $prompt);
        $match = null;
        if (! empty($d['transcript']) && $this->access->rank($r->user()) >= (int) $settings->get('speech_match_min_rank', 3)) {
            similar_text(Pinyin::plainText($d['transcript']), Pinyin::plainText($prompt->sample_zh), $percent);
            $match = (int) round($percent);
        }
        $disk = config('cmbd.private_disk');
        $rec = SpeakingRecording::create([
            'user_id' => $r->user()->id, 'speaking_prompt_id' => $prompt->id, 'disk' => $disk, 'path' => $r->file('audio')->store('recordings/'.$r->user()->id, $disk),
            'mime' => $r->file('audio')->getMimeType(), 'size' => $r->file('audio')->getSize(), 'transcript' => $d['transcript'] ?? null, 'match_percent' => $match,
        ]);
        $this->progress->mark($r->user(), $prompt, 'completed');

        return response()->json(['id' => $rec->id, 'match_percent' => $match, 'url' => "/api/v1/me/recordings/{$rec->id}/audio"], 201);
    }

    public function playRecording(Request $r, int $id): StreamedResponse
    {
        $x = SpeakingRecording::where('user_id', $r->user()->id)->findOrFail($id);

        return Storage::disk($x->disk)->response($x->path, null, ['Content-Type' => $x->mime, 'Cache-Control' => 'private, no-store']);
    }

    public function deleteRecording(Request $r, int $id): JsonResponse
    {
        $x = SpeakingRecording::where('user_id', $r->user()->id)->findOrFail($id);
        Storage::disk($x->disk)->delete($x->path);
        $x->delete();

        return response()->json(['ok' => true]);
    }

    public function saveWriting(Request $r): JsonResponse
    {
        $d = $r->validate(['prompt_id' => 'required|integer', 'body' => 'required|string|max:3000']);
        $p = WritingPrompt::visible()->findOrFail($d['prompt_id']);
        $this->access->require($r->user(), $p);
        WritingSubmission::updateOrCreate(['user_id' => $r->user()->id, 'writing_prompt_id' => $p->id], ['body' => $d['body']]);
        $this->progress->mark($r->user(), $p, 'completed');

        return response()->json(['ok' => true]);
    }

    // ---- certificates and referrals --------------------------------------------------------------------------

    public function certificates(Request $r): JsonResponse
    {
        return response()->json(['data' => Certificate::with('course.translations', 'course.level')->where('user_id', $r->user()->id)->get()->map($this->certificate(...))]);
    }

    private function certificate(Certificate $c): array
    {
        return ['serial' => $c->serial, 'holder' => $c->holder_name, 'course' => $c->course->text('title'), 'level' => $c->course->level->number, 'issued_at' => $c->issued_at];
    }

    public function claimCertificate(Request $r): JsonResponse
    {
        $course = Course::visible()->with(['lessons' => fn ($q) => $q->visible()])->where('slug', $r->input('course'))->firstOrFail();
        $done = UserProgress::where(['user_id' => $r->user()->id, 'trackable_type' => 'lesson', 'status' => 'completed'])->whereIn('trackable_id', $course->lessons->pluck('id'))->count();
        abort_if($course->lessons->isEmpty() || $done < $course->lessons->count(), 422, 'Finish every lesson of the course first.');
        $c = Certificate::firstOrCreate(['user_id' => $r->user()->id, 'course_id' => $course->id], ['serial' => 'CMBD-'.Str::upper(Str::random(12)), 'holder_name' => $r->user()->name, 'issued_at' => now()]);

        return response()->json(['data' => $this->certificate($c->load('course.translations', 'course.level'))]);
    }

    /** Public check of a serial number. Shows only what is printed on the certificate. */
    public function verifyCertificate(string $serial): JsonResponse
    {
        return response()->json(['data' => $this->certificate(Certificate::with('course.translations', 'course.level')->where('serial', $serial)->firstOrFail())]);
    }

    public function referrals(Request $r, Settings $settings): JsonResponse
    {
        $u = $r->user();

        return response()->json([
            'code' => $u->referral_code, 'reward_days' => (int) $settings->get('referral_reward_days', 0), 'signed_up' => User::where('referred_by', $u->id)->count(),
            'rewarded' => ReferralReward::where('referrer_id', $u->id)->count(), 'days_earned' => (int) ReferralReward::where('referrer_id', $u->id)->sum('days'),
        ]);
    }
}
