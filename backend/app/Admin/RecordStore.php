<?php

namespace App\Admin;

use App\Models\ContentReview;
use App\Models\ContentVersion;
use App\Models\ExampleSentence;
use App\Models\GrammarPoint;
use App\Models\Question;
use App\Models\ReadingArticle;
use App\Models\SpeakingPrompt;
use App\Models\Word;
use App\Models\WritingPrompt;
use App\Services\Audit;
use App\Services\Segmenter;
use App\Support\Pinyin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reads and writes any record described in Resources, with its translations, nested rows and versions. */
class RecordStore
{
    private const LINKABLE = ['word' => [Word::class, 'code'], 'grammar' => [GrammarPoint::class, 'code'], 'article' => [ReadingArticle::class, 'slug'], 'speaking' => [SpeakingPrompt::class, 'code'], 'writing' => [WritingPrompt::class, 'code']];

    /** Types whose translations live in their own table: [text column prefix => column]. */
    private const OWN_TRANSLATIONS = ['words', 'sentences', 'grammar'];

    public function __construct(private Segmenter $segmenter) {}

    public function find(string $key, int $id): Model
    {
        return Resources::get($key)['model']::findOrFail($id);
    }

    /** The full editable state: the same shape that save() accepts. */
    public function read(string $key, Model $m): array
    {
        $def = Resources::get($key);
        $m = $m->fresh();
        $out = ['id' => $m->id];
        foreach ($def['fields'] as [$name]) {
            $out[$name] = $m->getAttribute($name);
        }
        if (isset($def['text'])) {
            $m->load('translations');
            foreach (array_keys($def['text']) as $f) {
                $out['text'][$f] = in_array($key, self::OWN_TRANSLATIONS, true) ? $m->translations->pluck($f, 'locale')->all() : $m->text($f);
            }
        }
        foreach (array_keys($def['nested'] ?? []) as $n) {
            $out['nested'][$n] = $this->readNested($key, $n, $m);
        }

        return $out;
    }

    public function validate(string $key, array $data, ?int $id = null): array
    {
        $def = Resources::get($key);
        $rules = ['text' => 'array', 'nested' => 'array'];
        foreach ($def['fields'] as [$name, , $r]) {
            $rules[$name] = array_map(function ($rule) use ($id) {
                if ($id && is_string($rule) && str_starts_with($rule, 'unique:')) {
                    [$table, $col] = explode(',', substr($rule, 7));

                    return Rule::unique($table, $col)->ignore($id);
                }

                return $rule;
            }, is_array($r) ? $r : explode('|', $r));
        }
        foreach ($def['text'] ?? [] as $f => $type) {
            $rules["text.$f"] = 'array';
            foreach (config('cmbd.locales') as $l) {
                $need = in_array($l, $def['text_required'][$f] ?? [], true);
                $rules["text.$f.$l"] = [$need ? 'required' : 'nullable', 'string', 'max:'.($type === 'text' ? 500 : 50000)];
            }
        }
        foreach ($def['nested'] ?? [] as $n => $cols) {
            $rules["nested.$n"] = 'array|max:500';
            foreach ($cols as [$name, , $r]) {
                $rules["nested.$n.*.$name"] = $r;
            }
        }
        $v = Validator::make($data, $rules)->validate();
        if ($key === 'questions') {
            $this->checkQuestion($v);
        }

        return $v;
    }

    /** A question whose answer key points nowhere would mark every learner wrong. */
    private function checkQuestion(array $q): void
    {
        $n = count($q['options'] ?? []);
        $error = match ($q['type']) {
            'choice' => ! is_int($q['answer']) || $q['answer'] < 0 || $q['answer'] >= $n || $n < 2 ? 'Choice questions need two or more options, and the answer is the option number counted from 0.' : null,
            'order' => $n < 2 || ! is_string($q['answer']) || count_chars(Pinyin::plainText($q['answer']), 1) !== count_chars(Pinyin::plainText(implode('', array_column($q['options'], 'zh'))), 1) ? 'The answer must be the full sentence, made of exactly the given pieces.' : null,
            'text' => ! is_array($q['answer']) || $q['answer'] === [] ? 'Give a list of accepted answers.' : null,
        };
        if ($error) {
            throw ValidationException::withMessages(['answer' => $error]);
        }
    }

    public function save(string $key, array $data, ?int $id = null, bool $canPublish = false): Model
    {
        $def = Resources::get($key);
        $v = $this->validate($key, $data, $id);

        return DB::transaction(function () use ($key, $def, $v, $id, $canPublish) {
            $content = $def['content'] ?? false;
            $m = $id ? $def['model']::lockForUpdate()->findOrFail($id) : new $def['model'];
            if ($id && $content) {
                ContentVersion::updateOrCreate(
                    ['versionable_type' => $m->getMorphClass(), 'versionable_id' => $m->id, 'version' => $m->version],
                    ['snapshot' => $this->read($key, $m), 'user_id' => auth()->id(), 'created_at' => now()],
                );
                $m->version++;
                // Changed text has not been checked by anyone yet.
                $m->human_verified_at = $m->human_verified_by = null;
                if ($m->status === 'approved' || ($m->status === 'published' && ! $canPublish)) {
                    $m->status = 'review';
                }
            }
            $m->fill(collect($v)->except(['text', 'nested'])->all());
            if ($key === 'words') {
                $m->pinyin_search = Pinyin::normalise($m->pinyin);
            }
            if ($key === 'posts' && ! $m->exists) {
                $m->author_id = auth()->id();
            }
            $m->save();
            $this->writeText($key, $m, $v['text'] ?? []);
            foreach ($v['nested'] ?? [] as $n => $rows) {
                $this->writeNested($key, $n, $m, array_values($rows));
            }
            Audit::log($id ? 'content.updated' : 'content.created', $m, ['type' => $key]);
            Cache::forget('sitemap');
            Cache::forget('catalog-counts');

            return $m->refresh();
        });
    }

    private function writeText(string $key, Model $m, array $text): void
    {
        if (! in_array($key, self::OWN_TRANSLATIONS, true)) {
            foreach ($text as $f => $values) {
                $m->setText($f, $values);
            }

            return;
        }
        $byLocale = [];
        foreach ($text as $f => $values) {
            foreach ($values as $l => $x) {
                $byLocale[$l][$f] = $x;
            }
        }
        foreach ($byLocale as $l => $row) {
            if (array_filter($row, fn ($x) => trim((string) $x) !== '')) {
                $m->translations()->updateOrCreate(['locale' => $l], $row + ($key === 'grammar' ? ['explanation' => ''] : []));
            } else {
                $m->translations()->where('locale', $l)->delete();
            }
        }
        $m->unsetRelation('translations');
    }

    private function sentenceRow(ExampleSentence $s): array
    {
        $t = $s->translations->pluck('text', 'locale');

        return ['id' => $s->id, 'zh' => $s->simplified, 'pinyin' => $s->pinyin, 'bn' => $t['bn'] ?? '', 'en' => $t['en'] ?? ''];
    }

    private function readNested(string $key, string $n, Model $m): array
    {
        return match ("$key.$n") {
            'words.examples' => $m->sentences()->with('translations')->get()->map($this->sentenceRow(...))->all(),
            'words.related' => $m->related()->get()->map(fn ($w) => ['code' => $w->code, 'type' => $w->pivot->type])->all(),
            'grammar.examples' => $m->examples()->with('sentence.translations')->get()->map(fn ($e) => ['type' => $e->type] + $this->sentenceRow($e->sentence))->all(),
            'grammar.mistakes' => $m->mistakes()->get(['wrong', 'correct'])->map->only(['wrong', 'correct'])->all(),
            'grammar.related' => $m->related()->get()->map(fn ($g) => ['code' => $g->code])->all(),
            'articles.sentences' => $m->sentences()->with('translations')->get()->map(fn ($s) => ['id' => $s->id, 'speaker' => $s->speaker, 'zh' => $s->simplified, 'pinyin' => $s->pinyin, 'bn' => $s->text('text')['bn'] ?? '', 'en' => $s->text('text')['en'] ?? '', 'audio_file_id' => $s->audio_file_id])->all(),
            'lessons.contents' => $m->contents()->with('contentable')->get()->filter->contentable->map(fn ($c) => ['type' => $c->contentable_type, 'code' => $c->contentable->{self::LINKABLE[$c->contentable_type][1]}])->values()->all(),
            'tests.questions' => $m->testQuestions()->with('question')->get()->map(fn ($q) => ['code' => $q->question->code, 'section' => $q->section, 'points' => $q->points])->all(),
            'plans.prices' => $m->prices()->get()->map(fn ($p) => ['currency' => $p->currency, 'interval' => $p->interval, 'amount' => $p->amount_minor / 100, 'is_active' => $p->is_active])->all(),
        };
    }

    private function lookup(string $model, string $column, string $value, string $field): Model
    {
        return $model::where($column, $value)->first() ?? throw ValidationException::withMessages([$field => "Nothing found with code \"$value\"."]);
    }

    private function writeNested(string $key, string $n, Model $m, array $rows): void
    {
        switch ("$key.$n") {
            case 'words.examples':
                $m->sentences()->sync(collect($rows)->mapWithKeys(fn ($r, $i) => [$this->sentence($r, $m)->id => ['position' => $i]])->all());
                break;
            case 'grammar.examples':
                $m->examples()->delete();
                foreach ($rows as $i => $r) {
                    $m->examples()->updateOrCreate(['example_sentence_id' => $this->sentence($r, $m)->id, 'type' => $r['type']], ['position' => $i]);
                }
                break;
            case 'words.related':
                DB::table('word_relations')->where('word_id', $m->id)->delete();
                foreach ($rows as $r) {
                    $m->related()->syncWithoutDetaching([$this->lookup(Word::class, 'code', $r['code'], 'related')->id => ['type' => $r['type']]]);
                }
                break;
            case 'grammar.related':
                $m->related()->sync(collect($rows)->map(fn ($r) => $this->lookup(GrammarPoint::class, 'code', $r['code'], 'related')->id));
                break;
            case 'grammar.mistakes':
                $m->mistakes()->delete();
                $m->mistakes()->createMany($rows);
                break;
            case 'articles.sentences':
                $keep = [];
                $m->sentences()->update(['position' => DB::raw('position + 100000')]);
                foreach ($rows as $i => $r) {
                    $s = (isset($r['id']) ? $m->sentences()->find($r['id']) : null) ?? $m->sentences()->make();
                    $tokens = $s->simplified === $r['zh'] && $s->tokens ? $s->tokens : $this->segmenter->split($r['zh']);
                    $s->fill(['position' => $i + 1, 'speaker' => $r['speaker'] ?? null, 'simplified' => $r['zh'], 'pinyin' => $r['pinyin'], 'tokens' => $tokens, 'audio_file_id' => $r['audio_file_id'] ?? null])->save();
                    $s->setText('text', ['bn' => $r['bn'], 'en' => $r['en'] ?? null]);
                    $keep[] = $s->id;
                }
                $m->sentences()->whereNotIn('id', $keep)->delete();
                break;
            case 'lessons.contents':
                $m->contents()->delete();
                foreach ($rows as $i => $r) {
                    [$class, $col] = self::LINKABLE[$r['type']];
                    $m->contents()->updateOrCreate(['contentable_type' => $r['type'], 'contentable_id' => $this->lookup($class, $col, $r['code'], 'contents')->id], ['position' => $i]);
                }
                break;
            case 'tests.questions':
                $m->testQuestions()->delete();
                foreach ($rows as $i => $r) {
                    $m->testQuestions()->updateOrCreate(['question_id' => $this->lookup(Question::class, 'code', $r['code'], 'questions')->id], ['section' => $r['section'], 'points' => $r['points'], 'position' => $i + 1]);
                }
                break;
            case 'plans.prices':
                $m->prices()->update(['is_active' => false]);   // old payments still point at their price
                foreach ($rows as $r) {
                    $m->prices()->updateOrCreate(['currency' => $r['currency'], 'interval' => $r['interval']], ['amount_minor' => (int) round($r['amount'] * 100), 'is_active' => $r['is_active'] ?? true]);
                }
                break;
        }
    }

    private function sentence(array $r, Model $owner): ExampleSentence
    {
        $s = (isset($r['id']) ? ExampleSentence::find($r['id']) : null) ?? ExampleSentence::where('simplified', $r['zh'])->first()
            ?? new ExampleSentence(['code' => 'S-N'.strtoupper(uniqid()), 'kind' => 'vocabulary_example', 'level_id' => $owner->level_id, 'status' => 'draft']);
        $s->load('translations');
        $old = $this->sentenceRow($s);
        if (! $s->exists || $old['zh'] !== $r['zh'] || $old['pinyin'] !== $r['pinyin'] || $old['bn'] !== $r['bn'] || $old['en'] !== ($r['en'] ?? '')) {
            $s->fill(['simplified' => $r['zh'], 'pinyin' => $r['pinyin'], 'human_verified_at' => null, 'human_verified_by' => null])->save();
            foreach (['bn', 'en'] as $l) {
                if (! empty($r[$l])) {
                    $s->translations()->updateOrCreate(['locale' => $l], ['text' => $r[$l]]);
                }
            }
        }
        // New examples follow their owner, so publishing a word never leaves its examples invisible.
        if ($s->status === 'draft' && $owner->status === 'published') {
            $s->update(['status' => 'published']);
        }

        return $s;
    }

    /** Which permission each step needs. Steps not listed are not allowed. */
    private const FLOW = [
        'draft' => ['review' => 'content.edit'],
        'review' => ['approved' => 'content.review', 'draft' => 'content.edit'],
        'approved' => ['published' => 'content.publish', 'review' => 'content.review'],
        'published' => ['archived' => 'content.publish', 'review' => 'content.publish'],
        'archived' => ['draft' => 'content.edit'],
    ];

    public function nextSteps(Model $m, $user): array
    {
        return array_keys(array_filter(self::FLOW[$m->status] ?? [], fn ($p) => $user->hasPermission($p)));
    }

    public function move(Model $m, string $to, $user, ?string $note = null): Model
    {
        $permission = self::FLOW[$m->status][$to] ?? abort(422, "Content cannot go from {$m->status} to $to.");
        abort_unless($user->hasPermission($permission), 403, 'You do not have permission for this step.');

        return DB::transaction(function () use ($m, $to, $user, $note) {
            ContentReview::create(['reviewable_type' => $m->getMorphClass(), 'reviewable_id' => $m->id, 'reviewer_id' => $user->id, 'from_status' => $m->status, 'to_status' => $to, 'note' => $note, 'created_at' => now()]);
            $m->status = $to;
            if ($to === 'approved') {
                $m->human_verified_by = $user->id;
                $m->human_verified_at = now();
            }
            $m->save();
            if ($to === 'published') {
                $ids = match (true) {
                    $m instanceof Word => $m->sentences()->pluck('example_sentences.id'),
                    $m instanceof GrammarPoint => $m->examples()->pluck('example_sentence_id'),
                    default => collect(),
                };
                ExampleSentence::whereIn('id', $ids)->where('status', 'draft')->update(['status' => 'published']);
            }
            Audit::log("content.$to", $m, array_filter(['note' => $note]));
            Cache::forget('sitemap');
            Cache::forget('catalog-counts');

            return $m;
        });
    }

    /** For content that was published as a marked draft: a person has now checked it. */
    public function verify(Model $m, $user): void
    {
        abort_unless($user->hasPermission('content.review'), 403);
        ContentReview::create(['reviewable_type' => $m->getMorphClass(), 'reviewable_id' => $m->id, 'reviewer_id' => $user->id, 'from_status' => $m->status, 'to_status' => $m->status, 'note' => 'verified', 'created_at' => now()]);
        $m->forceFill(['human_verified_by' => $user->id, 'human_verified_at' => now()])->save();
        if ($m instanceof Word || $m instanceof GrammarPoint) {
            $m->translations()->update(['origin' => 'human_verified']);
        }
        Audit::log('content.verified', $m);
    }
}
