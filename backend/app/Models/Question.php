<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\IsContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Question extends Model
{
    use HasTranslations, IsContent;

    protected $guarded = [];

    /** The answer key must never leave through a generic toArray(). */
    protected $hidden = ['answer'];

    protected function casts(): array
    {
        return ['human_verified_at' => 'datetime', 'audio_script' => 'array', 'options' => 'array', 'answer' => 'json'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(AudioFile::class, 'audio_file_id');
    }

    public function questionable(): MorphTo
    {
        return $this->morphTo();
    }
}
