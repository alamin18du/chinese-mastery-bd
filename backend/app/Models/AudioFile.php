<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class AudioFile extends Model
{
    protected $guarded = [];

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    /** Origin is always sent with the address, so synthetic audio is never presented as a native speaker. */
    public function present(): array
    {
        return ['url' => $this->url(), 'origin' => $this->origin, 'voice' => $this->voice];
    }
}
