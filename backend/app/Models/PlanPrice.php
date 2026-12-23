<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'amount_minor' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public const DAYS = ['monthly' => 30, 'quarterly' => 91, 'yearly' => 365];

    public function days(): int
    {
        return self::DAYS[$this->interval];
    }
}
