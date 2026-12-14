<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The website's editable content (config/site_settings.php lists every field). A value set in the dashboard wins; a field with nothing set shows its default, which is the text
 * the website always had (a translation key) or the field's own default, so a fresh install looks as before. Fields in two languages keep two rows ("header.brand_name.en" and
 * ".ar"); in the language asked for, an empty value falls back to the default of that language.
 */
class SiteSettings
{
    private const CACHE = 'site_settings.rows';

    /** @return array<string, array<string, array<string, mixed>>> */
    public function schema(): array
    {
        return (array) config('site_settings.groups');
    }

    public function field(string $group, string $field): array
    {
        return $this->schema()[$group][$field] ?? throw new \InvalidArgumentException("Unknown setting {$group}.{$field}");
    }

    /** @return array<string, string|null> every stored row, by key */
    private function rows(): array
    {
        return Cache::rememberForever(self::CACHE, fn () => SiteSetting::query()->pluck('value', 'key')->all());
    }

    /** What the dashboard stored for one field (null when nothing is). */
    public function stored(string $group, string $field, ?string $locale = null): ?string
    {
        $spec = $this->field($group, $field);
        $value = $this->rows()["{$group}.{$field}".($spec['i18n'] ? '.'.($locale ?? app()->getLocale()) : '')] ?? null;

        return $value === null || $value === '' ? null : $value;
    }

    /** What the website shows: what was stored, else the default. Text and links as strings, a toggle as bool, an image as its URL. */
    public function get(string $path, ?string $locale = null): mixed
    {
        [$group, $field] = explode('.', $path, 2);
        $spec = $this->field($group, $field);
        $locale ??= app()->getLocale();
        $stored = $this->stored($group, $field, $locale);

        return match ($spec['type']) {
            'toggle' => $stored === null ? (bool) ($spec['default'] ?? false) : $stored === '1',
            'image' => $stored ? Storage::disk('public')->url($stored) : null,
            default => $stored ?? $this->default($spec, $locale),
        };
    }

    /** A text for the page, in the language of the request. */
    public function t(string $path): ?string
    {
        $value = $this->get($path);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function default(array $spec, string $locale): ?string
    {
        if (isset($spec['lang'])) {
            return trans($spec['lang'], [], $locale);
        }

        $default = $spec['default'] ?? null;

        return $default === '@brand' ? (string) config('branding.name') : $default;
    }

    /** @return array<string, mixed> one group, for the form: each field with its stored value(s), what it shows now and its default */
    public function group(string $group): array
    {
        $out = [];

        foreach ($this->schema()[$group] ?? [] as $field => $spec) {
            $entry = ['type' => $spec['type'], 'i18n' => $spec['i18n']];

            if ($spec['i18n']) {
                foreach (['en', 'ar'] as $l) {
                    $entry['value'][$l] = $this->stored($group, $field, $l);
                    $entry['default'][$l] = $this->default($spec, $l);
                }
            } else {
                $entry['value'] = $this->stored($group, $field);
                $entry['default'] = $spec['type'] === 'toggle' ? (bool) ($spec['default'] ?? false) : ($spec['default'] ?? null);
                $entry['url'] = $spec['type'] === 'image' && $entry['value'] ? Storage::disk('public')->url($entry['value']) : null;
            }

            $out[$field] = $entry;
        }

        return $out;
    }

    /**
     * Saves one group. `$input` holds the field values ("header.brand_name" => ['en' => .., 'ar' => ..] or a string); an empty value takes the row away (back to the default). Images
     * come in `$files` and `$input['remove_<field>']` takes one away.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, UploadedFile|null>  $files
     */
    public function save(string $group, array $input, array $files = []): void
    {
        foreach ($this->schema()[$group] ?? [] as $field => $spec) {
            $key = "{$group}.{$field}";

            if ($spec['type'] === 'image') {
                $this->saveImage($key, $files[$field] ?? null, ! empty($input["remove_{$field}"]));

                continue;
            }

            if ($spec['type'] === 'toggle') {
                $this->put($key, ! empty($input[$field]) ? '1' : '0');

                continue;
            }

            if ($spec['i18n']) {
                foreach (['en', 'ar'] as $l) {
                    $this->put("{$key}.{$l}", $input[$field][$l] ?? null);
                }

                continue;
            }

            $this->put($key, $input[$field] ?? null);
        }

        Cache::forget(self::CACHE);
    }

    private function put(string $key, ?string $value): void
    {
        $value = $value === null ? null : trim($value);

        if ($value === null || $value === '') {
            SiteSetting::where('key', $key)->delete();

            return;
        }

        SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    private function saveImage(string $key, ?UploadedFile $file, bool $remove): void
    {
        $old = SiteSetting::where('key', $key)->value('value');

        if ($file) {
            $path = $file->storeAs('site', Str::uuid().'.'.$file->extension(), 'public');
            $old && Storage::disk('public')->delete($old);
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $path]);
        } elseif ($remove && $old) {
            Storage::disk('public')->delete($old);
            SiteSetting::where('key', $key)->delete();
        }
    }

    /**
     * The settings for an app: every group with each field in both languages and the one in the language of the request. Images are URLs, a toggle is a bool.
     *
     * @return array<string, array<string, mixed>>
     */
    public function payload(?string $only = null): array
    {
        $out = [];

        foreach ($this->schema() as $group => $fields) {
            if ($only !== null && $group !== $only) {
                continue;
            }

            foreach ($fields as $field => $spec) {
                $out[$group][$field] = $spec['i18n']
                    ? ['en' => $this->get("{$group}.{$field}", 'en'), 'ar' => $this->get("{$group}.{$field}", 'ar'), 'value' => $this->get("{$group}.{$field}")]
                    : $this->get("{$group}.{$field}");
            }
        }

        return $out;
    }

    /** The chat setting: its paragraph in both languages and the one for the language of the request. */
    public function chat(): array
    {
        return $this->payload('chat')['chat']['paragraph'];
    }
}
