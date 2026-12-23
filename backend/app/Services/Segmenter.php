<?php

namespace App\Services;

use App\Models\Word;

/** Splits a Chinese sentence into known words (longest match first), so readers can tap each one. */
class Segmenter
{
    /** @var array<string, array{0:int, 1:int}>|null word => [id, level_id] */
    private ?array $words = null;

    /** @return list<array{t:string, w:?int}> */
    public function split(string $text): array
    {
        $this->words ??= Word::where('status', '!=', 'archived')->orderByDesc('level_id')->pluck('id', 'simplified')->all();
        $chars = mb_str_split($text);
        $out = [];
        for ($i = 0; $i < count($chars);) {
            for ($n = min(6, count($chars) - $i); $n > 0; $n--) {
                $piece = implode('', array_slice($chars, $i, $n));
                if (isset($this->words[$piece]) || $n === 1) {
                    break;
                }
            }
            $out[] = ['t' => $piece, 'w' => $this->words[$piece] ?? null];
            $i += $n;
        }

        return $out;
    }
}
