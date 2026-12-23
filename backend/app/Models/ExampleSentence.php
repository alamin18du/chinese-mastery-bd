<?php

namespace App\Models;

use App\Models\Concerns\IsContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExampleSentence extends Model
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

    public function audio(): BelongsTo
    {
        return $this->belongsTo(AudioFile::class, 'audio_file_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(SentenceTranslation::class);
    }

    public function words(): BelongsToMany
    {
        return $this->belongsToMany(Word::class, 'sentence_word');
    }

    public function present(): array
    {
        return [
            'id' => $this->id, 'zh' => $this->simplified, 'pinyin' => $this->pinyin,
            'text' => $this->translations->pluck('text', 'locale')->all(),
            'audio' => $this->audio?->present(),
            'reviewed' => $this->human_verified_at !== null,
        ];
    }
}
