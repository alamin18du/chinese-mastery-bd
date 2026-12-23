<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrammarExample extends Model
{
    protected $guarded = [];

    public function sentence(): BelongsTo
    {
        return $this->belongsTo(ExampleSentence::class, 'example_sentence_id');
    }
}
