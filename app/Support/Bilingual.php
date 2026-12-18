<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Validation for a text that can be given in English, in Arabic, or in both (`title` + `title_ar`).
 *
 * The English field keeps its name; the Arabic one is the same name with `_ar` and is nullable. At least one of the two must have text.
 *  - on CREATE, and for every item of a list that is sent whole (options, requirements...): `required_without` each other;
 *  - on a partial UPDATE a field that is not sent is left alone, so the rule is checked on the RESULT: what was stored, with what was sent on top (ensureOne()).
 */
final class Bilingual
{
    /** Both languages of a field that must exist in at least one. @return array<string, list<mixed>> */
    public static function required(string $en, string $ar, int $max = 255, string $path = ''): array
    {
        return [
            $path.$en => ['required_without:'.$path.$ar, 'nullable', 'string', 'max:'.$max],
            $path.$ar => ['required_without:'.$path.$en, 'nullable', 'string', 'max:'.$max],
        ];
    }

    /** Both languages of a field that may be left out altogether (a description). @return array<string, list<mixed>> */
    public static function optional(string $en, string $ar, ?int $max = null, string $path = '', bool $sometimes = false): array
    {
        $rules = ['nullable', 'string', ...($max ? ['max:'.$max] : [])];
        $rules = $sometimes ? ['sometimes', ...$rules] : $rules;

        return [$path.$en => $rules, $path.$ar => $rules];
    }

    /** A partial update: sent = checked, not sent = left alone; "at least one" is checked by ensureOne(). @return array<string, list<mixed>> */
    public static function partial(string $en, string $ar, int $max = 255): array
    {
        return self::optional($en, $ar, $max, '', true);
    }

    /**
     * After validation of a partial update: the row must still have text in at least one language.
     * `$current` is the stored row (null on create, where required() already says it).
     */
    public static function ensureOne(Validator $validator, array $input, ?Model $current, string $en, string $ar): void
    {
        $final = fn (string $field) => array_key_exists($field, $input) ? $input[$field] : $current?->getRawOriginal($field);

        if (blank($final($en)) && blank($final($ar))) {
            $validator->errors()->add($en, "Give the {$en} in English, in Arabic ({$ar}), or in both.");
            $validator->errors()->add($ar, "Give the {$en} in English ({$en}), in Arabic, or in both.");
        }
    }
}
