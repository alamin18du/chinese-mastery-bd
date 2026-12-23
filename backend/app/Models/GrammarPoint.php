<?php

namespace App\Models;

use App\Models\Concerns\IsContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrammarPoint extends Model
{
    use IsContent;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['human_verified_at' => 'datetime'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(GrammarTranslation::class);
    }

    public function examples(): HasMany
    {
        return $this->hasMany(GrammarExample::class)->orderBy('position');
    }

    public function mistakes(): HasMany
    {
        return $this->hasMany(GrammarMistake::class);
    }

    public function related(): BelongsToMany
    {
        return $this->belongsToMany(GrammarPoint::class, 'grammar_relations', 'grammar_point_id', 'related_id');
    }
}
