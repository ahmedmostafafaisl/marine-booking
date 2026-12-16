<?php

namespace Tests\Concerns;

use App\Models\City;

/**
 * What a valid "create an activity" request needs. A city is required on create (active cities only), so every test that posts one asks this for the city
 * instead of repeating it. Overrides win, so a test can still send a bad or missing field on purpose.
 */
trait BuildsActivityPayloads
{
    protected function activeCity(array $attributes = []): City
    {
        static $n = 0;
        $n++;

        return City::create($attributes + [
            'name_en' => "Test City {$n}",
            'name_ar' => "مدينة {$n}",
            'slug' => 'test-city-' . $n . '-' . uniqid(),
            'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $overrides  a key set to a value replaces it; use unset on the result to leave one out */
    protected function activityPayload(int $categoryId, array $overrides = []): array
    {
        return array_merge([
            'category_id' => $categoryId,
            'city_id' => $this->activeCity()->id,
            'title' => 'Test Activity ' . uniqid(),
        ], $overrides);
    }
}
