<?php

namespace App\Services;

use App\Admin\RecordStore;
use App\Admin\Resources;
use App\Models\ContentVersion;
use App\Models\Curriculum;
use App\Models\ExampleSentence;
use App\Models\GrammarPoint;
use App\Models\ImportBatch;
use App\Models\Level;
use App\Models\ReadingArticle;
use App\Models\Word;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Upload → checked preview → commit → rollback. Export writes the same columns that import reads. */
class Importer
{
    public const COLUMNS = [
        'words' => ['code', 'level', 'simplified', 'traditional', 'pinyin', 'part_of_speech', 'meaning_bn', 'meaning_en', 'example_zh', 'example_pinyin', 'example_bn', 'example_en'],
        'sentences' => ['code', 'level', 'simplified', 'pinyin', 'text_bn', 'text_en'],
        'grammar' => ['code', 'level', 'pattern', 'category', 'subcategory', 'title_bn', 'title_en', 'structure_bn', 'structure_en', 'explanation_bn', 'explanation_en', 'example_zh', 'example_pinyin', 'example_bn', 'example_en'],
        'articles' => ['slug', 'level', 'type', 'title_zh', 'title_bn', 'title_en', 'speaker', 'sentence_zh', 'sentence_pinyin', 'sentence_bn', 'sentence_en'],
        'questions' => ['code', 'level', 'skill', 'type', 'stem_zh', 'prompt_bn', 'prompt_en', 'option_1', 'option_2', 'option_3', 'option_4', 'answer', 'explanation_bn', 'explanation_en'],
    ];

    private const REQUIRED = [
        'words' => ['level', 'simplified', 'pinyin', 'meaning_bn', 'meaning_en'], 'sentences' => ['level', 'simplified', 'pinyin', 'text_bn'], 'grammar' => ['level', 'pattern', 'category', 'explanation_bn', 'explanation_en'],
        'articles' => ['slug', 'level', 'title_zh', 'sentence_zh', 'sentence_pinyin', 'sentence_bn'], 'questions' => ['code', 'level', 'skill', 'type', 'answer'],
    ];

    private const MAX_ROWS = 10000;

    public function __construct(private RecordStore $store) {}

    public function preview(string $type, UploadedFile $file, int $userId): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('imports', uniqid('', true).'.'.$ext, config('cmbd.private_disk'));
        $batch = ImportBatch::create(['user_id' => $userId, 'type' => $type, 'filename' => mb_substr($file->getClientOriginalName(), 0, 200), 'path' => $path, 'status' => 'previewed']);
        $a = $this->analyse($type, $path);
        $batch->update(['total_rows' => count($a['rows']), 'valid_rows' => count($a['rows']) - count($a['errors']), 'duplicate_rows' => count(array_filter($a['rows'], fn ($r) => $r['existing'])), 'error_rows' => count($a['errors']), 'errors' => array_slice($a['errors'], 0, 500, true)]);

        return ['batch' => $batch->refresh(), 'columns' => self::COLUMNS[$type], 'sample' => array_map(fn ($r) => ['line' => $r['line'], 'values' => $r['raw'], 'duplicate' => (bool) $r['existing'], 'errors' => $a['errors'][$r['line']] ?? []], array_slice($a['rows'], 0, 50))];
    }

    /** @return array{rows: list<array>, errors: array<int, list<string>>} */
    private function analyse(string $type, string $path): array
    {
        set_time_limit(600);
        $levels = Level::whereHas('curriculum', fn ($q) => $q->where('is_default', true))->pluck('id', 'number');
        $curriculum = Curriculum::where('is_default', true)->value('id');
        $rows = $errors = $seen = [];
        foreach ($this->read($type, $path) as $line => $raw) {
            $problems = [];
            foreach (self::REQUIRED[$type] as $c) {
                if ($raw[$c] === '') {
                    $problems[] = "$c is empty";
                }
            }
            if ($raw['level'] !== '' && ! isset($levels[(int) $raw['level']])) {
                $problems[] = 'level does not exist in the current curriculum';
            }
            // "code" is optional. It tells apart words that share hanzi and pinyin but differ in meaning.
            $identity = ($raw['code'] ?? '') !== '' ? $raw['code'] : match ($type) {
                'words' => $raw['simplified'].'|'.$raw['pinyin'], 'sentences' => $raw['simplified'], 'grammar' => $raw['level'].'|'.$raw['pattern'], 'questions' => '', 'articles' => $raw['slug'],
            };
            if ($type !== 'articles' && isset($seen[$identity])) {
                $problems[] = "same as line {$seen[$identity]}";
            }
            $seen[$identity] ??= $line;
            $payload = $existing = null;
            if (! $problems) {
                $level = $levels[(int) $raw['level']];
                $existing = $this->existing($type, $raw, $level);
                $payload = $this->payload($type, $raw, $level, $curriculum, $existing);
                if ($type !== 'articles') {
                    try {
                        $this->store->validate($type, $payload, $existing);
                    } catch (ValidationException $e) {
                        $problems = array_merge(...array_values($e->errors()));
                    }
                }
            }
            if ($problems) {
                $errors[$line] = $problems;
            }
            $rows[] = compact('line', 'raw', 'payload', 'existing');
        }
        abort_if($rows === [], 422, 'The file has no rows.');

        return compact('rows', 'errors');
    }

    private function read(string $type, string $path): \Generator
    {
        // The parser needs a real file, also when storage is remote.
        $tmp = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($tmp, Storage::disk(config('cmbd.private_disk'))->get($path));
        $reader = str_ends_with($path, '.xlsx') ? new XlsxReader : new CsvReader;
        try {
            $reader->open($tmp);
            foreach ($reader->getSheetIterator() as $sheet) {
                $head = null;
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $cells = array_map(fn ($c) => trim($c instanceof \DateTimeInterface ? $c->format('Y-m-d') : (string) $c), $row->toArray());
                    if ($head === null) {
                        $head = array_map(fn ($h) => strtolower(preg_replace('/^\x{FEFF}/u', '', $h)), $cells);
                        $missing = array_diff(self::REQUIRED[$type], $head);
                        abort_if($missing !== [], 422, 'These columns are missing: '.implode(', ', $missing));

                        continue;
                    }
                    if (implode('', $cells) === '') {
                        continue;
                    }
                    abort_if($line > self::MAX_ROWS + 1, 422, 'A file can hold '.self::MAX_ROWS.' rows. Split it into parts.');
                    $values = array_combine($head, array_slice(array_pad($cells, count($head), ''), 0, count($head)));
                    // Undo the guard that export puts before spreadsheet formula signs.
                    yield $line => array_map(fn ($v) => preg_replace("/^'(?=[=+@\\-])/", '', $v), array_intersect_key($values, array_flip(self::COLUMNS[$type])) + array_fill_keys(self::COLUMNS[$type], ''));
                }
                break;   // first sheet only
            }
        } catch (OpenSpoutException) {
            abort(422, 'The file could not be read. Save it as .xlsx or as CSV in UTF-8.');
        } finally {
            $reader->close();
            unlink($tmp);
        }
    }

    private function existing(string $type, array $r, int $level): ?int
    {
        $class = Resources::get($type)['model'];
        if (($r['code'] ?? '') !== '') {
            return $class::where('code', $r['code'])->value('id');
        }

        return match ($type) {
            // The accent-insensitive column rule would treat mā and má as equal, so compare exactly.
            'words' => Word::where('simplified', $r['simplified'])->whereRaw('pinyin = ? collate utf8mb4_bin', [$r['pinyin']])->value('id'),
            'sentences' => ExampleSentence::where('simplified', $r['simplified'])->value('id'),
            'grammar' => GrammarPoint::where(['pattern' => $r['pattern'], 'level_id' => $level])->value('id'),
            'articles' => ReadingArticle::where('slug', $r['slug'])->value('id'),
            'questions' => null,
        };
    }

    private function payload(string $type, array $r, int $level, int $curriculum, ?int $existing): array
    {
        $base = $existing ? $this->store->read($type, $this->store->find($type, $existing)) : ['access_rank' => 0, 'verification_status' => 'supplementary'];
        $code = fn (string $p) => $base['code'] ?? (($r['code'] ?? '') !== '' ? $r['code'] : null) ?? $p.'-'.strtoupper(substr(sha1(json_encode($r)), 0, 10));
        $text = fn (string $f) => ['bn' => $r["{$f}_bn"] ?? '', 'en' => $r["{$f}_en"] ?? ''] + ($base['text'][$f] ?? []);
        $example = $r['example_zh'] ?? '' ? [['zh' => $r['example_zh'], 'pinyin' => $r['example_pinyin'], 'bn' => $r['example_bn'], 'en' => $r['example_en']]] : [];
        $addExample = function (array $old, array $extra = []) use ($example) {
            $has = array_column($old, 'zh');

            return array_merge($old, array_map(fn ($e) => $extra + $e, array_filter($example, fn ($e) => ! in_array($e['zh'], $has, true))));
        };

        return match ($type) {
            'words' => ['code' => $code('V'), 'curriculum_id' => $curriculum, 'level_id' => $level, 'sequence' => $base['sequence'] ?? 0, 'simplified' => $r['simplified'], 'traditional' => $r['traditional'] ?: null, 'pinyin' => $r['pinyin'],
                'parts_of_speech' => array_values(array_filter(array_map('trim', explode(',', $r['part_of_speech'])))), 'text' => ['meaning' => $text('meaning')], 'nested' => ['examples' => $addExample($base['nested']['examples'] ?? []), 'related' => $base['nested']['related'] ?? []]] + $base,
            'sentences' => ['code' => $code('S'), 'level_id' => $level, 'kind' => 'vocabulary_example', 'simplified' => $r['simplified'], 'pinyin' => $r['pinyin'], 'text' => ['text' => $text('text')]] + $base,
            'grammar' => ['code' => $code('G'), 'curriculum_id' => $curriculum, 'level_id' => $level, 'sequence' => $base['sequence'] ?? 0, 'pattern' => $r['pattern'], 'category' => $r['category'], 'subcategory' => $r['subcategory'] ?: null,
                'text' => ['title' => $text('title'), 'structure' => $text('structure'), 'explanation' => $text('explanation')], 'nested' => ['examples' => $addExample($base['nested']['examples'] ?? [], ['type' => 'positive'])] + ($base['nested'] ?? [])] + $base,
            'articles' => ['slug' => $r['slug'], 'level_id' => $level, 'type' => $r['type'] ?: 'article', 'title_zh' => $r['title_zh'], 'text' => ['title' => $text('title')]] + $base,
            'questions' => ['level_id' => $level, 'code' => $r['code'], 'skill' => $r['skill'], 'type' => $r['type'], 'stem_zh' => $r['stem_zh'] ?: null,
                // Options that did not change keep their translations, which a single column cannot carry.
                'options' => array_map(fn ($o, $i) => in_array($o, $base['options'][$i] ?? [], true) ? $base['options'][$i] : ['zh' => $o], $filled = array_values(array_filter([$r['option_1'], $r['option_2'], $r['option_3'], $r['option_4']], fn ($o) => $o !== '')), array_keys($filled)),
                // In the file the answer to a choice question is 1–4, as people count.
                'answer' => match ($r['type']) {
                    'choice' => ctype_digit($r['answer']) ? (int) $r['answer'] - 1 : -1, 'text' => array_map('trim', explode('|', $r['answer'])), default => $r['answer']
                },
                'text' => ['prompt' => $text('prompt'), 'explanation' => $text('explanation')]] + $base,
        };
    }

    /** @param 'skip'|'update' $duplicates */
    public function commit(ImportBatch $batch, string $duplicates): ImportBatch
    {
        return DB::transaction(function () use ($batch, $duplicates) {
            $batch = ImportBatch::lockForUpdate()->findOrFail($batch->id);
            abort_unless($batch->status === 'previewed', 409, 'This file was already imported.');
            $a = $this->analyse($batch->type, $batch->path);   // checked again: the data may have changed since the preview
            $rows = array_filter($a['rows'], fn ($r) => ! isset($a['errors'][$r['line']]));
            if ($batch->type === 'articles') {
                $rows = $this->groupArticles($rows);
            }
            $created = $updated = [];
            foreach ($rows as $r) {
                if ($r['existing'] && $duplicates === 'skip') {
                    continue;
                }
                $before = $r['existing'] ? $this->store->find($batch->type, $r['existing'])->version : null;
                $m = $this->store->save($batch->type, $r['payload'], $r['existing']);
                $before ? $updated[] = ['id' => $m->id, 'version' => $before] : $created[] = $m->id;
            }
            $batch->update(['status' => 'committed', 'created_records' => $created, 'updated_records' => $updated, 'errors' => $a['errors'], 'error_rows' => count($a['errors'])]);
            Audit::log('import.committed', $batch, ['created' => count($created), 'updated' => count($updated)]);

            return $batch;
        });
    }

    /** An article is spread over many lines that share a slug. */
    private function groupArticles(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $x = $r['raw'];
            $out[$x['slug']] ??= $r;
            $out[$x['slug']]['lines'][] = ['speaker' => $x['speaker'] ?: null, 'zh' => $x['sentence_zh'], 'pinyin' => $x['sentence_pinyin'], 'bn' => $x['sentence_bn'], 'en' => $x['sentence_en']];
        }
        foreach ($out as &$a) {
            $a['payload']['nested']['sentences'] = $a['lines'];
        }

        return $out;
    }

    public function rollback(ImportBatch $batch): ImportBatch
    {
        return DB::transaction(function () use ($batch) {
            $batch = ImportBatch::lockForUpdate()->findOrFail($batch->id);
            abort_unless($batch->status === 'committed', 409, 'Only an import that was applied can be undone.');
            $class = Resources::get($batch->type)['model'];
            foreach ($batch->updated_records ?? [] as $u) {
                $m = $class::find($u['id']);
                $v = $m ? ContentVersion::where(['versionable_type' => $m->getMorphClass(), 'versionable_id' => $m->id, 'version' => $u['version']])->first() : null;
                if ($v) {
                    $this->store->save($batch->type, $v->snapshot, $m->id);
                }
            }
            try {
                foreach ($class::findMany($batch->created_records ?? []) as $m) {
                    $m->delete();
                }
            } catch (QueryException) {
                abort(409, 'Learners have already used some of this content, so the import cannot be undone. Archive the records instead.');
            }
            $batch->update(['status' => 'rolled_back']);
            Audit::log('import.rolled_back', $batch);

            return $batch;
        });
    }

    /** @return string path of a temporary file */
    public function export(string $type, string $format): string
    {
        $file = tempnam(sys_get_temp_dir(), 'exp');
        $w = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
        $w->openToFile($file);
        $cells = fn (array $v) => new Row(array_map(fn ($x) => new StringCell(preg_replace('/^(?=[=+@\-])/', "'", (string) $x), null), $v));
        $w->addRow($cells(self::COLUMNS[$type]));
        $numbers = Level::pluck('number', 'id');
        Resources::get($type)['model']::orderBy('id')->chunk(200, function ($chunk) use ($type, $w, $cells, $numbers) {
            foreach ($chunk as $m) {
                foreach ($this->exportRows($type, $this->store->read($type, $m), $numbers) as $row) {
                    $w->addRow($cells(array_map(fn ($c) => $row[$c] ?? '', self::COLUMNS[$type])));
                }
            }
        });
        $w->close();

        return $file;
    }

    private function exportRows(string $type, array $d, $numbers): array
    {
        $row = ['level' => $numbers[$d['level_id']]];
        foreach ($d['text'] ?? [] as $f => $values) {
            $row["{$f}_bn"] = $values['bn'] ?? '';
            $row["{$f}_en"] = $values['en'] ?? '';
        }
        $row += array_filter($d, fn ($v) => is_scalar($v));
        if ($e = $d['nested']['examples'][0] ?? null) {
            $row += ['example_zh' => $e['zh'], 'example_pinyin' => $e['pinyin'], 'example_bn' => $e['bn'], 'example_en' => $e['en']];
        }
        if ($type === 'words') {
            $row['part_of_speech'] = implode(', ', $d['parts_of_speech'] ?? []);
        }
        if ($type === 'questions') {
            foreach (array_slice($d['options'] ?? [], 0, 4) as $i => $o) {
                $row['option_'.($i + 1)] = $o['zh'] ?? $o['bn'] ?? $o['en'] ?? '';
            }
            $row['answer'] = match ($d['type']) {
                'choice' => $d['answer'] + 1, 'text' => implode('|', $d['answer']), default => $d['answer']
            };
        }

        return $type !== 'articles' ? [$row] : array_map(fn ($s) => ['speaker' => $s['speaker'], 'sentence_zh' => $s['zh'], 'sentence_pinyin' => $s['pinyin'], 'sentence_bn' => $s['bn'], 'sentence_en' => $s['en']] + $row, $d['nested']['sentences']);
    }
}
