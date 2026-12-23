<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // [value, visible to the website]
            'beta_notice' => [true, true],
            'require_human_review' => [false, true],     // true hides everything a person has not checked yet
            'support_email' => ['', true],
            'analytics_id' => ['', true],
            'flashcard_limits' => [[50, 300], false],     // by plan rank: free, basic. Higher plans have no limit
            'speech_match_min_rank' => [3, true],
            'referral_reward_days' => [7, true],
            'referral_reward_plan' => ['basic', false],
            'manual_payment_instructions' => ['', false], // empty = manual payment is off
            'business_details' => [['name' => 'Chinese Mastery BD', 'address' => '', 'email' => '', 'phone' => '', 'tax_id' => ''], true],
        ];
        foreach ($settings as $key => [$value, $public]) {
            SystemSetting::firstOrCreate(['key' => $key], ['value' => $value, 'is_public' => $public]);
        }
    }
}
