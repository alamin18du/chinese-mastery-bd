<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\IsContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WritingPrompt extends Model
{
    use HasTranslations, IsContent;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['human_verified_at' => 'datetime', 'keywords' => 'array'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }
}
