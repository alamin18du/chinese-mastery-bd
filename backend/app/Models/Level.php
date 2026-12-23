<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Level extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['official_counts' => 'array', 'exam_spec' => 'array'];
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
