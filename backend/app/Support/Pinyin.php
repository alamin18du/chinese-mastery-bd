<?php

namespace App\Support;

final class Pinyin
{
    /** "nǐ hǎo", "ni3 hao3" and "NiHao" all become "nihao". ü and v become u. */
    public static function normalise(string $s): string
    {
        $s = \Normalizer::normalize(mb_strtolower($s), \Normalizer::FORM_D);
        $s = preg_replace('/\p{Mn}+/u', '', $s);

        return preg_replace('/[^a-z]/', '', str_replace('v', 'u', $s));
    }

    /** Text for comparing what a learner typed with the answer: no spaces or punctuation. */
    public static function plainText(string $s): string
    {
        return mb_strtolower(preg_replace('/[\s\p{P}\p{S}]+/u', '', $s));
    }
}
