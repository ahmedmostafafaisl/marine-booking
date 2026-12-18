<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Arabic next to English, for the text people read: categories, activities, booking options, features, options and requirements.
 *
 * ONLY NEW COLUMNS, all nullable. The English columns (`title`, `name`, `label`, `text`, `description`, `options`, `value_text`) keep their name, type and data; the Arabic
 * one is the same name with `_ar`. A row can have English, Arabic, or both (the API requires at least one).
 */
return new class extends Migration
{
    /** table => [column => type] */
    private const COLUMNS = [
        'categories' => ['name_ar' => 'string', 'description_ar' => 'text'],
        'activities' => ['title_ar' => 'string', 'description_ar' => 'text'],
        'activity_booking_options' => ['name_ar' => 'string', 'description_ar' => 'text'],
        'feature_definitions' => ['label_ar' => 'string', 'options_ar' => 'json'],
        'activity_feature_values' => ['value_text_ar' => 'text'],
        'activity_options' => ['name_ar' => 'string', 'description_ar' => 'text'],
        'activity_requirements' => ['text_ar' => 'string'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $name => $type) {
                    $t->{$type}($name)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                $t->dropColumn(array_keys($columns));
            });
        }
    }
};
