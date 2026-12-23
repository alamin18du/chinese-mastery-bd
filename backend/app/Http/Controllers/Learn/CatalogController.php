<?php

namespace App\Http\Controllers\Learn;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\BlogPost;
use App\Models\Bookmark;
use App\Models\Character;
use App\Models\Course;
use App\Models\ExampleSentence;
use App\Models\Faq;
use App\Models\Flashcard;
use App\Models\GrammarPoint;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Page;
use App\Models\PinyinUnit;
use App\Models\Plan;
use App\Models\Question;
use App\Models\ReadingArticle;
use App\Models\SpeakingPrompt;
use App\Models\Test;
use App\Models\Testimonial;
use App\Models\Topic;
use App\Models\UserProgress;
use App\Models\Word;
use App\Models\WritingPrompt;
use App\Models\WritingSubmission;
use App\Services\Entitlements;
use App\Services\Payments\GatewayRegistry;
use App\Services\Settings;
use App\Support\Pinyin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Everything visitors and learners read. Locked items show their title, never the paid part. */
class CatalogController extends Controller
{
    public function __construct(private Entitlements $access) {}

    private function page(Request $r, Builder $q, callable $present, int $default = 24): JsonResponse
    {
        $p = $q->paginate(min(100, max(1, $r->integer('per_page', $default))));

        return response()->json([
            'data' => $p->getCollection()->map($present)->values(),
            'meta' => ['page' => $p->currentPage(), 'pages' => $p->lastPage(), 'total' => $p->total(), 'per_page' => $p->perPage()],
        ]);
    }

    private function locked(Request $r, Model $m): bool
    {
        return ! $this->access->allows($r->user(), $m);
    }

    /** @return array<int, string> learner's status for a list of items */
    private function progress(Request $r, string $type, iterable $ids): array
    {
        return $r->user() ? UserProgress::where(['user_id' => $r->user()->id, 'trackable_type' => $type])->whereIn('trackable_id', $ids)->pluck('status', 'trackable_id')->all() : [];
    }

    public function bootstrap(Settings $settings): JsonResponse
    {
        $counts = Cache::remember('catalog-counts', 600, fn () => [
            'words' => Word::visible()->count(), 'grammar' => GrammarPoint::visible()->count(), 'characters' => Character::visible()->count(),
            'lessons' => Lesson::visible()->count(), 'sentences' => ExampleSentence::visible()->count(),
        ]);

        return response()->json([
            'settings' => $settings->public(), 'counts' => $counts,
            'levels' => Level::with('curriculum')->orderBy('number')->get()->map(fn ($l) => [
                'number' => $l->number, 'stage' => $l->stage, 'name' => $l->name, 'open' => $l->status === 'published',
                'counts' => $l->official_counts, 'curriculum' => $l->curriculum->name,
            ]),
            'faqs' => Faq::with('translations')->where('status', 'published')->orderBy('position')->get()->map(fn ($f) => ['question' => $f->text('question'), 'answer' => $f->text('answer')]),
            'testimonials' => Testimonial::where(['status' => 'published', 'consent_confirmed' => true])->latest()->limit(6)->get(['student_name', 'detail', 'quote']),
        ]);
    }

    public function announcements(Request $r): JsonResponse
    {
        $paid = $this->access->rank($r->user()) > 0;

        return response()->json(['data' => Announcement::with('translations')->where('status', 'published')
            ->whereIn('audience', ['all', $paid ? 'paid' : 'free'])
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('id')->limit(3)->get()->map(fn ($a) => ['id' => $a->id, 'title' => $a->text('title'), 'body' => $a->text('body')])]);
    }

    // ---- words -----------------------------------------------------------------------------------------------

    private function word(Word $w, Request $r): array
    {
        return [
            'id' => $w->id, 'hanzi' => $w->simplified, 'traditional' => $w->traditional, 'pinyin' => $w->pinyin, 'pos' => $w->parts_of_speech,
            'meaning' => $w->meanings(), 'level' => $w->level->number, 'audio' => $w->audio?->present(), 'locked' => $this->locked($r, $w),
        ];
    }

    private function wordQuery(): Builder
    {
        return Word::visible()->with('level', 'translations', 'audio');
    }

    public function words(Request $r): JsonResponse
    {
        $r->validate(['sort' => 'nullable|in:syllabus,pinyin,newest', 'level' => 'nullable|integer|between:1,9', 'mine' => 'nullable|in:saved,learning,known,weak']);
        $q = $this->wordQuery()->forLevel($r->integer('level') ?: null);
        if ($r->filled('topic')) {
            $q->whereHas('topics', fn ($t) => $t->where('topics.id', $r->integer('topic')));
        }
        if ($r->filled('pos')) {
            $q->whereJsonContains('parts_of_speech', $r->string('pos')->toString());
        }
        if ($r->filled('q')) {
            $this->search($q, $r->string('q')->trim()->limit(60, '')->toString());
        }
        if ($r->filled('mine') && $r->user()) {
            $uid = $r->user()->id;
            match ($r->input('mine')) {
                'saved' => $q->whereIn('id', Bookmark::where(['user_id' => $uid, 'bookmarkable_type' => 'word'])->select('bookmarkable_id')),
                'learning' => $q->whereIn('id', Flashcard::where('user_id', $uid)->where('interval_days', '<', 21)->select('word_id')),
                'known' => $q->whereIn('id', Flashcard::where('user_id', $uid)->where('interval_days', '>=', 21)->select('word_id')),
                'weak' => $q->whereIn('id', Flashcard::where('user_id', $uid)->where(fn ($x) => $x->where('lapses', '>=', 2)->orWhere('ease', '<', 2))->select('word_id')),
            };
        }
        match ($r->input('sort')) {
            'pinyin' => $q->orderBy('pinyin_search')->orderBy('sequence'),
            'newest' => $q->orderByDesc('id'),
            default => $q->orderBy('level_id')->orderBy('sequence'),
        };
        $saved = $r->user() ? Bookmark::where(['user_id' => $r->user()->id, 'bookmarkable_type' => 'word'])->pluck('bookmarkable_id')->flip() : collect();
        $cards = $r->user() ? Flashcard::where('user_id', $r->user()->id)->pluck('state', 'word_id') : collect();

        return $this->page($r, $q, fn ($w) => $this->word($w, $r) + ['saved' => $saved->has($w->id), 'card' => $cards[$w->id] ?? null], 30);
    }

    /** Hanzi, pinyin with or without tones, English or Bengali. Best matches first. */
    private function search(Builder $q, string $term): void
    {
        $like = addcslashes($term, '%_\\');
        $py = Pinyin::normalise($term);
        $latin = $py !== '' && ! preg_match('/[^\p{Latin}\p{Mn}\d\s\']/u', $term);
        $q->where(function ($x) use ($like, $py, $latin) {
            $x->where('simplified', 'like', "%$like%")->orWhere('traditional', 'like', "%$like%")
                ->orWhereHas('translations', fn ($t) => $t->where('meaning', 'like', "%$like%"));
            if ($latin) {
                $x->orWhere('pinyin_search', 'like', "$py%");
            }
        });
        $q->orderByRaw(
            'case when simplified = ? or traditional = ? then 0 when pinyin_search = ? then 1
             when exists (select 1 from word_translations t where t.word_id = words.id and (t.meaning = ? or t.meaning like ? or t.meaning like ? or t.meaning like ?)) then 2
             when simplified like ? then 3 when pinyin_search like ? then 4 else 5 end',
            [$term, $term, $latin ? $py : '-', $term, "to $like;%", "$like;%", "$like,%", "$like%", $latin ? "$py%" : '-'],
        );
    }

    public function randomWord(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->word($this->wordQuery()->forLevel($r->integer('level') ?: null)->inRandomOrder()->firstOrFail(), $r)]);
    }

    /** Word of the day (first) and the daily set. The same for everyone, chosen by date. */
    public function dailyWords(Request $r): JsonResponse
    {
        $level = $r->integer('level') ?: 1;
        $ids = Cache::remember("daily-words-$level-".now('Asia/Dhaka')->toDateString(), 86400, function () use ($level) {
            $all = Word::visible()->forLevel($level)->orderBy('sequence')->pluck('id')->all();
            mt_srand(crc32(now('Asia/Dhaka')->toDateString().$level));
            shuffle($all);
            mt_srand();

            return array_slice($all, 0, 10);
        });

        return response()->json(['data' => $this->wordQuery()->findMany($ids)->sortBy(fn ($w) => array_search($w->id, $ids))->values()->map(fn ($w) => $this->word($w, $r))]);
    }

    public function showWord(Request $r, int $id): JsonResponse
    {
        $w = $this->wordQuery()->with('sentences.translations', 'sentences.audio', 'related.translations', 'topics.translations', 'characters', 'source')->findOrFail($id);
        $locked = $this->locked($r, $w);
        $next = fn ($op, $dir) => Word::visible()->where('level_id', $w->level_id)->where('sequence', $op, $w->sequence)->orderBy('sequence', $dir)->value('id');
        $uid = $r->user()?->id;

        return response()->json(['data' => $this->word($w, $r) + [
            'sentences' => $locked ? [] : $w->sentences->where('status', 'published')->take(5)->map->present()->values(),
            'related' => $w->related->where('status', 'published')->map(fn ($x) => ['id' => $x->id, 'hanzi' => $x->simplified, 'pinyin' => $x->pinyin, 'meaning' => $x->meanings(), 'type' => $x->pivot->type])->values(),
            'topics' => $w->topics->map(fn ($t) => ['id' => $t->id, 'name' => $t->text('name')]),
            'characters' => $w->characters->pluck('hanzi')->sortBy(fn ($c) => mb_strpos($w->simplified, $c))->values(),
            'grammar' => $locked ? [] : GrammarPoint::visible()->with('translations')
                ->whereHas('examples.sentence', fn ($s) => $s->where('simplified', 'like', '%'.addcslashes($w->simplified, '%_\\').'%'))
                ->where('pattern', 'like', '%'.addcslashes($w->simplified, '%_\\').'%')->limit(4)->get()
                ->map(fn ($g) => ['id' => $g->id, 'pattern' => $g->pattern, 'title' => $g->translations->pluck('title', 'locale')]),
            'provenance' => $w->provenance(),
            'previous' => $next('<', 'desc'), 'next' => $next('>', 'asc'),
            'saved' => $uid && Bookmark::where(['user_id' => $uid, 'bookmarkable_type' => 'word', 'bookmarkable_id' => $w->id])->exists(),
            'card' => $uid ? Flashcard::where(['user_id' => $uid, 'word_id' => $w->id])->first(['id', 'state', 'due_at', 'interval_days', 'lapses']) : null,
        ]]);
    }

    public function topics(Request $r): JsonResponse
    {
        $q = Topic::with('translations', 'level')->withCount('words')->orderBy('id');
        if ($r->integer('level')) {
            $q->whereHas('level', fn ($l) => $l->where('number', $r->integer('level')));
        }

        return response()->json(['data' => $q->get()->map(fn ($t) => ['id' => $t->id, 'level' => $t->level->number, 'theme' => $t->text('theme'), 'name' => $t->text('name'), 'name_zh' => $t->name_zh, 'words' => $t->words_count])]);
    }

    // ---- characters ------------------------------------------------------------------------------------------

    public function characters(Request $r): JsonResponse
    {
        $q = Character::visible()->with('level', 'translations')->forLevel($r->integer('level') ?: null)->orderBy('level_id')->orderBy('sequence')
            ->select(['id', 'level_id', 'hanzi', 'pinyin', 'radical', 'stroke_count', 'access_rank', 'human_verified_at']);
        if ($r->filled('radical')) {
            $q->where('radical', $r->input('radical'));
        }
        if ($r->filled('q')) {
            $term = $r->string('q')->trim()->toString();
            $q->where(fn ($x) => $x->whereIn('hanzi', mb_str_split($term))->orWhereHas('translations', fn ($t) => $t->where('value', 'like', '%'.addcslashes($term, '%_\\').'%')));
        }

        return $this->page($r, $q, fn ($c) => ['id' => $c->id, 'hanzi' => $c->hanzi, 'pinyin' => $c->pinyin, 'radical' => $c->radical, 'strokes' => $c->stroke_count, 'level' => $c->level->number, 'meaning' => $c->text('meaning'), 'locked' => $this->locked($r, $c)], 60);
    }

    public function showCharacter(Request $r, string $hanzi): JsonResponse
    {
        $c = Character::visible()->with('level', 'translations', 'source', 'words.translations', 'words.level')->where('hanzi', $hanzi)->firstOrFail();
        $locked = $this->locked($r, $c);
        $next = fn ($op, $dir) => Character::visible()->where('level_id', $c->level_id)->where('sequence', $op, $c->sequence)->orderBy('sequence', $dir)->value('hanzi');

        return response()->json(['data' => [
            'id' => $c->id, 'hanzi' => $c->hanzi, 'pinyin' => $c->pinyin, 'radical' => $c->radical, 'strokes' => $c->stroke_count, 'level' => $c->level->number,
            'writing_level' => $c->writing_level, 'meaning' => $c->text('meaning'), 'locked' => $locked, 'stroke_data' => $locked ? null : $c->stroke_data,
            'words' => $c->words->where('status', 'published')->map(fn ($w) => ['id' => $w->id, 'hanzi' => $w->simplified, 'pinyin' => $w->pinyin, 'meaning' => $w->meanings(), 'level' => $w->level->number])->values(),
            'provenance' => $c->provenance(), 'previous' => $next('<', 'desc'), 'next' => $next('>', 'asc'),
            'status' => $this->progress($r, 'character', [$c->id])[$c->id] ?? null,
        ]]);
    }

    public function pinyin(): JsonResponse
    {
        return response()->json(['data' => PinyinUnit::with('translations')->orderBy('position')->get()->groupBy('kind')->map->map(fn ($p) => [
            'symbol' => $p->symbol, 'group' => $p->group, 'guide' => $p->text('guide'), 'name' => $p->text('name'), 'examples' => $p->examples,
        ])]);
    }

    // ---- grammar ---------------------------------------------------------------------------------------------

    public function grammar(Request $r): JsonResponse
    {
        $q = GrammarPoint::visible()->with('level', 'translations')->forLevel($r->integer('level') ?: null)->orderBy('level_id')->orderBy('sequence');
        if ($r->filled('category')) {
            $q->where('category', $r->input('category'));
        }
        if ($r->filled('q')) {
            $like = '%'.addcslashes($r->string('q')->trim()->toString(), '%_\\').'%';
            $q->where(fn ($x) => $x->where('pattern', 'like', $like)->orWhereHas('translations', fn ($t) => $t->where('title', 'like', $like)->orWhere('explanation', 'like', $like)));
        }
        $progress = $r->user() ? UserProgress::where(['user_id' => $r->user()->id, 'trackable_type' => 'grammar'])->pluck('status', 'trackable_id') : collect();

        return $this->page($r, $q, fn ($g) => [
            'id' => $g->id, 'pattern' => $g->pattern, 'title' => $g->translations->pluck('title', 'locale'), 'category' => $g->category, 'subcategory' => $g->subcategory,
            'level' => $g->level->number, 'locked' => $this->locked($r, $g), 'status' => $progress[$g->id] ?? null,
        ], 30);
    }

    public function showGrammar(Request $r, int $id): JsonResponse
    {
        $g = GrammarPoint::visible()->with('level', 'translations', 'mistakes', 'source', 'related.translations', 'examples.sentence.translations', 'examples.sentence.audio')->findOrFail($id);
        $locked = $this->locked($r, $g);
        $next = fn ($op, $dir) => GrammarPoint::visible()->where('sequence', $op, $g->sequence)->orderBy('sequence', $dir)->value('id');

        return response()->json(['data' => [
            'id' => $g->id, 'pattern' => $g->pattern, 'pinyin' => $g->pinyin, 'category' => $g->category, 'subcategory' => $g->subcategory, 'level' => $g->level->number, 'locked' => $locked,
            'title' => $g->translations->pluck('title', 'locale'), 'structure' => $g->translations->pluck('structure', 'locale'),
            'explanation' => $locked ? [] : $g->translations->pluck('explanation', 'locale'), 'usage_rules' => $locked ? [] : $g->translations->pluck('usage_rules', 'locale'),
            'examples' => $locked ? [] : $g->examples->filter(fn ($e) => $e->sentence->status === 'published')->map(fn ($e) => ['type' => $e->type] + $e->sentence->present())->values(),
            'mistakes' => $locked ? [] : $g->mistakes->map->only(['wrong', 'correct']),
            'related' => $g->related->map(fn ($x) => ['id' => $x->id, 'pattern' => $x->pattern, 'title' => $x->translations->pluck('title', 'locale')]),
            'practice' => $locked ? [] : Question::visible()->with('translations')->where(['questionable_type' => 'grammar', 'questionable_id' => $g->id])->get()
                ->map(fn ($q) => ['id' => $q->id, 'type' => $q->type, 'stem_zh' => $q->stem_zh, 'prompt' => $q->text('prompt'), 'options' => $q->options]),
            'provenance' => $g->provenance(), 'previous' => $next('<', 'desc'), 'next' => $next('>', 'asc'),
            'status' => $this->progress($r, 'grammar', [$g->id])[$g->id] ?? null,
        ]]);
    }

    // ---- courses ---------------------------------------------------------------------------------------------

    public function courses(Request $r): JsonResponse
    {
        $courses = Course::visible()->with('level', 'translations', 'lessons')->orderBy('position')->get();
        $done = $this->progress($r, 'lesson', $courses->flatMap(fn ($c) => $c->lessons->pluck('id')));

        return response()->json(['data' => $courses->map(fn ($c) => [
            'slug' => $c->slug, 'level' => $c->level->number, 'title' => $c->text('title'), 'summary' => $c->text('summary'), 'lessons' => $c->lessons->where('status', 'published')->count(),
            'counts' => $c->level->official_counts, 'completed' => $c->lessons->filter(fn ($l) => ($done[$l->id] ?? '') === 'completed')->count(),
        ])]);
    }

    public function showCourse(Request $r, string $slug): JsonResponse
    {
        $c = Course::visible()->with(['level', 'translations', 'lessons' => fn ($q) => $q->visible()->withCount('contents')->with('translations')])->where('slug', $slug)->firstOrFail();
        $done = $this->progress($r, 'lesson', $c->lessons->pluck('id'));

        return response()->json(['data' => [
            'slug' => $c->slug, 'level' => $c->level->number, 'title' => $c->text('title'), 'summary' => $c->text('summary'), 'counts' => $c->level->official_counts, 'exam' => $c->level->exam_spec,
            'lessons' => $c->lessons->map(fn ($l) => ['code' => $l->code, 'position' => $l->position, 'title' => $l->text('title'), 'items' => $l->contents_count, 'locked' => $this->locked($r, $l), 'status' => $done[$l->id] ?? null]),
        ]]);
    }

    public function showLesson(Request $r, string $code): JsonResponse
    {
        $l = Lesson::visible()->with('course.level', 'translations', 'contents', 'quiz')->where('code', $code)->firstOrFail();
        $locked = $this->locked($r, $l);
        $ids = $l->contents->groupBy('contentable_type')->map->pluck('contentable_id');
        $get = fn (string $type, Builder $q) => $q->visible()->whereIn('id', $ids[$type] ?? [])->get()->sortBy(fn ($m) => $ids[$type]->search($m->id))->values();
        $sib = fn ($op, $dir) => Lesson::visible()->where('course_id', $l->course_id)->where('position', $op, $l->position)->orderBy('position', $dir)->value('code');

        return response()->json(['data' => [
            'id' => $l->id, 'code' => $l->code, 'position' => $l->position, 'title' => $l->text('title'), 'level' => $l->course->level->number, 'course' => $l->course->slug,
            'locked' => $locked, 'status' => $this->progress($r, 'lesson', [$l->id])[$l->id] ?? null, 'quiz' => $l->quiz?->slug,
            'words' => $locked ? [] : $get('word', Word::with('level', 'translations', 'audio'))->map(fn ($w) => $this->word($w, $r)),
            'grammar' => $locked ? [] : $get('grammar', GrammarPoint::with('translations'))->map(fn ($g) => ['id' => $g->id, 'pattern' => $g->pattern, 'title' => $g->translations->pluck('title', 'locale')]),
            'articles' => $locked ? [] : $get('article', ReadingArticle::with('translations'))->map(fn ($a) => ['slug' => $a->slug, 'type' => $a->type, 'title_zh' => $a->title_zh, 'title' => $a->text('title')]),
            'speaking' => $locked ? [] : $get('speaking', SpeakingPrompt::with('translations'))->map(fn ($s) => ['id' => $s->id, 'question_zh' => $s->question_zh]),
            'writing' => $locked ? [] : $get('writing', WritingPrompt::with('translations'))->map(fn ($s) => ['id' => $s->id, 'title' => $s->text('title')]),
            'previous' => $sib('<', 'desc'), 'next' => $sib('>', 'asc'),
        ]]);
    }

    // ---- reading, listening, speaking, writing ---------------------------------------------------------------

    public function articles(Request $r): JsonResponse
    {
        $q = ReadingArticle::visible()->with('level', 'translations')->withCount('sentences')->forLevel($r->integer('level') ?: null)->orderBy('level_id')->orderBy('id');
        if ($r->filled('type')) {
            $q->whereIn('type', explode(',', $r->input('type')));
        }
        $done = $r->user() ? UserProgress::where(['user_id' => $r->user()->id, 'trackable_type' => 'article'])->where('skill', $r->input('type') === 'dialogue' ? 'listening' : 'reading')->pluck('status', 'trackable_id') : collect();

        return $this->page($r, $q, fn ($a) => ['slug' => $a->slug, 'type' => $a->type, 'level' => $a->level->number, 'title_zh' => $a->title_zh, 'title_pinyin' => $a->title_pinyin, 'title' => $a->text('title'), 'sentences' => $a->sentences_count, 'locked' => $this->locked($r, $a), 'status' => $done[$a->id] ?? null]);
    }

    public function showArticle(Request $r, string $slug): JsonResponse
    {
        $a = ReadingArticle::visible()->with('level', 'translations', 'source', 'sentences.translations', 'sentences.audio')->where('slug', $slug)->firstOrFail();
        $locked = $this->locked($r, $a);
        $wordIds = $a->sentences->flatMap(fn ($s) => array_filter(array_column($s->tokens ?? [], 'w')))->unique();
        $words = $locked ? collect() : Word::visible()->with('translations', 'level')->findMany($wordIds);

        return response()->json(['data' => [
            'id' => $a->id, 'slug' => $a->slug, 'type' => $a->type, 'level' => $a->level->number, 'title_zh' => $a->title_zh, 'title_pinyin' => $a->title_pinyin, 'title' => $a->text('title'), 'locked' => $locked,
            'sentences' => $a->sentences->take($locked ? 1 : 500)->map(fn ($s) => ['id' => $s->id, 'speaker' => $s->speaker, 'zh' => $s->simplified, 'pinyin' => $s->pinyin, 'tokens' => $s->tokens, 'text' => $s->text('text'), 'audio' => $s->audio?->present()]),
            'glossary' => $words->mapWithKeys(fn ($w) => [$w->id => ['hanzi' => $w->simplified, 'pinyin' => $w->pinyin, 'meaning' => $w->meanings(), 'level' => $w->level->number]]),
            'questions' => $locked ? [] : Question::visible()->with('translations')->where(['questionable_type' => 'article', 'questionable_id' => $a->id])->orderBy('id')->get()
                ->map(fn ($q) => ['id' => $q->id, 'type' => $q->type, 'stem_zh' => $q->stem_zh, 'prompt' => $q->text('prompt'), 'options' => $q->options]),
            'provenance' => $a->provenance(),
        ]]);
    }

    public function dictation(Request $r): JsonResponse
    {
        $items = ExampleSentence::visible()->with('translations', 'audio', 'level')->forLevel($r->integer('level') ?: 1)
            ->where('access_rank', '<=', $this->access->rank($r->user()))->whereRaw('char_length(simplified) between 4 and 16')->inRandomOrder()->limit(10)->get();

        return response()->json(['data' => $items->map->present(), 'locked' => $items->isEmpty()]);
    }

    public function speaking(Request $r): JsonResponse
    {
        return response()->json(['data' => SpeakingPrompt::visible()->with('level', 'translations')->forLevel($r->integer('level') ?: null)->orderBy('id')->get()->map(function ($s) use ($r) {
            $locked = $this->locked($r, $s);

            return ['id' => $s->id, 'level' => $s->level->number, 'locked' => $locked, 'question_zh' => $s->question_zh, 'question_pinyin' => $s->question_pinyin, 'question' => $s->text('question')]
                + ($locked ? [] : ['sample_zh' => $s->sample_zh, 'sample_pinyin' => $s->sample_pinyin, 'sample' => $s->text('sample')]);
        })]);
    }

    public function writing(Request $r): JsonResponse
    {
        $mine = $r->user() ? WritingSubmission::where('user_id', $r->user()->id)->pluck('body', 'writing_prompt_id') : collect();

        return response()->json(['data' => WritingPrompt::visible()->with('level', 'translations')->forLevel($r->integer('level') ?: null)->orderBy('id')->get()->map(function ($w) use ($r, $mine) {
            $locked = $this->locked($r, $w);

            return ['id' => $w->id, 'level' => $w->level->number, 'locked' => $locked, 'title' => $w->text('title'), 'suggested_length' => $w->suggested_length]
                + ($locked ? [] : ['task' => $w->text('task'), 'outline' => $w->text('outline'), 'keywords' => $w->keywords, 'model_zh' => $w->model_zh, 'model_pinyin' => $w->model_pinyin, 'model' => $w->text('model'), 'mine' => $mine[$w->id] ?? '']);
        })]);
    }

    // ---- tests, plans, pages ---------------------------------------------------------------------------------

    public function tests(Request $r): JsonResponse
    {
        $q = Test::visible()->with('level', 'translations')->withCount('testQuestions')->forLevel($r->integer('level') ?: null)->whereIn('kind', $r->filled('kind') ? [$r->input('kind')] : ['practice', 'mock'])->orderBy('level_id')->orderBy('id');

        return $this->page($r, $q, fn ($t) => $this->test($t, $r), 60);
    }

    private function test(Test $t, Request $r): array
    {
        return ['slug' => $t->slug, 'kind' => $t->kind, 'skill' => $t->skill, 'level' => $t->level->number, 'title' => $t->text('title'), 'minutes' => $t->duration_seconds ? intdiv($t->duration_seconds, 60) : null,
            'questions' => $t->random_count ?? $t->test_questions_count, 'pass_percent' => $t->pass_percent, 'locked' => $this->locked($r, $t)];
    }

    public function showTest(Request $r, string $slug): JsonResponse
    {
        $t = Test::visible()->with('level', 'translations')->withCount('testQuestions')->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => $this->test($t, $r) + [
            'exam' => $t->kind === 'mock' ? $t->level->exam_spec : null,
            'attempts' => $r->user() ? $t->attempts()->where(['user_id' => $r->user()->id, 'status' => 'submitted'])->latest('id')->limit(10)->get(['id', 'score', 'max_score', 'submitted_at']) : [],
        ]]);
    }

    public function plans(GatewayRegistry $gateways): JsonResponse
    {
        return response()->json([
            'data' => Plan::with(['translations', 'prices' => fn ($q) => $q->where('is_active', true)])->where('is_active', true)->orderBy('rank')->get()->map(fn ($p) => [
                'code' => $p->code, 'name' => $p->name, 'rank' => $p->rank, 'summary' => $p->text('summary'),
                'features' => array_map(fn ($v) => array_values(array_filter(array_map('trim', explode("\n", $v)))), $p->text('features')),
                'prices' => $p->prices->map(fn ($x) => ['id' => $x->id, 'currency' => $x->currency, 'interval' => $x->interval, 'amount' => $x->amount_minor])->values(),
            ]),
            'gateways' => ['BDT' => $gateways->available('BDT'), 'USD' => $gateways->available('USD')],
        ]);
    }

    public function posts(Request $r): JsonResponse
    {
        return $this->page($r, BlogPost::with('translations')->where('status', 'published')->where('published_at', '<=', now())->latest('published_at'),
            fn ($p) => ['slug' => $p->slug, 'published_at' => $p->published_at, 'title' => $p->text('title'), 'excerpt' => $p->text('excerpt')], 12);
    }

    public function showPost(string $slug): JsonResponse
    {
        $p = BlogPost::with('translations', 'author')->where(['slug' => $slug, 'status' => 'published'])->where('published_at', '<=', now())->firstOrFail();

        return response()->json(['data' => ['slug' => $p->slug, 'published_at' => $p->published_at, 'updated_at' => $p->updated_at, 'author' => $p->author?->name, 'title' => $p->text('title'), 'excerpt' => $p->text('excerpt'), 'body' => $p->text('body')]]);
    }

    public function showPage(string $slug): JsonResponse
    {
        $p = Page::with('translations')->where(['slug' => $slug, 'status' => 'published'])->firstOrFail();

        return response()->json(['data' => ['slug' => $p->slug, 'updated_at' => $p->updated_at, 'title' => $p->text('title'), 'body' => $p->text('body')]]);
    }

    public function sitemap(): JsonResponse
    {
        return response()->json(Cache::remember('sitemap', 3600, fn () => [
            'words' => Word::visible()->pluck('id'), 'grammar' => GrammarPoint::visible()->pluck('id'), 'characters' => Character::visible()->pluck('hanzi'),
            'articles' => ReadingArticle::visible()->pluck('slug'), 'courses' => Course::visible()->pluck('slug'), 'posts' => BlogPost::where('status', 'published')->where('published_at', '<=', now())->pluck('slug'),
        ]));
    }
}
