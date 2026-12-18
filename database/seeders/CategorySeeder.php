<?php

namespace Database\Seeders;

use App\Models\Category;
use Database\Seeders\Concerns\ArabicCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    /**
     * The English name stays in `name`; the Arabic one goes in `name_ar`. A category that already exists gets
     * its Arabic name only if it has none, so a name an admin typed is never overwritten.
     */
    public function run(): void
    {
        $categories = [
            'Diving',
            'Snorkeling',
            'Fishing',
            'Boat Trips',
            'Yacht Trips',
            'Parasailing',
            'Jet Ski',
            'Kayaking',
            'Sea Safari',
            'Island Trips',
            'Dolphin Watching',
            'Sailing',
        ];

        foreach ($categories as $index => $name) {
            $category = Category::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'name_ar' => ArabicCatalog::t($name), 'status' => 'active', 'sort_order' => $index]
            );

            if ($category->name_ar === null && ($ar = ArabicCatalog::t($name)) !== null) {
                $category->update(['name_ar' => $ar]);
            }
        }

        $this->command->info('Categories seeded: ' . implode(', ', $categories));
    }
}
