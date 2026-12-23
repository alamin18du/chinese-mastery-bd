<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class UserProgress extends Model
{
    protected $table = 'user_progress';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function trackable(): MorphTo
    {
        return $this->morphTo();
    }
}
