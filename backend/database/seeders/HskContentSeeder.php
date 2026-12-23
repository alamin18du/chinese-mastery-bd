<?php

namespace Database\Seeders;

use App\Models\ContentSource;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PinyinUnit;
use App\Models\ReadingArticle;
use App\Models\Topic;
use App\Services\Segmenter;
use App\Support\Pinyin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * HSK 3.0 levels 1–3 from the owner's chinese-mastery repository.
 * Word, character and grammar lists are the official syllabus. Bengali and English text and most examples are
 * drafts: they are published with human_verified_at empty, so the website marks them as not yet reviewed.
 */
class HskContentSeeder extends Seeder
{
    use ReadsData;

    /** Two syllabus examples look broken in the source. They stay unpublished until someone checks them. */
    private const DOUBTFUL = ['这就是儿子我学习汉语的学校。', '王老师我走进教室来了。'];

    public function run(): void
    {
        if (Curriculum::where('code', 'hsk-3.0-2025-11')->exists()) {
            return;
        }
        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $src = [];
        foreach ([
            'syllabus' => ['HSK 3.0 syllabus (HSK考试大纲, 2025-11)', 'https://github.com/ofou/hsk', 'MIT (repository). Syllabus by Chinese Testing International'],
            'project' => ['Chinese Mastery project draft', null, 'Owned by the project'],
            'cc-cedict' => ['CC-CEDICT', 'https://www.mdbg.net/chinese/dictionary?page=cc-cedict', 'CC BY-SA 4.0'],
            'makemeahanzi' => ['Make Me a Hanzi stroke data', 'https://github.com/skishore/makemeahanzi', 'Arphic Public License'],
        ] as $code => [$name, $url, $license]) {
            $src[$code] = ContentSource::create(compact('code', 'name', 'url', 'license'))->id;
        }
        $en = $this->json('en_sentences');
        $extra = $this->json('en_extra');
        $traditional = $this->json('traditional');

        $cur = Curriculum::create(['code' => 'hsk-3.0-2025-11', 'name' => 'HSK 3.0', 'standard' => 'HSK3.0', 'edition' => '2025-11', 'status' => 'published', 'is_default' => true, 'content_source_id' => $src['syllabus']]);
        $data = collect($this->json('hsk/levels'))->keyBy('level');
        $level = [];
        foreach (range(1, 9) as $n) {
            $level[$n] = Level::create(['curriculum_id' => $cur->id, 'number' => $n, 'stage' => (int) ceil($n / 3), 'name' => "HSK $n", 'status' => $n <= 3 ? 'published' : 'draft', 'official_counts' => $data[$n]['new'] ?? null, 'exam_spec' => $data[$n]['exam'] ?? null])->id;
        }

        // Lessons decide which plan opens their content.
        $lessonRank = fn (int $lvl, int $order) => match ($lvl) {
            1 => $order <= 5 ? 0 : 1, 2 => 1, default => 2
        };
        $lessons = $this->json('hsk/lessons');
        $rankOf = [];
        foreach ($lessons as $l) {
            $rankOf[$l['id']] = $lessonRank($l['level'], $l['order']);
        }

        $topics = [];
        foreach ($this->json('hsk/topics') as $t) {
            $id = $topics[$t['id']] = Topic::create(['level_id' => $level[$t['level']], 'code' => $t['id'], 'theme_zh' => $t['theme_zh'], 'name_zh' => $t['subtheme_zh'], 'items_zh' => $t['items_zh']])->id;
            $this->text('topic', $id, 'theme', ['bn' => $t['theme_bn'], 'en' => $t['theme_en']]);
            $this->text('topic', $id, 'name', ['bn' => $t['subtheme_bn'], 'en' => $t['subtheme_en']]);
        }
        foreach ($this->json('hsk/tasks') as $t) {
            $id = DB::table('communication_tasks')->insertGetId(['level_id' => $level[$t['level']], 'code' => $t['id'], 'type_zh' => $t['type_zh'], 'description_zh' => $t['description_zh']] + $this->meta($t, 0, $src));
            $this->text('task', $id, 'type', ['bn' => $t['type_bn']]);
            $this->text('task', $id, 'description', ['bn' => $t['description_bn']]);
        }

        // Words
        $vocab = $this->json('hsk/vocabulary');
        $this->insert('words', array_map(fn ($w) => [
            'curriculum_id' => $cur->id, 'level_id' => $level[$w['level']], 'code' => $w['id'], 'sequence' => $w['sequence'], 'simplified' => $w['hanzi'], 'traditional' => $traditional[$w['id']],
            'sense_number' => $w['sense_number'], 'pinyin' => $w['pinyin'], 'pinyin_search' => Pinyin::normalise($w['pinyin']), 'parts_of_speech' => $this->j($w['part_of_speech']),
        ] + $this->meta($w, $w['level'] - 1, $src), $vocab));
        $word = DB::table('words')->pluck('id', 'code')->all();
        $tr = $rel = $tw = [];
        foreach ($vocab as $w) {
            $id = $word[$w['id']];
            $tr[] = ['word_id' => $id, 'locale' => 'bn', 'meaning' => $w['meaning_bn'], 'origin' => 'ai_draft'];
            $tr[] = ['word_id' => $id, 'locale' => 'en', 'meaning' => $w['meaning_en'], 'origin' => 'supplementary'];
            foreach (array_unique($w['related_words']) as $r) {
                $rel[] = ['word_id' => $id, 'related_word_id' => $word[$r], 'type' => 'related'];
            }
            foreach (array_unique($w['topic_ids']) as $t) {
                $tw[] = ['topic_id' => $topics[$t], 'word_id' => $id];
            }
        }
        $this->insert('word_translations', $tr);
        $this->insert('word_relations', $rel);
        $this->insert('topic_word', $tw);

        // Example sentences. Digits left over from footnotes in the source are removed.
        $clean = fn (string $s) => preg_replace('/(?<=[呢才])\d/u', '', $s);
        $sentences = $this->json('hsk/sentences');
        $this->insert('example_sentences', array_map(fn ($s) => [
            'level_id' => $level[$s['level']], 'code' => $s['id'], 'kind' => $s['kind'], 'simplified' => $clean($s['zh']), 'pinyin' => preg_replace('/(?<=[a-zāáǎàēéěèíǐìīōóǒò])\d(?=[\s?？。.]|$)/u', '', $s['pinyin']),
        ] + ['status' => in_array($s['zh'], self::DOUBTFUL, true) ? 'draft' : 'published'] + $this->meta($s, $s['level'] - 1, $src), $sentences));
        $sentence = DB::table('example_sentences')->pluck('id', 'code')->all();
        $rows = [];
        foreach ($sentences as $s) {
            foreach (['bn' => $s['bn'], 'en' => $en[$s['zh']]] as $l => $t) {
                if ($t) {
                    $rows[] = ['example_sentence_id' => $sentence[$s['id']], 'locale' => $l, 'text' => $t, 'origin' => 'ai_draft'];
                }
            }
        }
        $this->insert('sentence_translations', $rows);
        $this->insert('sentence_word', $this->linkExamples($vocab, $sentences, $word, $sentence));

        // Characters with stroke data
        $strokes = $this->json('hsk/strokes');
        $chars = $this->json('hsk/characters');
        $this->insert('characters', array_map(fn ($c) => [
            'level_id' => $level[$c['level']], 'code' => $c['id'], 'sequence' => $c['sequence'], 'hanzi' => $c['hanzi'], 'pinyin' => $this->j($c['pinyin']), 'radical' => $c['radical'], 'stroke_count' => $c['stroke_count'],
            'writing_level' => $c['writing_level'], 'stroke_data' => $this->j($strokes[$c['hanzi']]),
        ] + $this->meta($c, $c['level'] - 1, $src), $chars));
        $char = DB::table('characters')->pluck('id', 'code')->all();
        $cw = [];
        foreach ($chars as $c) {
            $this->text('character', $char[$c['id']], 'meaning', ['bn' => $c['meaning_bn'], 'en' => $c['meaning_en']]);
            foreach (array_unique($c['vocabulary_ids']) as $v) {
                $cw[] = ['character_id' => $char[$c['id']], 'word_id' => $word[$v]];
            }
        }
        $this->insert('character_word', $cw);

        // Grammar
        $points = $this->json('hsk/grammar');
        $this->insert('grammar_points', array_map(fn ($g) => [
            'curriculum_id' => $cur->id, 'level_id' => $level[$g['level']], 'code' => $g['id'], 'sequence' => $g['sequence'], 'category' => $g['category_zh'], 'subcategory' => $g['subcategory_zh'] ?: null, 'pattern' => $g['pattern'],
        ] + $this->meta($g, $rankOf[$g['lesson_id']], $src), $points));
        $gram = DB::table('grammar_points')->pluck('id', 'code')->all();
        $gt = $ge = $gm = $gr = [];
        foreach ($points as $g) {
            $id = $gram[$g['id']];
            $gt[] = ['grammar_point_id' => $id, 'locale' => 'bn', 'title' => $g['title_bn'], 'explanation' => $g['explanation_bn'], 'structure' => $g['structure']];
            $gt[] = ['grammar_point_id' => $id, 'locale' => 'en', 'title' => null, 'explanation' => $g['explanation_en'], 'structure' => $extra['grammar_structure'][$g['id']]];
            foreach (array_values(array_unique($g['examples'])) as $i => $s) {
                $ge[] = ['grammar_point_id' => $id, 'example_sentence_id' => $sentence[$s], 'position' => $i, 'type' => in_array($s, $g['negative_examples'], true) ? 'negative' : (in_array($s, $g['question_examples'], true) ? 'question' : 'positive')];
            }
            foreach ($g['common_mistakes'] as $m) {
                $gm[] = ['grammar_point_id' => $id, 'wrong' => $m['wrong'], 'correct' => $m['right']];
            }
            foreach (array_unique($g['related_grammar']) as $r) {
                $gr[] = ['grammar_point_id' => $id, 'related_id' => $gram[$r]];
            }
        }
        $this->insert('grammar_translations', $gt);
        $this->insert('grammar_examples', $ge);
        $this->insert('grammar_mistakes', $gm);
        $this->insert('grammar_relations', $gr);

        // Reading passages and dialogues
        $article = [];
        $add = function (array $x, string $type, array $lines, ?string $titleEn) use ($level, $rankOf, $src, $word, $en, &$article) {
            $a = ReadingArticle::create(['level_id' => $level[$x['level']], 'slug' => strtolower($x['id']), 'type' => $type, 'title_zh' => $x['title_zh'], 'title_pinyin' => $x['title_pinyin']] + $this->meta($x, $rankOf[$x['lesson_id']], $src));
            $article[$x['id']] = $a->id;
            $this->text('article', $a->id, 'title', ['bn' => $x['title_bn'], 'en' => $titleEn]);
            foreach ($lines as $i => $s) {
                $tokens = isset($s['tokens']) ? array_map(fn ($t) => array_filter(['t' => $t[0], 'w' => isset($t[1][0]) ? $word[$t[1][0]] : null, 'p' => $t[2] ?? null, 'm' => $t[3] ?? null], fn ($v) => $v !== null), $s['tokens']) : null;
                $row = $a->sentences()->create(['position' => $i + 1, 'speaker' => $s['speaker'] ?? null, 'simplified' => $s['zh'], 'pinyin' => $s['pinyin'], 'tokens' => $tokens ?? app(Segmenter::class)->split($s['zh'])]);
                $this->text('article_sentence', $row->id, 'text', ['bn' => $s['bn'], 'en' => $s['en'] ?? $en[$s['zh']]]);
            }
        };
        foreach ($this->json('hsk/reading_passages') as $x) {
            $add($x, 'article', $x['sentences'], $x['title_en']);
        }
        foreach ($this->json('hsk/dialogues') as $i => $x) {
            $add($x, 'dialogue', $x['lines'], $extra['dialogues'][$i][0]);
        }

        // Speaking and writing prompts
        $speak = $write = [];
        foreach ($this->json('hsk/speaking') as $s) {
            $id = $speak[$s['lesson_id']][] = DB::table('speaking_prompts')->insertGetId(['level_id' => $level[$s['level']], 'code' => $s['id'], 'question_zh' => $s['question_zh'], 'question_pinyin' => $s['question_pinyin'], 'sample_zh' => $s['sample_zh'], 'sample_pinyin' => $s['sample_pinyin']] + $this->meta($s, $s['level'] - 1, $src));
            $this->text('speaking', $id, 'question', ['bn' => $s['question_bn'], 'en' => $en[$s['question_zh']]]);
            $this->text('speaking', $id, 'sample', ['bn' => $s['sample_bn'], 'en' => $en[$s['sample_zh']]]);
        }
        foreach ($this->json('hsk/writing_prompts') as $i => $w) {
            [$title, $task, $outline, $model] = $extra['writing'][$i];
            $id = $write[$w['lesson_id']][] = DB::table('writing_prompts')->insertGetId(['level_id' => $level[$w['level']], 'code' => $w['id'], 'keywords' => $this->j($w['keywords']), 'model_zh' => $w['model_zh'], 'model_pinyin' => $w['model_pinyin'], 'suggested_length' => $w['suggested_length']] + $this->meta($w, $w['level'] - 1, $src));
            $this->text('writing', $id, 'title', ['bn' => $w['title_bn'], 'en' => $title]);
            $this->text('writing', $id, 'task', ['bn' => $w['task_bn'], 'en' => $task]);
            $this->text('writing', $id, 'outline', ['bn' => implode("\n", $w['outline_bn']), 'en' => implode("\n", $outline)]);
            $this->text('writing', $id, 'model', ['bn' => $w['model_bn'], 'en' => $model]);
        }

        // Courses and lessons
        $courseText = [
            1 => [['bn' => 'HSK 1: শুরু থেকে চীনা', 'en' => 'HSK 1: Chinese from Zero'], ['bn' => 'পরিচয়, পরিবার, কেনাকাটা ও প্রতিদিনের সহজ কথা।', 'en' => 'Greetings, family, shopping and simple everyday talk.']],
            2 => [['bn' => 'HSK 2: দৈনন্দিন চীনা', 'en' => 'HSK 2: Everyday Chinese'], ['bn' => 'ভ্রমণ, স্বাস্থ্য, শখ ও মতামত জানানো।', 'en' => 'Travel, health, hobbies and saying what you think.']],
            3 => [['bn' => 'HSK 3: স্বচ্ছন্দ চীনা', 'en' => 'HSK 3: Confident Chinese'], ['bn' => 'কাজ, পড়াশোনা, পরিকল্পনা ও লম্বা কথোপকথন।', 'en' => 'Work, study, plans and longer conversations.']],
        ];
        $course = [];
        foreach ($courseText as $n => [$title, $summary]) {
            $c = $course[$n] = Course::create(['level_id' => $level[$n], 'slug' => "hsk-$n", 'position' => $n, 'status' => 'published', 'verification_status' => 'supplementary', 'content_source_id' => $src['project']]);
            $this->text('course', $c->id, 'title', $title);
            $this->text('course', $c->id, 'summary', $summary);
        }
        $links = [];
        foreach ($lessons as $l) {
            $m = Lesson::create(['course_id' => $course[$l['level']]->id, 'code' => $l['id'], 'position' => $l['order']] + $this->meta($l, $rankOf[$l['id']], $src));
            $this->text('lesson', $m->id, 'title', ['bn' => $l['title_bn'], 'en' => $l['title_en']]);
            $items = array_merge(
                array_map(fn ($x) => ['word', $word[$x]], $l['vocabulary_ids']), array_map(fn ($x) => ['grammar', $gram[$x]], $l['grammar_ids']),
                array_map(fn ($x) => ['article', $article[$x]], array_merge($l['dialogue_ids'], $l['reading_ids'])),
                array_map(fn ($x) => ['speaking', $x], $speak[$l['id']] ?? []), array_map(fn ($x) => ['writing', $x], $write[$l['id']] ?? []),
            );
            foreach ($items as $i => [$type, $id]) {
                $links[] = ['lesson_id' => $m->id, 'contentable_type' => $type, 'contentable_id' => $id, 'position' => $i];
            }
        }
        $this->insert('lesson_contents', $links);
        $this->pinyin($this->json('hsk/pinyin'), $extra['pinyin']);
        $this->flushText();
    }

    /** Up to five sentences for each word: its own example first, then others that really use it as a word. */
    private function linkExamples(array $vocab, array $sentences, array $word, array $sentence): array
    {
        $tokens = [];   // sentence code => set of words in it
        foreach ($vocab as $w) {
            $tokens[$w['example_sentence_id']] = array_flip($w['example_tokens'] ?? []);
        }
        $whole = array_filter($sentences, fn ($s) => $s['kind'] !== 'grammar_phrase' && ! in_array($s['zh'], self::DOUBTFUL, true));
        $rows = [];
        foreach ($vocab as $w) {
            $picked = [$w['example_sentence_id']];
            foreach ($whole as $s) {
                if (count($picked) === 5 || $s['level'] > max($w['level'], 2)) {
                    break;
                }
                $has = isset($tokens[$s['id']]) ? isset($tokens[$s['id']][$w['hanzi']]) : mb_strlen($w['hanzi']) > 1 && str_contains($s['zh'], $w['hanzi']);
                // Words that share characters but differ in reading (e.g. two senses of 得) keep only their own example.
                if ($has && ! $w['sense_number'] && ! in_array($s['id'], $picked, true)) {
                    $picked[] = $s['id'];
                }
            }
            foreach ($picked as $i => $s) {
                $rows[] = ['word_id' => $word[$w['id']], 'example_sentence_id' => $sentence[$s], 'position' => $i];
            }
        }

        return $rows;
    }

    private function pinyin(array $p, array $en): void
    {
        $n = 0;
        $add = function (string $kind, string $symbol, ?string $group, array $examples, array $guide, array $name = []) use (&$n) {
            $u = PinyinUnit::create(['kind' => $kind, 'symbol' => $symbol, 'group' => $group, 'position' => $n++, 'examples' => $examples]);
            $this->text('pinyin', $u->id, 'guide', $guide);
            $this->text('pinyin', $u->id, 'name', $name);
        };
        $ex = fn ($e) => ['zh' => $e['zh'], 'pinyin' => $e['pinyin'] ?? $e['py'], 'bn' => $e['bn']];
        foreach ($p['tones'] as $i => $t) {
            $add('tone', $t['mark'], (string) $t['n'], [$ex($t)], ['bn' => $t['how'], 'en' => $en['tones'][$i][1]], ['bn' => $t['name'], 'en' => $en['tones'][$i][0]]);
        }
        foreach ($p['sandhi'] as $i => $s) {
            $add('sandhi', (string) ($i + 1), null, array_map(fn ($e) => ['zh' => $e[0], 'pinyin' => $e[1], 'spoken' => $e[2]], $s['ex']), ['bn' => $s['how'], 'en' => $en['sandhi'][$i][1]], ['bn' => $s['rule'], 'en' => $en['sandhi'][$i][0]]);
        }
        foreach ($p['initials'] as $x) {
            $add('initial', $x['initial'], null, [$ex($x['example'])], ['bn' => $x['how_bn'], 'en' => $en['initials'][$x['initial']]]);
        }
        foreach ($p['finals'] as $i => $g) {
            foreach ($g['items'] as $x) {
                $add('final', $x['final'], $en['groups'][$i], [$ex($x['example'])], ['bn' => $x['how_bn'], 'en' => $en['finals'][$x['final']]]);
            }
        }
        $tips = ['s: tongue behind the teeth. sh: tongue tip curled back.', 'z and c are made near the teeth; zh and ch with the tongue curled back.', 'j, q and x: lips spread, tongue forward. zh, ch and sh: tongue back.', 'The difference is air: a sheet of paper held to your mouth moves for p, t and k, but not for b, d and g.', 'For ü the tongue sits as for "ee" while the lips are round.', 'For n air goes through the nose, for l through the mouth.', 'For -n the tongue tip touches the gum; for -ng the back of the tongue rises.'];
        foreach ($p['pairs'] as $i => $x) {
            $add('pair', $x['a'].' : '.$x['b'], null, array_map(fn ($w) => array_map($ex, $w), $x['words']), ['bn' => $x['tip'], 'en' => $tips[$i]]);
        }
    }
}
