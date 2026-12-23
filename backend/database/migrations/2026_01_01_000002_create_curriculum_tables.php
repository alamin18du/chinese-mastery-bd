<?php

use App\Support\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_sources', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name');
            $t->string('url', 500)->nullable();
            $t->string('license', 160)->nullable();
            $t->timestamps();
        });
        Schema::create('curricula', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();      // e.g. hsk-3.0-2025-11. HSK 2.0 would be a separate row.
            $t->string('name', 120);
            $t->string('standard', 20)->index();   // HSK2.0 | HSK3.0
            $t->string('edition', 40);             // syllabus edition, e.g. 2025-11
            $t->string('status', 16)->default('draft');
            $t->boolean('is_default')->default(false);
            $t->foreignId('content_source_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('curriculum_id')->constrained()->restrictOnDelete();
            $t->unsignedTinyInteger('number');
            $t->unsignedTinyInteger('stage');
            $t->string('name', 60);
            $t->string('status', 16)->default('draft')->index();
            $t->json('official_counts')->nullable();
            $t->json('exam_spec')->nullable();
            $t->timestamps();
            $t->unique(['curriculum_id', 'number']);
        });
        Schema::create('topics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40)->unique();
            $t->string('theme_zh', 120);
            $t->string('name_zh', 120);
            $t->text('items_zh')->nullable();
            $t->timestamps();
        });
        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->restrictOnDelete();
            $t->string('slug', 120)->unique();
            $t->unsignedInteger('position')->default(0);
            ContentColumns::add($t);
        });
        Schema::create('lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40)->unique();
            $t->unsignedInteger('position');
            ContentColumns::add($t);
            $t->index(['course_id', 'position']);
        });
        Schema::create('lesson_contents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $t->morphs('contentable');
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['lesson_id', 'contentable_type', 'contentable_id'], 'lesson_content_unique');
        });
        Schema::create('communication_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('level_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40)->unique();
            $t->string('type_zh', 160);
            $t->text('description_zh');
            ContentColumns::add($t);
        });
        // Translations for every content type that has no table of its own. New languages are new rows.
        Schema::create('content_translations', function (Blueprint $t) {
            $t->id();
            $t->morphs('translatable');
            $t->string('locale', 10);
            $t->string('field', 40);
            $t->text('value');
            $t->timestamps();
            $t->unique(['translatable_type', 'translatable_id', 'locale', 'field'], 'content_translation_unique');
        });
        Schema::create('content_versions', function (Blueprint $t) {
            $t->id();
            $t->morphs('versionable');
            $t->unsignedInteger('version');
            $t->json('snapshot');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['versionable_type', 'versionable_id', 'version'], 'content_version_unique');
        });
        Schema::create('content_reviews', function (Blueprint $t) {
            $t->id();
            $t->morphs('reviewable');
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('from_status', 16);
            $t->string('to_status', 16);
            $t->text('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['content_reviews', 'content_versions', 'content_translations', 'communication_tasks', 'lesson_contents', 'lessons', 'courses', 'topics', 'levels', 'curricula', 'content_sources'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
