<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/** Admin-editable settings, cached until one of them changes. */
class Settings
{
    private const KEY = 'system-settings';

    public function all(): array
    {
        return Cache::rememberForever(self::KEY, fn () => SystemSetting::all()
            ->mapWithKeys(fn ($s) => [$s->key => ['value' => $s->value, 'public' => $s->is_public]])->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key]['value'] ?? $default;
    }

    public function public(): array
    {
        return collect($this->all())->filter(fn ($s) => $s['public'])->map(fn ($s) => $s['value'])->all();
    }

    public function set(string $key, mixed $value, ?bool $public = null): void
    {
        $s = SystemSetting::firstOrNew(['key' => $key]);
        $s->value = $value;
        if ($public !== null) {
            $s->is_public = $public;
        }
        $s->save();
        Cache::forget(self::KEY);
    }
}
