<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\FeatureDefinition;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/** The dashboard side of the Arabic/English content: both inputs on every form, "at least one language", and language-specific display. */
class DashboardBilingualContentTest extends TestCase
{
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->a = $this->approvedProvider();
    }

    private function admin()
    {
        $user = User::factory()->admin()->create();
        Admin::create(['user_id' => $user->id, 'job_title' => 'Test']);
        $user->syncRoles(['super_admin']);

        return $this->actingAs($user, 'web');
    }

    public function test_feature_definition_takes_arabic_label_and_option_labels_matched_by_key(): void
    {
        $category = $this->a['activity']->category_id;
        $this->admin()->post(route('admin.feature-definitions.store'), [
            'category_id' => $category, 'label' => 'Level', 'label_ar' => 'المستوى', 'key' => 'level', 'type' => 'select',
            'options' => "easy|Easy\nhard|Hard", 'options_ar' => "easy|سهل\nhard|صعب", 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $d = FeatureDefinition::where('key', 'level')->firstOrFail();
        $this->assertSame('المستوى', $d->label_ar);
        $this->assertSame([['key' => 'easy', 'label' => 'سهل'], ['key' => 'hard', 'label' => 'صعب']], $d->options_ar);

        app()->setLocale('ar');
        $this->assertSame('سهل', $d->localizedOptions()[0]['label']);
        app()->setLocale('en');
        $this->assertSame('Easy', $d->localizedOptions()[0]['label']);
    }

    public function test_feature_definition_in_arabic_only_derives_its_keys_from_the_arabic_list(): void
    {
        $this->admin()->post(route('admin.feature-definitions.store'), [
            'category_id' => $this->a['activity']->category_id, 'label_ar' => 'اللون', 'key' => 'colour', 'type' => 'select',
            'options_ar' => "red|أحمر\nblue|أزرق", 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $d = FeatureDefinition::where('key', 'colour')->firstOrFail();
        $this->assertSame(['red', 'blue'], array_column($d->options, 'key'));
        app()->setLocale('en');
        $this->assertSame('أحمر', $d->localizedOptions()[0]['label']); // no English label: the Arabic one is shown
    }

    public function test_feature_definition_needs_a_label_and_a_list_in_some_language(): void
    {
        $this->admin()->post(route('admin.feature-definitions.store'), [
            'category_id' => $this->a['activity']->category_id, 'key' => 'x', 'type' => 'select', 'status' => 'active',
        ])->assertSessionHasErrors(['label', 'label_ar', 'options', 'options_ar']);
    }

    public function test_admin_edits_an_activity_in_arabic_and_the_requirements_in_both(): void
    {
        $activity = $this->a['activity'];
        $admin = $this->admin();

        $admin->put(route('admin.activities.update', $activity), [
            'category_id' => $activity->category_id, 'title' => $activity->title, 'title_ar' => 'عنوان عربي', 'description_ar' => 'وصف',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['عنوان عربي', 'وصف'], [$activity->fresh()->title_ar, $activity->fresh()->description_ar]);

        $admin->put(route('admin.activities.requirements', $activity), ['requirements' => [
            ['text' => 'Bring ID', 'text_ar' => 'أحضر الهوية'], ['text_ar' => 'ملابس سباحة'], [],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['أحضر الهوية', 'ملابس سباحة'], $activity->requirements()->orderBy('sort_order')->pluck('text_ar')->all());
    }

    public function test_dashboard_pages_follow_the_dashboard_language_and_forms_keep_raw_values(): void
    {
        $activity = $this->a['activity'];
        $activity->update(['title' => 'Yacht Trip', 'title_ar' => 'رحلة يخت']);

        $this->admin()->withSession(['admin_locale' => 'ar'])->get(route('admin.activities.index'))->assertOk()->assertSee('رحلة يخت');
        $this->admin()->withSession(['admin_locale' => 'en'])->get(route('admin.activities.index'))->assertOk()->assertSee('Yacht Trip');

        // The edit form shows each language in its own input (never the fallback), so saving cannot copy one into the other.
        $activity->update(['title_ar' => null]);
        $html = $this->admin()->withSession(['admin_locale' => 'ar'])->get(route('admin.activities.edit', $activity))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="title"[^>]*value="Yacht Trip"/', $html);
        $this->assertMatchesRegularExpression('/name="title_ar"[^>]*value=""/', $html);
    }
}
