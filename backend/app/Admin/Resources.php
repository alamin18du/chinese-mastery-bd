<?php

namespace App\Admin;

use App\Models;

/**
 * Describes every manageable record type once. The API validates with it and the admin website draws
 * its lists and forms from it, so a new field is added here and nowhere else.
 *
 * Field: [name, input type, validation rules, extra]. Input types: text, zh, textarea, number, bool, select, datetime, json, list, ref.
 */
final class Resources
{
    public const STATUSES = ['draft', 'review', 'approved', 'published', 'archived'];

    public const SIMPLE_STATUSES = ['draft', 'published', 'archived'];

    public static function all(): array
    {
        $level = ['level_id', 'ref', 'required|exists:levels,id', ['ref' => 'levels']];
        $rank = ['access_rank', 'select', 'required|integer|between:0,3', ['options' => (object) ['free', 'basic', 'premium', 'pro']]];
        $origin = ['verification_status', 'select', 'required|in:official,supplementary,ai_draft,human_verified', ['options' => ['official', 'supplementary', 'ai_draft', 'human_verified']]];
        $source = ['content_source_id', 'ref', 'nullable|exists:content_sources,id', ['ref' => 'sources']];
        $audio = ['audio_file_id', 'ref', 'nullable|exists:audio_files,id', ['ref' => 'audio']];
        $status = ['status', 'select', 'required|in:draft,published,archived', ['options' => self::SIMPLE_STATUSES]];
        $code = fn (string $table) => ['code', 'text', "required|string|max:40|unique:$table,code"];
        $pos = ['noun', 'verb', 'adjective', 'adverb', 'classifier', 'pronoun', 'preposition', 'conjunction', 'numeral', 'particle', 'suffix', 'numeral-classifier', 'prefix', 'interjection'];

        return [
            'sources' => ['model' => Models\ContentSource::class, 'group' => 'curriculum', 'permission' => 'curriculum.manage', 'title' => 'name', 'search' => ['name', 'code'], 'columns' => ['code', 'name', 'license'],
                'fields' => [['code', 'text', 'required|max:60|unique:content_sources,code'], ['name', 'text', 'required|max:255'], ['url', 'text', 'nullable|url|max:500'], ['license', 'text', 'nullable|max:160']]],
            'curricula' => ['model' => Models\Curriculum::class, 'group' => 'curriculum', 'permission' => 'curriculum.manage', 'title' => 'name', 'search' => ['name', 'code'], 'columns' => ['code', 'name', 'standard', 'edition', 'status'],
                'fields' => [['code', 'text', 'required|max:40|unique:curricula,code'], ['name', 'text', 'required|max:120'], ['standard', 'select', 'required|in:HSK2.0,HSK3.0', ['options' => ['HSK3.0', 'HSK2.0']]], ['edition', 'text', 'required|max:40'], $status, $source]],
            'levels' => ['model' => Models\Level::class, 'group' => 'curriculum', 'permission' => 'curriculum.manage', 'title' => 'name', 'search' => ['name'], 'columns' => ['number', 'name', 'stage', 'status'],
                'fields' => [['curriculum_id', 'ref', 'required|exists:curricula,id', ['ref' => 'curricula']], ['number', 'number', 'required|integer|between:1,9'], ['stage', 'number', 'required|integer|between:1,3'], ['name', 'text', 'required|max:60'], $status, ['official_counts', 'json', 'nullable|array'], ['exam_spec', 'json', 'nullable|array']]],
            'topics' => ['model' => Models\Topic::class, 'group' => 'curriculum', 'permission' => 'curriculum.manage', 'title' => 'name_zh', 'search' => ['name_zh', 'theme_zh', 'code'], 'columns' => ['code', 'theme_zh', 'name_zh'],
                'fields' => [$code('topics'), $level, ['theme_zh', 'zh', 'required|max:120'], ['name_zh', 'zh', 'required|max:120'], ['items_zh', 'textarea', 'nullable|max:2000']], 'text' => ['theme' => 'text', 'name' => 'text']],
            'courses' => ['model' => Models\Course::class, 'group' => 'courses', 'permission' => 'curriculum.manage', 'content' => true, 'title' => 'slug', 'search' => ['slug'], 'columns' => ['slug', 'level_id', 'position', 'status'],
                'fields' => [['slug', 'text', 'required|alpha_dash:ascii|max:120|unique:courses,slug'], $level, ['position', 'number', 'required|integer|min:0'], $rank, $origin, $source], 'text' => ['title' => 'text', 'summary' => 'textarea']],
            'lessons' => ['model' => Models\Lesson::class, 'group' => 'courses', 'permission' => 'content.edit', 'content' => true, 'title' => 'code', 'search' => ['code'], 'columns' => ['code', 'course_id', 'position', 'status'],
                'fields' => [$code('lessons'), ['course_id', 'ref', 'required|exists:courses,id', ['ref' => 'courses']], ['position', 'number', 'required|integer|min:1'], $rank, $origin, $source], 'text' => ['title' => 'text'],
                'nested' => ['contents' => [['type', 'select', 'required|in:word,grammar,article,speaking,writing', ['options' => ['word', 'grammar', 'article', 'speaking', 'writing']]], ['code', 'text', 'required|max:120']]]],
            'tasks' => ['model' => Models\CommunicationTask::class, 'group' => 'curriculum', 'permission' => 'curriculum.manage', 'content' => true, 'title' => 'type_zh', 'search' => ['type_zh', 'code'], 'columns' => ['code', 'type_zh', 'status'],
                'fields' => [$code('communication_tasks'), $level, ['type_zh', 'zh', 'required|max:160'], ['description_zh', 'textarea', 'required|max:3000'], $rank, $origin, $source], 'text' => ['type' => 'text', 'description' => 'textarea']],

            'words' => ['model' => Models\Word::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'simplified', 'search' => ['simplified', 'traditional', 'pinyin_search', 'code'], 'columns' => ['code', 'simplified', 'pinyin', 'level_id', 'status'],
                'fields' => [$code('words'), ['curriculum_id', 'ref', 'required|exists:curricula,id', ['ref' => 'curricula']], $level, ['sequence', 'number', 'required|integer|min:0'], ['simplified', 'zh', 'required|max:40'], ['traditional', 'zh', 'nullable|max:40'], ['sense_number', 'number', 'nullable|integer|between:1,20'], ['pinyin', 'text', 'required|max:120'], ['parts_of_speech', 'list', 'nullable|array', ['options' => $pos]], $audio, $rank, $origin, $source],
                'text' => ['meaning' => 'text'], 'text_required' => ['meaning' => ['bn', 'en']],
                'nested' => ['examples' => self::sentenceRow(), 'related' => [['code', 'text', 'required|max:40'], ['type', 'select', 'required|in:related,synonym,antonym', ['options' => ['related', 'synonym', 'antonym']]]]]],
            'sentences' => ['model' => Models\ExampleSentence::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'simplified', 'search' => ['simplified', 'pinyin', 'code'], 'columns' => ['code', 'simplified', 'level_id', 'status'],
                'fields' => [$code('example_sentences'), $level, ['kind', 'text', 'required|max:30'], ['simplified', 'zh', 'required|max:500'], ['pinyin', 'text', 'required|max:800'], $audio, $rank, $origin, $source], 'text' => ['text' => 'textarea']],
            'characters' => ['model' => Models\Character::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'hanzi', 'search' => ['hanzi', 'code'], 'columns' => ['code', 'hanzi', 'radical', 'stroke_count', 'status'],
                'fields' => [$code('characters'), $level, ['sequence', 'number', 'required|integer|min:0'], ['hanzi', 'zh', 'required|max:4|unique:characters,hanzi'], ['pinyin', 'list', 'required|array|min:1'], ['radical', 'zh', 'nullable|max:8'], ['stroke_count', 'number', 'nullable|integer|between:1,64'], ['writing_level', 'number', 'nullable|integer|between:1,9'], $rank, $origin, $source], 'text' => ['meaning' => 'text']],
            'grammar' => ['model' => Models\GrammarPoint::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'pattern', 'search' => ['pattern', 'code', 'category'], 'columns' => ['code', 'pattern', 'category', 'level_id', 'status'],
                'fields' => [$code('grammar_points'), ['curriculum_id', 'ref', 'required|exists:curricula,id', ['ref' => 'curricula']], $level, ['sequence', 'number', 'required|integer|min:0'], ['pattern', 'zh', 'required|max:300'], ['pinyin', 'text', 'nullable|max:300'], ['category', 'zh', 'required|max:60'], ['subcategory', 'zh', 'nullable|max:80'], $rank, $origin, $source],
                'text' => ['title' => 'text', 'structure' => 'text', 'explanation' => 'textarea', 'usage_rules' => 'textarea'], 'text_required' => ['explanation' => ['bn', 'en']],
                'nested' => ['examples' => [['type', 'select', 'required|in:positive,negative,question', ['options' => ['positive', 'negative', 'question']]], ...self::sentenceRow()], 'mistakes' => [['wrong', 'zh', 'required|max:300'], ['correct', 'zh', 'required|max:300']], 'related' => [['code', 'text', 'required|max:40']]]],
            'articles' => ['model' => Models\ReadingArticle::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'title_zh', 'search' => ['title_zh', 'slug'], 'columns' => ['slug', 'title_zh', 'type', 'level_id', 'status'],
                'fields' => [['slug', 'text', 'required|alpha_dash:ascii|max:120|unique:reading_articles,slug'], $level, ['type', 'select', 'required|in:article,story,dialogue', ['options' => ['article', 'story', 'dialogue']]], ['title_zh', 'zh', 'required|max:160'], ['title_pinyin', 'text', 'nullable|max:300'], $rank, $origin, $source], 'text' => ['title' => 'text'],
                'nested' => ['sentences' => [['speaker', 'text', 'nullable|max:40'], ...self::sentenceRow(), ['audio_file_id', 'number', 'nullable|exists:audio_files,id']]]],
            'speaking' => ['model' => Models\SpeakingPrompt::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'question_zh', 'search' => ['question_zh', 'code'], 'columns' => ['code', 'question_zh', 'level_id', 'status'],
                'fields' => [$code('speaking_prompts'), $level, ['question_zh', 'zh', 'required|max:300'], ['question_pinyin', 'text', 'required|max:500'], ['sample_zh', 'zh', 'required|max:500'], ['sample_pinyin', 'text', 'required|max:800'], $rank, $origin, $source], 'text' => ['question' => 'text', 'sample' => 'text']],
            'writing' => ['model' => Models\WritingPrompt::class, 'group' => 'content', 'permission' => 'content.edit', 'content' => true, 'title' => 'code', 'search' => ['code'], 'columns' => ['code', 'level_id', 'status'],
                'fields' => [$code('writing_prompts'), $level, ['keywords', 'list', 'nullable|array'], ['model_zh', 'textarea', 'required|max:3000'], ['model_pinyin', 'textarea', 'required|max:5000'], ['suggested_length', 'number', 'nullable|integer|between:1,2000'], $rank, $origin, $source], 'text' => ['title' => 'text', 'task' => 'textarea', 'outline' => 'textarea', 'model' => 'textarea']],
            'audio' => ['model' => Models\AudioFile::class, 'group' => 'content', 'permission' => 'audio.manage', 'create' => 'upload', 'title' => 'transcript', 'search' => ['transcript', 'path'], 'columns' => ['id', 'transcript', 'origin', 'voice', 'status'],
                'fields' => [['transcript', 'zh', 'nullable|max:500'], ['origin', 'select', 'required|in:native_speaker,human,synthetic', ['options' => ['native_speaker', 'human', 'synthetic']]], ['voice', 'select', 'nullable|in:male,female', ['options' => ['male', 'female']]], ['license', 'text', 'nullable|max:160'], $status]],

            'questions' => ['model' => Models\Question::class, 'group' => 'exams', 'permission' => 'tests.manage', 'content' => true, 'title' => 'code', 'search' => ['code', 'stem_zh'], 'columns' => ['code', 'skill', 'type', 'stem_zh', 'status'],
                'fields' => [['code', 'text', 'required|max:60|unique:questions,code'], $level, ['skill', 'select', 'required|in:vocabulary,grammar,listening,reading,writing', ['options' => ['vocabulary', 'grammar', 'listening', 'reading', 'writing']]], ['type', 'select', 'required|in:choice,order,text', ['options' => ['choice', 'order', 'text']]], ['format', 'text', 'nullable|max:24'], ['stem_zh', 'textarea', 'nullable|max:2000'], ['stem_pinyin', 'textarea', 'nullable|max:3000'], ['options', 'json', 'nullable|array|max:20'], ['answer', 'json', 'present'], ['audio_script', 'json', 'nullable|array'], $audio, $rank, $origin, $source], 'text' => ['prompt' => 'textarea', 'explanation' => 'textarea']],
            'tests' => ['model' => Models\Test::class, 'group' => 'exams', 'permission' => 'tests.manage', 'content' => true, 'title' => 'slug', 'search' => ['slug'], 'columns' => ['slug', 'kind', 'level_id', 'status'],
                'fields' => [['slug', 'text', 'required|alpha_dash:ascii|max:120|unique:tests,slug'], $level, ['lesson_id', 'ref', 'nullable|exists:lessons,id', ['ref' => 'lessons']], ['kind', 'select', 'required|in:lesson,practice,mock', ['options' => ['lesson', 'practice', 'mock']]], ['skill', 'select', 'nullable|required_with:random_count|in:vocabulary,grammar,listening,reading,writing', ['options' => ['vocabulary', 'grammar', 'listening', 'reading', 'writing']]], ['duration_seconds', 'number', 'nullable|integer|between:60,14400'], ['random_count', 'number', 'nullable|integer|between:1,100'], ['pass_percent', 'number', 'required|integer|between:1,100'], $rank, $origin, $source], 'text' => ['title' => 'text'],
                'nested' => ['questions' => [['code', 'text', 'required|max:60'], ['section', 'select', 'required|in:listening,reading,writing,vocabulary,grammar', ['options' => ['listening', 'reading', 'writing', 'vocabulary', 'grammar']]], ['points', 'number', 'required|integer|between:1,20']]]],

            'plans' => ['model' => Models\Plan::class, 'group' => 'business', 'permission' => 'billing.manage', 'title' => 'name', 'search' => ['name', 'code'], 'columns' => ['code', 'name', 'rank', 'is_active'],
                'fields' => [['code', 'text', 'required|max:30|unique:plans,code'], ['name', 'text', 'required|max:60'], ['rank', 'number', 'required|integer|between:0,9|unique:plans,rank'], ['is_active', 'bool', 'boolean']], 'text' => ['summary' => 'text', 'features' => 'textarea'],
                'nested' => ['prices' => [['currency', 'select', 'required|in:BDT,USD', ['options' => ['BDT', 'USD']]], ['interval', 'select', 'required|in:monthly,quarterly,yearly', ['options' => ['monthly', 'quarterly', 'yearly']]], ['amount', 'number', 'required|numeric|between:0,1000000'], ['is_active', 'bool', 'boolean']]]],
            'coupons' => ['model' => Models\Coupon::class, 'group' => 'business', 'permission' => 'coupons.manage', 'title' => 'code', 'search' => ['code', 'campaign'], 'columns' => ['code', 'campaign', 'type', 'value', 'is_active'],
                'fields' => [['code', 'text', ['required', 'max:40', 'regex:/^[A-Z0-9\-]+$/', 'unique:coupons,code']], ['campaign', 'text', 'nullable|max:120'], ['type', 'select', 'required|in:percent,fixed', ['options' => ['percent', 'fixed']]], ['value', 'number', 'required|integer|min:1'], ['currency', 'select', 'nullable|required_if:type,fixed|in:BDT,USD', ['options' => ['BDT', 'USD']]], ['plan_id', 'ref', 'nullable|exists:plans,id', ['ref' => 'plans']], ['max_redemptions', 'number', 'nullable|integer|min:1'], ['per_user_limit', 'number', 'required|integer|min:1'], ['starts_at', 'datetime', 'nullable|date'], ['ends_at', 'datetime', 'nullable|date|after:starts_at'], ['is_active', 'bool', 'boolean']]],

            'posts' => ['model' => Models\BlogPost::class, 'group' => 'site', 'permission' => 'blog.manage', 'title' => 'slug', 'search' => ['slug'], 'columns' => ['slug', 'status', 'published_at'],
                'fields' => [['slug', 'text', 'required|alpha_dash:ascii|max:160|unique:blog_posts,slug'], $status, ['published_at', 'datetime', 'nullable|required_if:status,published|date']], 'text' => ['title' => 'text', 'excerpt' => 'textarea', 'body' => 'textarea']],
            'pages' => ['model' => Models\Page::class, 'group' => 'site', 'permission' => 'settings.manage', 'title' => 'slug', 'search' => ['slug'], 'columns' => ['slug', 'status'],
                'fields' => [['slug', 'text', 'required|alpha_dash:ascii|max:80|unique:pages,slug'], $status], 'text' => ['title' => 'text', 'body' => 'textarea']],
            'faqs' => ['model' => Models\Faq::class, 'group' => 'site', 'permission' => 'settings.manage', 'title' => 'id', 'search' => [], 'columns' => ['id', 'position', 'status'],
                'fields' => [['position', 'number', 'required|integer|min:0'], $status], 'text' => ['question' => 'text', 'answer' => 'textarea']],
            'testimonials' => ['model' => Models\Testimonial::class, 'group' => 'site', 'permission' => 'settings.manage', 'title' => 'student_name', 'search' => ['student_name'], 'columns' => ['student_name', 'quote', 'consent_confirmed', 'status'],
                'fields' => [['student_name', 'text', 'required|max:120'], ['detail', 'text', 'nullable|max:160'], ['quote', 'textarea', 'required|max:600'], ['consent_confirmed', 'bool', 'boolean|accepted_if:status,published'], $status]],
            'announcements' => ['model' => Models\Announcement::class, 'group' => 'site', 'permission' => 'announcements.manage', 'title' => 'id', 'search' => [], 'columns' => ['id', 'audience', 'status', 'starts_at', 'ends_at'],
                'fields' => [['audience', 'select', 'required|in:all,free,paid', ['options' => ['all', 'free', 'paid']]], $status, ['starts_at', 'datetime', 'nullable|date'], ['ends_at', 'datetime', 'nullable|date|after:starts_at']], 'text' => ['title' => 'text', 'body' => 'textarea']],
        ];
    }

    private static function sentenceRow(): array
    {
        return [['id', 'hidden', 'nullable|integer'], ['zh', 'zh', 'required|max:500'], ['pinyin', 'text', 'required|max:800'], ['bn', 'text', 'required|max:1000'], ['en', 'text', 'nullable|max:1000']];
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? abort(404);
    }
}
