<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class ActivityOption extends Model
{
    use HasUuid, \App\Traits\HasArabicTranslations;

    /** English fields that also have an `_ar` column (see HasArabicTranslations). */
    protected array $translatable = ['name', 'description'];

    /** Of those, the ones whose English column is NOT NULL. */
    protected array $requiredTranslatable = ['name'];

    protected $attributes = [
        'extra_price' => 0,
        'is_required' => false,
        'sort_order' => 0,
    ];

    protected $fillable = [
        'name_ar',
        'description_ar',
        'activity_id',
        'name',
        'description',
        'extra_price',
        'is_required',
        'max_quantity',
        'sort_order',
    ];

    protected $casts = [
        'extra_price' => 'decimal:2',
        'is_required' => 'boolean',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }
}
