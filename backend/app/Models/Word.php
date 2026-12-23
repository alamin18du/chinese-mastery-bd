<?php

namespace App\Models;

use App\Models\Concerns\IsContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Word extends Model
{
    use IsContent;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['human_verified_at' => 'datetime', 'parts_of_speech' => 'array'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(AudioFile::class, 'audio_file_id');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(WordTranslation::class);
    }

    public function sentences(): BelongsToMany
    {
        return $this->belongsToMany(ExampleSentence::class, 'sentence_word')->withPivot('position')->orderByPivot('position');
    }

    public function related(): BelongsToMany
    {
        return $this->belongsToMany(Word::class, 'word_relations', 'word_id', 'related_word_id')->withPivot('type');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class);
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class);
    }

    /** @return array<string, string> */
    public function meanings(): array
    {
        return $this->translations->pluck('meaning', 'locale')->all();
    }
}
