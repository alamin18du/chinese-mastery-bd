<?php

namespace Database\Seeders;

use App\Models\ContentTranslation;
use Illuminate\Support\Facades\DB;

trait ReadsData
{
    private array $buffer = [];

    private function json(string $name): array
    {
        return json_decode(file_get_contents(database_path("data/$name.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Collects translation rows and writes them in batches. */
    private function text(string $type, int $id, string $field, array $values): void
    {
        foreach (array_filter($values, fn ($v) => $v !== null && $v !== '') as $locale => $value) {
            $this->buffer[] = ['translatable_type' => $type, 'translatable_id' => $id, 'locale' => $locale, 'field' => $field, 'value' => $value, 'created_at' => now(), 'updated_at' => now()];
        }
    }

    private function flushText(): void
    {
        foreach (array_chunk($this->buffer, 1000) as $c) {
            ContentTranslation::insert($c);
        }
        $this->buffer = [];
    }

    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $c) {
            DB::table($table)->insert($c);
        }
    }

    private function meta(array $x, int $rank, array $sources): array
    {
        return ['status' => 'published', 'access_rank' => $rank, 'verification_status' => $x['verification_status'] ?? 'ai_draft', 'content_source_id' => str_contains($x['source'] ?? '', 'HSK考试大纲') ? $sources['syllabus'] : $sources['project'], 'created_at' => now(), 'updated_at' => now()];
    }

    private function j(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE);
    }
}
