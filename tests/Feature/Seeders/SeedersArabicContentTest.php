<?php

namespace Tests\Feature\Seeders;

use App\Models\Activity;
use App\Models\ActivityBookingOption;
use App\Models\ActivityFeatureValue;
use App\Models\ActivityOption;
use App\Models\ActivityRequirement;
use App\Models\Category;
use App\Models\FeatureDefinition;
use Database\Seeders\ActivitySeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\FeatureDefinitionSeeder;
use Database\Seeders\ProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo seeders write the Arabic next to the English, and fill in the Arabic of rows that were seeded before the columns existed. */
class SeedersArabicContentTest extends TestCase
{
    use RefreshDatabase;

    private function seedChain(): void
    {
        $this->seed(ProviderSeeder::class);
        $this->seed(CustomerSeeder::class);
        $this->seed(CategorySeeder::class);
        $this->seed(FeatureDefinitionSeeder::class);
        $this->seed(ActivitySeeder::class);
    }

    public function test_every_demo_text_has_its_arabic_twin(): void
    {
        $this->seedChain();

        $this->assertSame(0, Category::whereNull('name_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereNull('label_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereIn('type', ['select', 'multi_select'])->whereNull('options_ar')->count());
        $this->assertSame(0, Activity::whereNull('title_ar')->orWhereNull('description_ar')->count());
        $this->assertSame(0, ActivityOption::whereNull('name_ar')->count());
        $this->assertSame(0, ActivityRequirement::whereNull('text_ar')->count());
        $this->assertSame(0, ActivityBookingOption::whereNull('name_ar')->count());
        $this->assertSame(0, ActivityFeatureValue::whereHas('featureDefinition', fn ($q) => $q->where('type', 'text'))->whereNull('value_text_ar')->count());
        $this->assertGreaterThan(0, ActivityFeatureValue::whereNotNull('value_text_ar')->count());
    }

    public function test_the_english_text_is_exactly_what_it_was_and_the_arabic_is_arabic(): void
    {
        $this->seedChain();

        $diving = Category::where('slug', 'diving')->firstOrFail();
        $this->assertSame(['Diving', 'الغوص'], [$diving->name, $diving->name_ar]);

        $a = Activity::where('slug', 'diving-1')->firstOrFail();
        $this->assertStringContainsString(' - ', $a->title);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $a->title_ar);
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $a->title_ar);
        $this->assertStringNotContainsString('%s', $a->description_ar);

        $select = FeatureDefinition::where('category_id', $diving->id)->where('key', 'difficulty')->firstOrFail();
        $this->assertSame([['key' => 'beginner', 'label' => 'مبتدئ'], ['key' => 'intermediate', 'label' => 'متوسط'], ['key' => 'advanced', 'label' => 'متقدم']], $select->options_ar);
        $this->assertSame('Beginner', $select->options[0]['label']);
    }

    public function test_seeding_again_changes_nothing_and_never_overwrites_an_admins_arabic(): void
    {
        $this->seedChain();
        Category::where('slug', 'diving')->update(['name_ar' => 'غوص (عدّلها المدير)']);
        $counts = [Category::count(), Activity::count(), ActivityOption::count(), FeatureDefinition::count()];

        $this->seed(CategorySeeder::class);
        $this->seed(FeatureDefinitionSeeder::class);
        $this->seed(ActivitySeeder::class);

        $this->assertSame($counts, [Category::count(), Activity::count(), ActivityOption::count(), FeatureDefinition::count()]);
        $this->assertSame('غوص (عدّلها المدير)', Category::where('slug', 'diving')->value('name_ar'));
    }

    public function test_rows_seeded_before_the_columns_existed_get_their_arabic(): void
    {
        $this->seedChain();

        Category::query()->update(['name_ar' => null]);
        FeatureDefinition::query()->update(['label_ar' => null, 'options_ar' => null]);
        Activity::query()->update(['title_ar' => null, 'description_ar' => null]);
        ActivityOption::query()->update(['name_ar' => null]);
        ActivityRequirement::query()->update(['text_ar' => null]);
        ActivityBookingOption::query()->update(['name_ar' => null]);
        ActivityFeatureValue::query()->update(['value_text_ar' => null]);

        $this->seed(CategorySeeder::class);
        $this->seed(FeatureDefinitionSeeder::class);
        $this->seed(ActivitySeeder::class);

        $this->test_every_demo_text_has_its_arabic_twin();
    }

    public function test_bulk_data_carries_arabic_and_fills_in_older_rows(): void
    {
        config(['seeding.bulk_scale' => 0.003]);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(CategorySeeder::class);
        $this->seed(FeatureDefinitionSeeder::class);
        $this->seed(\Database\Seeders\Bulk\BulkDatabaseSeeder::class);

        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('categories')->whereNull('name_ar')->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('activities')->where('slug', 'like', '%'.\Database\Seeders\Bulk\BulkSeeder::ACTIVITY_SLUG_MARK.'%')->whereNull('title_ar')->count());
        $this->assertGreaterThan(0, Activity::where('slug', 'like', '%'.\Database\Seeders\Bulk\BulkSeeder::ACTIVITY_SLUG_MARK.'%')->count());
        $this->assertSame(0, ActivityOption::whereNull('name_ar')->count());
        $this->assertSame(0, ActivityRequirement::whereNull('text_ar')->count());
        $this->assertSame(0, ActivityBookingOption::whereNull('name_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereNull('label_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereNotNull('options')->whereNull('options_ar')->count());

        // The English is untouched and the Arabic is Arabic.
        $title = Activity::whereNotNull('title_ar')->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $title->title_ar);
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', (string) $title->description_ar);

        // Older rows: no Arabic, run the seeders again, they get it.
        ActivityOption::query()->update(['name_ar' => null]);
        ActivityRequirement::query()->update(['text_ar' => null]);
        FeatureDefinition::query()->update(['label_ar' => null, 'options_ar' => null]);
        $this->seed(\Database\Seeders\Bulk\BulkDatabaseSeeder::class);
        $this->assertSame(0, ActivityOption::whereNull('name_ar')->count());
        $this->assertSame(0, ActivityRequirement::whereNull('text_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereNull('label_ar')->count());
        $this->assertSame(0, FeatureDefinition::whereNotNull('options')->whereNull('options_ar')->count());
    }
}
