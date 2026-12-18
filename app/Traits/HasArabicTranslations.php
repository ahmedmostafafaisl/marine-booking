<?php

namespace App\Traits;

use Illuminate\Support\Str;

/**
 * English and Arabic text on the same row: `title` and `title_ar`, `name` and `name_ar`...
 *
 * A model lists its text fields in `$translatable` (the English names). Then:
 *  - `$model->localized('title')` is what the person reading should see: in Arabic the Arabic text, in English the English, and when the wanted language is empty the OTHER one
 *    (never a blank title). The language is the one in force for the request (app locale: the API's Accept-Language, the website's or dashboard's language switch).
 *  - the English column was created NOT NULL and is left exactly as it is, so a row saved with Arabic only gets an empty string there (`''`), not NULL. The requests make sure
 *    one of the two languages is always given.
 *  - `$model->title` and `$model->title_ar` stay the RAW stored values: forms and the provider API edit these, so editing never writes one language into the other.
 */
trait HasArabicTranslations
{
    protected static function bootHasArabicTranslations(): void
    {
        static::saving(function ($model) {
            foreach ($model->requiredTranslatable() as $field) {
                if ($model->getAttribute($field) === null && filled($model->getAttribute($field.'_ar'))) {
                    $model->setAttribute($field, '');
                }
            }
        });
    }

    /** The English fields that are NOT NULL in the table (the others are nullable already). */
    public function requiredTranslatable(): array
    {
        return property_exists($this, 'requiredTranslatable') ? $this->requiredTranslatable : [];
    }

    public function translatableFields(): array
    {
        return property_exists($this, 'translatable') ? $this->translatable : [];
    }

    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $en = $this->getAttribute($field);
        $ar = $this->getAttribute($field.'_ar');
        [$first, $second] = $locale === 'ar' ? [$ar, $en] : [$en, $ar];

        return filled($first) ? $first : (filled($second) ? $second : $first ?? $second);
    }

    /** A URL-safe slug from whichever language has text (the English first: existing slugs do not change). */
    public static function slugFrom(?string $english, ?string $arabic, string $fallback): string
    {
        return Str::slug((string) $english) ?: (Str::slug((string) $arabic) ?: $fallback);
    }
}
