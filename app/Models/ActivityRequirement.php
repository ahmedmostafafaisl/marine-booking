<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class ActivityRequirement extends Model
{
    use HasUuid, \App\Traits\HasArabicTranslations;

    /** English fields that also have an `_ar` column (see HasArabicTranslations). */
    protected array $translatable = ['text'];

    /** Of those, the ones whose English column is NOT NULL. */
    protected array $requiredTranslatable = ['text'];

    protected $attributes = [
        'is_mandatory' => true,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'text_ar',
        'activity_id',
        'text',
        'is_mandatory',
        'sort_order',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }
}
