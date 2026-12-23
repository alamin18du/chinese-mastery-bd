<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        // Monthly prices come from the project brief. Quarterly and yearly are proposals: about 5% and 17% lower.
        $plans = [
            ['free', 'Free', 0, ['BDT' => [0, 0, 0], 'USD' => [0, 0, 0]],
                ['en' => 'Start learning at no cost', 'bn' => 'বিনা খরচে শেখা শুরু করুন'],
                ['en' => ['All 300 HSK 1 words', 'First 5 HSK 1 lessons with grammar and reading', 'Stroke order for HSK 1 characters', 'HSK 1 practice quizzes and 1 mock test', '50 smart flashcards'],
                    'bn' => ['HSK 1-এর ৩০০ শব্দই', 'ব্যাকরণ ও পাঠসহ HSK 1-এর প্রথম ৫টি লেসন', 'HSK 1 অক্ষরের স্ট্রোক অর্ডার', 'HSK 1 অনুশীলন কুইজ ও ১টি মক টেস্ট', '৫০টি স্মার্ট ফ্ল্যাশকার্ড']]],
            ['basic', 'Basic', 1, ['BDT' => [9900, 27900, 99000], 'USD' => [199, 569, 1990]],
                ['en' => 'Finish HSK 1 and go on to HSK 2', 'bn' => 'HSK 1 শেষ করে HSK 2-এ যান'],
                ['en' => ['Everything in Free', 'All HSK 1 and HSK 2 lessons', '500 words and 148 grammar points', 'HSK 2 practice quizzes', '300 smart flashcards'],
                    'bn' => ['Free-এর সবকিছু', 'HSK 1 ও HSK 2-এর সব লেসন', '৫০০ শব্দ ও ১৪৮টি ব্যাকরণ নিয়ম', 'HSK 2 অনুশীলন কুইজ', '৩০০টি স্মার্ট ফ্ল্যাশকার্ড']]],
            ['premium', 'Premium', 2, ['BDT' => [19900, 56900, 199000], 'USD' => [399, 1139, 3990]],
                ['en' => 'All of HSK 1–3 with mock tests', 'bn' => 'মক টেস্টসহ সম্পূর্ণ HSK 1–3'],
                ['en' => ['Everything in Basic', 'All HSK 3 lessons: 1,000 words, 244 grammar points', 'All timed mock tests', 'Unlimited flashcards', 'Learning analytics and weak areas', 'HSK 4–6 when released'],
                    'bn' => ['Basic-এর সবকিছু', 'HSK 3-এর সব লেসন: ১,০০০ শব্দ, ২৪৪টি ব্যাকরণ নিয়ম', 'সময় বাঁধা সব মক টেস্ট', 'যত খুশি ফ্ল্যাশকার্ড', 'শেখার বিশ্লেষণ ও দুর্বল দিক', 'HSK 4–6, প্রকাশের পর']]],
            ['pro', 'Pro', 3, ['BDT' => [39900, 113900, 399000], 'USD' => [799, 2279, 7990]],
                ['en' => 'Extra help with speaking', 'bn' => 'কথা বলায় বাড়তি সাহায্য'],
                ['en' => ['Everything in Premium', 'Speech-to-text check of your spoken answers', 'Special Pro courses when released'],
                    'bn' => ['Premium-এর সবকিছু', 'আপনার বলা উত্তর লেখায় বদলে মিলিয়ে দেখা', 'বিশেষ Pro কোর্স, প্রকাশের পর']]],
        ];
        foreach ($plans as [$code, $name, $rank, $prices, $summary, $features]) {
            $p = Plan::firstOrCreate(['code' => $code], ['name' => $name, 'rank' => $rank]);
            if (! $p->wasRecentlyCreated) {
                continue;
            }
            $p->setText('summary', $summary);
            $p->setText('features', array_map(fn ($f) => implode("\n", $f), $features));
            foreach ($prices as $currency => $amounts) {
                foreach (['monthly', 'quarterly', 'yearly'] as $i => $interval) {
                    $p->prices()->create(['currency' => $currency, 'interval' => $interval, 'amount_minor' => $amounts[$i]]);
                }
            }
        }
    }
}
