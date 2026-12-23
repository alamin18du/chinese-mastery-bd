<?php

use App\Support\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('code', 60)->unique();
            $t->string('skill', 16)->index();      // vocabulary | grammar | listening | reading | writing
            $t->string('type', 20);                // choice | order | text
            $t->string('format', 24)->nullable();  // gap, pair, dialogue, passage... used to build mock tests
            $t->text('stem_zh')->nullable();
            $t->text('stem_pinyin')->nullable();
            $t->json('audio_script')->nullable();  // [{s: speaker, t: text}] read aloud when no recording exists
            $t->foreignId('audio_file_id')->nullable()->constrained()->nullOnDelete();
            $t->json('options')->nullable();       // [{zh, py, bn, en}]
            $t->json('answer');                    // never sent before the attempt is submitted
            $t->nullableMorphs('questionable');    // the lesson item it practises
            ContentColumns::add($t);
            $t->index(['level_id', 'skill', 'format', 'status']);
        });
        Schema::create('tests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slug', 120)->unique();
            $t->string('kind', 16)->index();       // lesson | practice | mock
            $t->string('skill', 16)->nullable();
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->unsignedInteger('random_count')->nullable(); // set = draw this many at random per attempt
            $t->unsignedTinyInteger('pass_percent')->default(60);
            ContentColumns::add($t);
        });
        Schema::create('test_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->restrictOnDelete();
            $t->string('section', 16);
            $t->unsignedInteger('position');
            $t->unsignedSmallInteger('points')->default(1);
            $t->timestamps();
            $t->unique(['test_id', 'question_id']);
        });
        Schema::create('test_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('test_id')->constrained()->restrictOnDelete();
            $t->string('status', 16)->default('in_progress')->index(); // in_progress | submitted
            $t->json('question_set');              // [{id, section, points}] frozen at start
            $t->timestamp('started_at')->useCurrent();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->unsignedInteger('score')->nullable();
            $t->unsignedInteger('max_score')->nullable();
            $t->json('breakdown')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'test_id', 'status']);
        });
        Schema::create('test_answers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('test_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('question_id')->constrained()->restrictOnDelete();
            $t->json('response')->nullable();
            $t->boolean('is_correct')->nullable();
            $t->unsignedSmallInteger('points')->default(0);
            $t->timestamps();
            $t->unique(['test_attempt_id', 'question_id']);
        });
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('current_level_id')->nullable()->constrained('levels')->nullOnDelete();
            $t->char('country', 2)->nullable();
            $t->string('timezone', 64)->default('Asia/Dhaka');
            $t->char('currency', 3)->default('BDT');
            $t->unsignedSmallInteger('daily_goal')->default(20);      // activities a day
            $t->unsignedSmallInteger('new_cards_per_day')->default(10);
            $t->string('bio', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('flashcards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('word_id')->constrained()->cascadeOnDelete();
            $t->string('state', 12)->default('new');                  // new | learning | review | relearning
            $t->unsignedTinyInteger('step')->default(0);
            $t->decimal('ease', 4, 2)->default(2.50);
            $t->unsignedInteger('interval_days')->default(0);
            $t->unsignedInteger('repetitions')->default(0);
            $t->unsignedInteger('lapses')->default(0);
            $t->timestamp('due_at')->nullable();
            $t->timestamp('last_reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'word_id']);
            $t->index(['user_id', 'state', 'due_at']);
        });
        Schema::create('flashcard_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('flashcard_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('rating', 8);                                  // again | hard | good | easy
            $t->string('state_before', 12);
            $t->unsignedInteger('interval_before');
            $t->unsignedInteger('interval_after');
            $t->decimal('ease_after', 4, 2);
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamp('reviewed_at')->useCurrent();
            $t->index(['user_id', 'reviewed_at']);
        });
        Schema::create('user_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->morphs('trackable');
            $t->string('skill', 16)->default('');                     // an article can be read and listened to
            $t->string('status', 16)->default('learning');            // learning | completed
            $t->unsignedTinyInteger('percent')->default(0);
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'trackable_type', 'trackable_id', 'skill'], 'progress_unique');
        });
        Schema::create('daily_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('day');                                          // in the learner's own time zone
            $t->unsignedInteger('activities')->default(0);
            $t->unsignedInteger('reviews')->default(0);
            $t->unique(['user_id', 'day']);
        });
        Schema::create('bookmarks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->morphs('bookmarkable');
            $t->timestamps();
            $t->unique(['user_id', 'bookmarkable_type', 'bookmarkable_id'], 'bookmark_unique');
        });
        Schema::create('speaking_recordings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('speaking_prompt_id')->constrained()->cascadeOnDelete();
            $t->string('disk', 40);
            $t->string('path');
            $t->string('mime', 60);
            $t->unsignedInteger('size');
            $t->string('transcript', 500)->nullable();                // from the browser, an estimate only
            $t->unsignedTinyInteger('match_percent')->nullable();     // characters matched, not a pronunciation score
            $t->timestamps();
        });
        Schema::create('writing_submissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('writing_prompt_id')->constrained()->cascadeOnDelete();
            $t->text('body');
            $t->timestamps();
            $t->unique(['user_id', 'writing_prompt_id']);
        });
        Schema::create('certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->restrictOnDelete();
            $t->string('serial', 32)->unique();
            $t->string('holder_name', 120);
            $t->timestamp('issued_at')->useCurrent();
            $t->unique(['user_id', 'course_id']);
        });
    }

    public function down(): void
    {
        foreach (['certificates', 'writing_submissions', 'speaking_recordings', 'bookmarks', 'daily_activities', 'user_progress', 'flashcard_reviews', 'flashcards', 'user_profiles', 'test_answers', 'test_attempts', 'test_questions', 'tests', 'questions'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
