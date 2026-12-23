<?php

namespace Database\Seeders;

use App\Models\ContentSource;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\Question;
use App\Models\Test;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Builds the question bank, lesson quizzes, practice sets and mock tests. The same input always gives the same bank. */
class QuestionBankSeeder extends Seeder
{
    use ReadsData;

    private array $rows = [];

    private array $texts = [];

    private array $level;

    private array $sources;

    public function run(): void
    {
        if (Question::exists()) {
            return;
        }
        DB::transaction(function () {
            $this->level = Level::pluck('id', 'number')->all();
            $this->sources = ContentSource::pluck('id', 'code')->all();
            mt_srand(20261223);
            $this->fromExercises();
            $this->fromExamBank();
            $this->fromArticles();
            $this->fromWords();
            $this->insert('questions', $this->rows);
            $ids = Question::pluck('id', 'code');
            foreach ($this->texts as [$code, $field, $values]) {
                $this->text('question', $ids[$code], $field, $values);
            }
            $this->tests();
            $this->flushText();
            mt_srand();
        });
    }

    private function q(string $code, int $lvl, string $skill, string $type, string $format, array $x, array $prompt = [], array $explanation = []): void
    {
        $this->rows[] = [
            'level_id' => $this->level[$lvl], 'code' => $code, 'skill' => $skill, 'type' => $type, 'format' => $format, 'stem_zh' => $x['zh'] ?? null, 'stem_pinyin' => $x['py'] ?? null,
            'audio_script' => isset($x['script']) ? $this->j($x['script']) : null, 'options' => isset($x['options']) ? $this->j($x['options']) : null, 'answer' => $this->j($x['answer']),
            'questionable_type' => $x['of'][0] ?? null, 'questionable_id' => $x['of'][1] ?? null,
        ] + $this->meta(['verification_status' => 'ai_draft'], $x['rank'] ?? $lvl - 1, $this->sources);
        $this->texts[] = [$code, 'prompt', $prompt];
        $this->texts[] = [$code, 'explanation', $explanation];
    }

    /** @return array{0: list<array>, 1: int} shuffled options and where the right one went */
    private function shuffle(array $options, int $answer): array
    {
        $order = array_keys($options);
        shuffle($order);

        return [array_map(fn ($i) => $options[$i], $order), array_search($answer, $order, true)];
    }

    private function fromExercises(): void
    {
        $en = $this->json('en_sentences');
        $notes = $this->json('en_extra')['error_prompts'];
        $grammar = DB::table('grammar_points')->get(['id', 'code', 'access_rank'])->keyBy('code');
        $words = DB::table('word_translations as b')->join('word_translations as e', fn ($j) => $j->on('e.word_id', '=', 'b.word_id')->where('e.locale', 'en'))->where('b.locale', 'bn')->pluck('e.meaning', 'b.meaning');
        foreach ($this->json('hsk/exercises') as $e) {
            $of = isset($e['grammar_ids'][0]) ? ['grammar', $grammar[$e['grammar_ids'][0]]->id] : [];
            $rank = $of ? $grammar[$e['grammar_ids'][0]]->access_rank : $e['level'] - 1;
            $why = isset($e['full_zh']) ? ['en' => "{$e['full_zh']}\n{$e['full_pinyin']}\n{$en[$e['full_zh']]}", 'bn' => "{$e['full_zh']}\n{$e['full_pinyin']}"] : [];
            if ($e['type'] === 'order') {
                [$pieces] = $this->shuffle(array_map(fn ($o) => ['zh' => $o], $e['options']), 0);
                $this->q($e['id'], $e['level'], 'grammar', 'order', 'order', ['options' => $pieces, 'answer' => implode('', $e['options']).($e['end'] ?? ''), 'of' => $of, 'rank' => $rank], ['bn' => $e['prompt_bn'], 'en' => $en[$e['full_zh']]], $why);

                continue;
            }
            $meaning = $e['type'] === 'multiple_choice';
            [$options, $answer] = $this->shuffle(array_map(fn ($o) => $meaning ? ['bn' => $o, 'en' => $words[$o] ?? $o] : ['zh' => $o], $e['options']), $e['answer']);
            $prompt = match ($e['type']) {
                'multiple_choice' => ['bn' => $e['prompt_bn'], 'en' => 'What does '.mb_substr($e['prompt_bn'], 0, mb_strpos($e['prompt_bn'], ' ')).' mean?'],
                'error' => ['bn' => $e['prompt_bn'], 'en' => $notes[$e['prompt_bn']]],
                default => ['bn' => $e['prompt_bn'], 'en' => $en[$e['full_zh']]],
            };
            $this->q($e['id'], $e['level'], $e['skill'], 'choice', $e['type'] === 'multiple_choice' ? 'meaning' : ($e['type'] === 'gap' ? 'grammar_gap' : $e['type']), ['zh' => $e['sentence_zh'] ?? null, 'options' => $options, 'answer' => $answer, 'of' => $of, 'rank' => $rank], $prompt, $why);
        }
    }

    private function fromExamBank(): void
    {
        $en = $this->json('en_sentences');
        $bank = $this->json('hsk/exam_bank');
        $sets = collect($bank)->whereIn('kind', ['pair', 'gap'])->groupBy(fn ($b) => "{$b['kind']}-{$b['level']}-{$b['set']}");
        foreach ($bank as $b) {
            $others = $sets["{$b['kind']}-{$b['level']}-{$b['set']}"] ?? collect();
            $others = $others->where('id', '!=', $b['id'])->values()->all();
            shuffle($others);
            if ($b['kind'] === 'pair') {
                [$o, $a] = $this->shuffle([['zh' => $b['b_zh'], 'py' => $b['b_py']], ...array_map(fn ($x) => ['zh' => $x['b_zh'], 'py' => $x['b_py']], array_slice($others, 0, 2))], 0);
                $listen = (int) $b['set'] <= 2;
                $this->q($b['id'], $b['level'], $listen ? 'listening' : 'reading', 'choice', 'pair', ['options' => $o, 'answer' => $a] + ($listen ? ['script' => [['t' => $b['a_zh']]]] : ['zh' => $b['a_zh'], 'py' => $b['a_py']]),
                    ['en' => 'Choose the best reply.', 'bn' => 'সবচেয়ে ঠিক উত্তরটি বেছে নিন।'], ['en' => "{$b['a_zh']} {$en[$b['a_zh']]}\n{$b['b_zh']} {$en[$b['b_zh']]}", 'bn' => "{$b['a_zh']} {$b['a_bn']}\n{$b['b_zh']} {$b['b_bn']}"]);
            } elseif ($b['kind'] === 'gap') {
                [$o, $a] = $this->shuffle([['zh' => $b['word'], 'py' => $b['word_py']], ...array_map(fn ($x) => ['zh' => $x['word'], 'py' => $x['word_py']], array_slice($others, 0, 3))], 0);
                $this->q($b['id'], $b['level'], 'reading', 'choice', 'gap', ['zh' => $b['gap_zh'], 'options' => $o, 'answer' => $a], ['en' => 'Choose the word that fits the gap.', 'bn' => 'ফাঁকা জায়গায় কোন শব্দটি বসবে?'], ['en' => "{$b['zh']}\n{$b['py']}\n{$en[$b['zh']]}", 'bn' => "{$b['zh']}\n{$b['py']}\n{$b['bn']}"]);
            } else {
                [$o, $a] = $this->shuffle($b['options'], 0);
                $talk = $b['kind'] === 'dialogue';
                $lines = $talk ? implode("\n", array_map(fn ($l) => "{$l['zh']}\n{$l['pinyin']}", $b['lines'])) : "{$b['zh']}\n{$b['py']}";
                $this->q($b['id'], $b['level'], $talk ? 'listening' : 'reading', 'choice', $b['kind'], ['options' => $o, 'answer' => $a] + ($talk
                    ? ['zh' => $b['q_zh'], 'py' => $b['q_py'], 'script' => array_map(fn ($l, $i) => ['s' => $i % 2 ? 'B' : 'A', 't' => $l['zh']], $b['lines'], array_keys($b['lines']))]
                    : ['zh' => $b['zh']."\n".$b['q_zh'], 'py' => $b['py']."\n".$b['q_py']]),
                    $talk ? ['en' => 'Listen to the conversation and answer.', 'bn' => 'কথোপকথন শুনে উত্তর দিন।'] : ['en' => 'Read the text and answer.', 'bn' => 'লেখাটি পড়ে উত্তর দিন।'], ['en' => $lines, 'bn' => "$lines\n{$b['bn']}"]);
            }
        }
    }

    private function fromArticles(): void
    {
        $x = $this->json('en_extra');
        $ids = DB::table('reading_articles')->get(['id', 'slug', 'access_rank'])->keyBy('slug');
        foreach ($this->json('hsk/dialogues') as $i => $d) {
            $a = $ids[strtolower($d['id'])];
            foreach ($d['questions'] as $n => $q) {
                $en = array_slice($x['dialogues'][$i], 1 + $n * 4, 4);
                [$o, $ans] = $this->shuffle(array_map(fn ($bn, $e) => ['bn' => $bn, 'en' => $e], $q['options'], array_slice($en, 1)), $q['answer']);
                $this->q("{$d['id']}-Q".($n + 1), $d['level'], 'listening', 'choice', 'passage', ['options' => $o, 'answer' => $ans, 'of' => ['article', $a->id], 'rank' => $a->access_rank], ['bn' => $q['q_bn'], 'en' => $en[0]]);
            }
        }
        foreach ($this->json('hsk/reading_passages') as $i => $r) {
            $a = $ids[strtolower($r['id'])];
            foreach ($r['questions'] as $n => $q) {
                [$o, $ans] = $this->shuffle(array_map(fn ($z) => ['zh' => $z], $q['options']), $q['answer']);
                $this->q("{$r['id']}-Q".($n + 1), $r['level'], 'reading', 'choice', 'passage', ['zh' => $q['q_zh'], 'options' => $o, 'answer' => $ans, 'of' => ['article', $a->id], 'rank' => $a->access_rank], ['bn' => $q['q_bn'], 'en' => $x['reading_questions'][$i][$n]]);
            }
        }
    }

    /** Four question types made from the word list itself. */
    private function fromWords(): void
    {
        $en = $this->json('en_sentences');
        $ids = DB::table('words')->pluck('id', 'code');
        $vocab = collect($this->json('hsk/vocabulary'));
        $gloss = fn ($w) => array_filter(array_map(fn ($s) => trim(preg_replace('/^to |\(.*?\)/u', '', $s)), preg_split('/[;,；，]/u', $w['meaning_en'].';'.$w['meaning_bn'])));
        $byLevel = $vocab->groupBy('level');
        foreach ($vocab as $w) {
            $mine = $gloss($w);
            // Wrong options must be clearly wrong: other word, other sound, no shared meaning, not a related word.
            $pool = $byLevel[$w['level']]->filter(fn ($x) => $x['hanzi'] !== $w['hanzi'] && $x['pinyin_plain'] !== $w['pinyin_plain'] && ! in_array($x['id'], $w['related_words'], true) && ! array_intersect($gloss($x), $mine));
            $same = $pool->filter(fn ($x) => array_intersect($x['part_of_speech'], $w['part_of_speech']))->values()->all();
            $same = count($same) >= 3 ? $same : $pool->values()->all();
            $pick = function (int $n) use ($same) {
                $k = (array) array_rand($same, $n);

                return array_map(fn ($i) => $same[$i], $k);
            };
            $of = ['word', $ids[$w['id']]];
            $why = ['en' => "{$w['hanzi']} {$w['pinyin']}: {$w['meaning_en']}", 'bn' => "{$w['hanzi']} {$w['pinyin']}: {$w['meaning_bn']}"];

            [$o, $a] = $this->shuffle(array_map(fn ($x) => ['bn' => $x['meaning_bn'], 'en' => $x['meaning_en']], [$w, ...$pick(3)]), 0);
            $this->q("{$w['id']}-MEAN", $w['level'], 'vocabulary', 'choice', 'meaning', ['zh' => $w['hanzi'], 'options' => $o, 'answer' => $a, 'of' => $of], ['en' => 'What does this word mean?', 'bn' => 'শব্দটির অর্থ কী?'], $why);

            [$o, $a] = $this->shuffle(array_map(fn ($x) => ['zh' => $x['hanzi']], [$w, ...$pick(2)]), 0);
            $this->q("{$w['id']}-HEAR", $w['level'], 'listening', 'choice', 'hear_word', ['script' => [['t' => $w['hanzi']]], 'options' => $o, 'answer' => $a, 'of' => $of], ['en' => 'Which word do you hear?', 'bn' => 'কোন শব্দটি শুনলেন?'], $why);

            [$o, $a] = $this->shuffle(array_map(fn ($x) => ['bn' => $x['example_bn'], 'en' => $en[$x['example_zh']]], [$w, ...$pick(2)]), 0);
            $this->q("{$w['id']}-SENT", $w['level'], 'listening', 'choice', 'hear_sentence', ['script' => [['t' => $w['example_zh']]], 'options' => $o, 'answer' => $a, 'of' => $of], ['en' => 'What does the sentence say?', 'bn' => 'বাক্যটির অর্থ কোনটি?'],
                ['en' => "{$w['example_zh']}\n{$w['example_pinyin']}\n{$en[$w['example_zh']]}", 'bn' => "{$w['example_zh']}\n{$w['example_pinyin']}\n{$w['example_bn']}"]);

            // Every word with the same sound and the same meaning is accepted as well.
            $answers = $vocab->filter(fn ($x) => $x['pinyin'] === $w['pinyin'] && ($x['id'] === $w['id'] || array_intersect($gloss($x), $mine)))->pluck('hanzi')->unique()->values()->all();
            $this->q("{$w['id']}-WRITE", $w['level'], 'writing', 'text', 'pinyin_to_hanzi', ['py' => $w['pinyin'], 'answer' => $answers, 'of' => $of], ['en' => "Write in characters: {$w['meaning_en']}", 'bn' => "হানজিতে লিখুন: {$w['meaning_bn']}"], $why);
        }
    }

    private function tests(): void
    {
        $src = $this->sources['project'];
        $make = function (array $attributes, array $title, array $questions = []) use ($src) {
            $t = Test::create($attributes + ['status' => 'published', 'verification_status' => 'supplementary', 'content_source_id' => $src]);
            $this->text('test', $t->id, 'title', $title);
            $this->insert('test_questions', array_map(fn ($q, $i) => ['test_id' => $t->id, 'question_id' => $q[0], 'section' => $q[1], 'position' => $i + 1, 'points' => 1], $questions, array_keys($questions)));
        };
        $skills = ['vocabulary' => ['Vocabulary', 'শব্দ'], 'grammar' => ['Grammar', 'ব্যাকরণ'], 'listening' => ['Listening', 'শোনা'], 'reading' => ['Reading', 'পড়া'], 'writing' => ['Writing', 'লেখা']];
        foreach ([1, 2, 3] as $n) {
            foreach ($skills as $skill => [$e, $b]) {
                $make(['level_id' => $this->level[$n], 'slug' => "hsk-$n-$skill-practice", 'kind' => 'practice', 'skill' => $skill, 'random_count' => 10, 'access_rank' => $n - 1], ['en' => "HSK $n $e practice", 'bn' => "HSK $n $b অনুশীলন"]);
            }
            $this->mocks($n, $make);
        }

        $questions = Question::get(['id', 'questionable_type', 'questionable_id', 'format', 'skill'])->groupBy(fn ($q) => $q->questionable_type.$q->questionable_id);
        foreach (Lesson::with('contents', 'course', 'translations')->get() as $l) {
            $title = DB::table('content_translations')->where(['translatable_type' => 'lesson', 'translatable_id' => $l->id, 'field' => 'title'])->pluck('value', 'locale');
            $words = $l->contents->where('contentable_type', 'word')->map(fn ($c) => $questions['word'.$c->contentable_id]->firstWhere('format', 'meaning')->id)->shuffle(mt_rand())->take(6);
            $grammar = $l->contents->where('contentable_type', 'grammar')->flatMap(fn ($c) => $questions['grammar'.$c->contentable_id] ?? [])->pluck('id')->shuffle(mt_rand())->take(6);
            $make(['level_id' => $l->course->level_id, 'lesson_id' => $l->id, 'slug' => 'quiz-'.strtolower($l->code), 'kind' => 'lesson', 'access_rank' => $l->access_rank], ['en' => "Quiz: {$title['en']}", 'bn' => "কুইজ: {$title['bn']}"],
                [...$words->map(fn ($id) => [$id, 'vocabulary'])->all(), ...$grammar->map(fn ($id) => [$id, 'grammar'])->all()]);
        }
    }

    /** Two mock tests a level, with the official number of questions and minutes for each section. */
    private function mocks(int $n, callable $make): void
    {
        $spec = collect(Level::find($this->level[$n])->exam_spec['sections'])->keyBy('section');
        $pool = Question::where('level_id', $this->level[$n])->orderBy('id')->get(['id', 'skill', 'format'])->groupBy(fn ($q) => $q->skill.'.'.$q->format)->map(fn ($g) => $g->pluck('id')->shuffle(mt_rand())->all())->all();
        $recipe = [
            'listening' => ['listening.hear_word' => 5, 'listening.pair' => 6, 'listening.dialogue' => 12, 'listening.hear_sentence' => 99],
            'reading' => ['reading.pair' => 6, 'reading.gap' => 9, 'reading.text' => 12, 'grammar.grammar_gap' => 99],
            'writing' => ['grammar.order' => 5, 'writing.pinyin_to_hanzi' => 99],
        ];
        // Written papers start with these formats; an equal share goes to each of the two tests.
        $half = array_map(fn ($ids) => intdiv(count($ids), 2), $pool);
        foreach ([1, 2] as $m) {
            $rows = [];
            foreach ($spec as $section => $s) {
                $left = $s['questions'];
                foreach ($recipe[$section] as $key => $max) {
                    $take = min($left, $max, $half[$key] ?? 0);
                    foreach (array_splice($pool[$key], 0, $take) as $id) {
                        $rows[] = [$id, $section];
                    }
                    $left -= $take;
                }
            }
            $make(['level_id' => $this->level[$n], 'slug' => "hsk-$n-mock-$m", 'kind' => 'mock', 'duration_seconds' => $spec->sum('minutes') * 60, 'access_rank' => $n === 1 && $m === 1 ? 0 : 2],
                ['en' => "HSK $n mock test $m", 'bn' => "HSK $n মক টেস্ট $m"], $rows);
        }
    }
}
