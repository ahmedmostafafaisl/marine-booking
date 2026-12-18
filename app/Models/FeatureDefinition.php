<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeatureDefinition extends Model
{
    use HasUuid, SoftDeletes, \App\Traits\HasArabicTranslations;

    /** English fields that also have an `_ar` column (see HasArabicTranslations). */
    protected array $translatable = ['label'];

    /** Of those, the ones whose English column is NOT NULL. */
    protected array $requiredTranslatable = ['label'];

    protected $attributes = [
        'status' => 'active',
        'sort_order' => 0,
        'is_required' => false,
    ];

    protected $fillable = [
        'label_ar',
        'options_ar',
        'category_id',
        'key',
        'label',
        'type',
        'options',
        'is_required',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'options' => 'array',
        'options_ar' => 'array',
        'is_required' => 'boolean',
    ];

    /**
     * The select list as [{key, label}] in the current language: the Arabic label of a key when the
     * language is Arabic and there is one, else the English one, else the other language.
     */
    public function localizedOptions(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $arabic = collect($this->options_ar ?? [])->pluck('label', 'key');

        return collect($this->options ?? [])->map(function ($option) use ($arabic, $locale) {
            $en = $option['label'] ?? '';
            $ar = $arabic[$option['key']] ?? null;
            [$first, $second] = $locale === 'ar' ? [$ar, $en] : [$en, $ar];

            return ['key' => $option['key'], 'label' => filled($first) ? $first : ($second ?? '')];
        })->all();
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function values()
    {
        return $this->hasMany(ActivityFeatureValue::class);
    }
}
