<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpeakingRecording extends Model
{
    protected $guarded = [];

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(SpeakingPrompt::class, 'speaking_prompt_id');
    }
}
