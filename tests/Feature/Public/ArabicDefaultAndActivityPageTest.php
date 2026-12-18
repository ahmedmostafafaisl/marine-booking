<?php

namespace Tests\Feature\Public;

use App\Models\FeatureDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/** Website + dashboard open in Arabic by default, and the activity page shows every piece of content in the visitor's language. */
class ArabicDefaultAndActivityPageTest extends TestCase
{
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $a = $this->approvedProvider();
        $this->activity = $a['activity'];
        $this->activity->update([
            'status' => 'published', 'slug' => 'diving-10',
            'title' => 'Drift Dive', 'title_ar' => 'غوص الانجراف',
            'description' => 'A guided dive.', 'description_ar' => 'غوصة بصحبة مرشد.',
        ]);
        $gear = FeatureDefinition::create(['category_id' => $this->activity->category_id, 'key' => 'gear', 'label' => 'Equipment Included', 'label_ar' => 'المعدات المشمولة',
            'type' => 'multi_select', 'options' => [['key' => 'bcd', 'label' => 'BCD'], ['key' => 'regulator', 'label' => 'Regulator']],
            'options_ar' => [['key' => 'bcd', 'label' => 'سترة التحكم'], ['key' => 'regulator', 'label' => 'منظم التنفس']], 'is_required' => false, 'status' => 'active']);
        $this->activity->featureValues()->create(['feature_definition_id' => $gear->id, 'value_json' => ['bcd', 'regulator']]);
        $this->activity->requirements()->create(['text' => 'Bring swimwear', 'text_ar' => 'أحضر ملابس السباحة', 'is_mandatory' => true]);
        $this->activity->inclusions()->create(['type' => 'included', 'description' => 'Professional guide', 'description_ar' => 'مرشد محترف', 'sort_order' => 0]);
        $this->activity->inclusions()->create(['type' => 'excluded', 'description' => 'Gratuities/tips', 'description_ar' => 'البقشيش', 'sort_order' => 1]);
    }

    public function test_website_opens_in_arabic_by_default_and_everything_on_the_activity_page_is_arabic(): void
    {
        config(['app.web_default_locale' => 'ar']);

        $this->get('/activities/diving-10')->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('غوص الانجراف')->assertSee('غوصة بصحبة مرشد.')
            ->assertSee('المعدات المشمولة')->assertSee('سترة التحكم، منظم التنفس')
            ->assertSee('أحضر ملابس السباحة')->assertSee('مرشد محترف')->assertSee('البقشيش')
            ->assertDontSee('Drift Dive')->assertDontSee('Professional guide')->assertDontSee('Gratuities/tips')->assertDontSee('Regulator');
    }

    public function test_switching_to_english_shows_everything_in_english(): void
    {
        config(['app.web_default_locale' => 'ar']);

        $this->get('/locale/en')->assertRedirect();
        $this->get('/activities/diving-10')->assertOk()
            ->assertSee('Drift Dive')->assertSee('A guided dive.')->assertSee('Equipment Included')->assertSee('BCD, Regulator')
            ->assertSee('Bring swimwear')->assertSee('Professional guide')->assertSee('Gratuities/tips')
            ->assertDontSee('مرشد محترف');
    }

    public function test_an_inclusion_with_no_arabic_falls_back_to_english(): void
    {
        config(['app.web_default_locale' => 'ar']);
        $this->activity->inclusions()->create(['type' => 'included', 'description' => 'Towels', 'sort_order' => 2]);

        $this->get('/activities/diving-10')->assertOk()->assertSee('Towels');
    }

    public function test_dashboard_login_opens_in_arabic_by_default_and_a_choice_sticks(): void
    {
        config(['app.web_default_locale' => 'ar']);

        $this->get(route('admin.login'))->assertOk()->assertSee('dir="rtl"', false);

        $this->get('/admin/locale/en');
        $this->get(route('admin.login'))->assertOk()->assertSee('dir="ltr"', false);
    }

    public function test_default_can_be_switched_back_to_english_and_junk_values_fall_back_to_arabic(): void
    {
        config(['app.web_default_locale' => 'en']);
        $this->get('/activities/diving-10')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Drift Dive');

        config(['app.web_default_locale' => 'fr']);
        $this->get('/activities/diving-10')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_apis_are_not_affected_by_the_web_default(): void
    {
        config(['app.web_default_locale' => 'ar']);

        $this->getJson('/api/v1/customer-app/activities/' . $this->activity->id, ['Accept-Language' => 'en'])
            ->assertJsonPath('data.title', 'Drift Dive');
    }

    public function test_inclusions_api_takes_either_or_both_languages_and_rejects_neither(): void
    {
        $service = app(\App\Services\ActivityInclusionService::class);
        $rows = $service->sync($this->activity, [
            ['type' => 'included', 'description' => 'Lunch', 'description_ar' => 'غداء'],
            ['type' => 'excluded', 'description' => null, 'description_ar' => 'ضرائب'],
        ]);
        $this->assertSame('غداء', $rows[0]->description_ar);
        $this->assertSame('ضرائب', $rows[1]->fresh()->description_ar);

        $v = \Illuminate\Support\Facades\Validator::make(
            ['inclusions' => [['type' => 'included']]],
            (new \App\Http\Requests\Provider\Activity\SyncActivityInclusionsRequest())->rules()
        );
        $this->assertTrue($v->fails());
    }
}
