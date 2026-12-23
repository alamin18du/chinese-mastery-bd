<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlashcardReview extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'ease_after' => 'float'];
    }
}
