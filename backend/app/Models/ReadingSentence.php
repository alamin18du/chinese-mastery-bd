<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingSentence extends Model
{
    use HasTranslations;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tokens' => 'array'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(ReadingArticle::class, 'reading_article_id');
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(AudioFile::class, 'audio_file_id');
    }
}
