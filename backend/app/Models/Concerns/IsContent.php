<?php

namespace App\Models\Concerns;

use App\Models\ContentReview;
use App\Models\ContentSource;
use App\Models\ContentVersion;
use App\Services\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Draft → review → approved → published, plus provenance and versions. */
trait IsContent
{
    /** What learners may see. With "require_human_review" on, unreviewed drafts disappear. */
    public function scopeVisible(Builder $q): void
    {
        $q->where($q->qualifyColumn('status'), 'published');
        if (app(Settings::class)->get('require_human_review', false)) {
            $q->whereNotNull($q->qualifyColumn('human_verified_at'));
        }
    }

    public function scopeForLevel(Builder $q, ?int $number): void
    {
        if ($number) {
            $q->whereHas('level', fn ($l) => $l->where('number', $number));
        }
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class, 'content_source_id');
    }

    public function versions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'versionable');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(ContentReview::class, 'reviewable');
    }

    public function provenance(): array
    {
        return [
            'headword' => $this->verification_status,
            'reviewed' => $this->human_verified_at !== null,
            'source' => $this->source?->name,
        ];
    }
}
