<?php

namespace App\Models\Concerns;

use App\Models\ContentTranslation;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Text kept in content_translations, one row per language and field. */
trait HasTranslations
{
    public function translations(): MorphMany
    {
        return $this->morphMany(ContentTranslation::class, 'translatable');
    }

    /** @return array<string, string> e.g. ['bn' => '...', 'en' => '...'] */
    public function text(string $field): array
    {
        return $this->translations->where('field', $field)->pluck('value', 'locale')->all();
    }

    public function setText(string $field, array $values): void
    {
        foreach ($values as $locale => $value) {
            if ($value === null || trim((string) $value) === '') {
                $this->translations()->where(compact('field', 'locale'))->delete();
            } else {
                $this->translations()->updateOrCreate(compact('field', 'locale'), ['value' => $value]);
            }
        }
        $this->unsetRelation('translations');
    }
}
