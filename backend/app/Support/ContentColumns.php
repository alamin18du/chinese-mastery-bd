<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/** Columns shared by every piece of reviewable learning content. */
final class ContentColumns
{
    public static function add(Blueprint $t): void
    {
        $t->string('status', 16)->default('draft')->index();       // draft | review | approved | published | archived
        $t->unsignedTinyInteger('access_rank')->default(0);         // 0 free, 1 basic, 2 premium, 3 pro
        $t->string('verification_status', 24)->default('ai_draft'); // where the headword / rule itself comes from
        $t->foreignId('content_source_id')->nullable()->constrained()->nullOnDelete();
        $t->foreignId('human_verified_by')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamp('human_verified_at')->nullable();             // null = shown with a "not yet reviewed" badge
        $t->unsignedInteger('version')->default(1);
        $t->timestamps();
    }
}
