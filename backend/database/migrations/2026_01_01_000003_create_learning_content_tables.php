<?php

use App\Support\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audio_files', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 40);
            $t->string('path');
            $t->string('mime', 60);
            $t->unsignedBigInteger('size');
            $t->unsignedInteger('duration_ms')->nullable();
            $t->string('origin', 20);              // native_speaker | human | synthetic. Shown to learners as is.
            $t->string('voice', 20)->nullable();   // male | female
            $t->string('transcript', 500)->nullable();
            $t->string('license', 160)->nullable();
            $t->string('status', 16)->default('draft')->index();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('words', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained()->restrictOnDelete();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->unsignedInteger('sequence')->default(0);
            $t->string('simplified', 40)->index();
            $t->string('traditional', 40)->nullable()->index();
            $t->unsignedTinyInteger('sense_number')->nullable();
            $t->string('pinyin', 120);
            $t->string('pinyin_search', 120)->index();   // no tones, no spaces: "ni hao" finds nǐ hǎo
            $t->json('parts_of_speech')->nullable();
            $t->foreignId('audio_file_id')->nullable()->constrained()->nullOnDelete();
            ContentColumns::add($t);
            $t->unique(['curriculum_id', 'sequence', 'simplified', 'sense_number'], 'word_identity_unique');
            $t->index(['level_id', 'status', 'sequence']);
        });
        Schema::create('word_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 10);
            $t->string('meaning', 500);
            $t->string('origin', 24)->default('ai_draft'); // ai_draft | supplementary | human_verified
            $t->timestamps();
            $t->unique(['word_id', 'locale']);
        });
        Schema::create('word_relations', function (Blueprint $t) {
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->foreignId('related_word_id')->constrained('words')->cascadeOnDelete();
            $t->string('type', 12)->default('related');   // related | synonym | antonym
            $t->primary(['word_id', 'related_word_id', 'type']);
        });
        Schema::create('topic_word', function (Blueprint $t) {
            $t->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->primary(['topic_id', 'word_id']);
        });
        Schema::create('example_sentences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->string('kind', 30)->index();
            $t->string('simplified', 500);
            $t->string('pinyin', 800);
            $t->foreignId('audio_file_id')->nullable()->constrained()->nullOnDelete();
            ContentColumns::add($t);
        });
        Schema::create('sentence_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('example_sentence_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 10);
            $t->string('text', 1000);
            $t->string('origin', 24)->default('ai_draft');
            $t->timestamps();
            $t->unique(['example_sentence_id', 'locale']);
        });
        Schema::create('sentence_word', function (Blueprint $t) {
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->foreignId('example_sentence_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position')->default(0);
            $t->primary(['word_id', 'example_sentence_id']);
        });
        Schema::create('characters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->unsignedInteger('sequence')->default(0);
            $t->string('hanzi', 4)->unique();
            $t->json('pinyin');
            $t->string('radical', 8)->nullable();
            $t->unsignedTinyInteger('stroke_count')->nullable();
            $t->unsignedTinyInteger('writing_level')->nullable();
            $t->json('stroke_data')->nullable();
            ContentColumns::add($t);
        });
        Schema::create('character_word', function (Blueprint $t) {
            $t->foreignId('character_id')->constrained()->cascadeOnDelete();
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->primary(['character_id', 'word_id']);
        });
        Schema::create('grammar_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained()->restrictOnDelete();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->unsignedInteger('sequence')->default(0);
            $t->string('category', 60)->index();
            $t->string('subcategory', 80)->nullable();
            $t->string('pattern', 300);
            $t->string('pinyin', 300)->nullable();
            ContentColumns::add($t);
        });
        Schema::create('grammar_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('grammar_point_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 10);
            $t->string('title', 300)->nullable();
            $t->text('explanation');
            $t->string('structure', 500)->nullable();
            $t->text('usage_rules')->nullable();
            $t->string('origin', 24)->default('ai_draft');
            $t->timestamps();
            $t->unique(['grammar_point_id', 'locale']);
        });
        Schema::create('grammar_examples', function (Blueprint $t) {
            $t->id();
            $t->foreignId('grammar_point_id')->constrained()->cascadeOnDelete();
            $t->foreignId('example_sentence_id')->constrained()->cascadeOnDelete();
            $t->string('type', 12)->default('positive'); // positive | negative | question
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['grammar_point_id', 'example_sentence_id', 'type'], 'grammar_example_unique');
        });
        Schema::create('grammar_mistakes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('grammar_point_id')->constrained()->cascadeOnDelete();
            $t->string('wrong', 300);
            $t->string('correct', 300);
            $t->timestamps();
        });
        Schema::create('grammar_relations', function (Blueprint $t) {
            $t->foreignId('grammar_point_id')->constrained()->cascadeOnDelete();
            $t->foreignId('related_id')->constrained('grammar_points')->cascadeOnDelete();
            $t->primary(['grammar_point_id', 'related_id']);
        });
        Schema::create('reading_articles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('slug', 120)->unique();
            $t->string('type', 16)->index();             // article | story | dialogue
            $t->string('title_zh', 160);
            $t->string('title_pinyin', 300)->nullable();
            ContentColumns::add($t);
        });
        Schema::create('reading_sentences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reading_article_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position');
            $t->string('speaker', 40)->nullable();
            $t->string('simplified', 500);
            $t->string('pinyin', 800);
            $t->json('tokens')->nullable();              // [{t, w: word id|null, p, m}]
            $t->foreignId('audio_file_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['reading_article_id', 'position']);
        });
        Schema::create('speaking_prompts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->string('question_zh', 300);
            $t->string('question_pinyin', 500);
            $t->string('sample_zh', 500);
            $t->string('sample_pinyin', 800);
            ContentColumns::add($t);
        });
        Schema::create('writing_prompts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->json('keywords')->nullable();
            $t->text('model_zh');
            $t->text('model_pinyin');
            $t->unsignedInteger('suggested_length')->nullable();
            ContentColumns::add($t);
        });
        Schema::create('pinyin_units', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16)->index();             // tone | sandhi | initial | final | pair
            $t->string('symbol', 80);
            $t->string('group', 60)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->json('examples')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pinyin_units', 'writing_prompts', 'speaking_prompts', 'reading_sentences', 'reading_articles', 'grammar_relations', 'grammar_mistakes', 'grammar_examples', 'grammar_translations', 'grammar_points', 'character_word', 'characters', 'sentence_word', 'sentence_translations', 'example_sentences', 'topic_word', 'word_relations', 'word_translations', 'words', 'audio_files'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
