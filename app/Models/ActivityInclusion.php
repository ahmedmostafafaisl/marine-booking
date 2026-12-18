<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class ActivityInclusion extends Model
{
    use HasUuid, \App\Traits\HasArabicTranslations;

    /** English fields that also have an `_ar` column (see HasArabicTranslations). */
    protected array $translatable = ['description'];

    /** Of those, the ones whose English column is NOT NULL. */
    protected array $requiredTranslatable = ['description'];

    protected $attributes = [
        'sort_order' => 0,
    ];

    protected $fillable = [
        'activity_id',
        'type',
        'description',
        'description_ar',
        'sort_order',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }
}
