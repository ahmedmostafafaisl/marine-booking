<?php

namespace Tests\Feature\Provider;

use App\Models\Activity;
use App\Models\FeatureDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActivityPayloads;
use Tests\Concerns\BuildsCustomerAppScenarios;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/**
 * Activity content in Arabic and English: the English fields keep their names, the Arabic ones are `<field>_ar`, all nullable, and every
 * text needs at least one of the two languages.
 */
class ActivityBilingualContentTest extends TestCase
{
    use BuildsActivityPayloads;
    use BuildsCustomerAppScenarios;
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->approvedProvider();
    }

    private function api(string $method, string $url, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer {$this->a['token']}", 'Accept' => 'application/json'])->json($method, "/api/v1/provider{$url}", $data);
    }

    private function create(array $data)
    {
        return $this->api('POST', '/activities', array_merge(['category_id' => $this->a['activity']->category_id, 'city_id' => $this->activeCity()->id], $data));
    }

    public function test_arabic_only_activity_with_nested_lists_is_created(): void
    {
        $r = $this->create([
            'title_ar' => 'رحلة اليخت', 'description_ar' => 'وصف عربي',
            'options' => [['name_ar' => 'وجبة', 'description_ar' => 'غداء']],
            'requirements' => [['text_ar' => 'إحضار هوية']],
            'booking_options' => [['name_ar' => 'للفرد', 'booking_model' => 'per_person']],
        ])->assertCreated();

        $d = $r->json('data');
        $this->assertSame('رحلة اليخت', $d['title_ar']);
        $this->assertSame('وصف عربي', $d['description_ar']);
        $this->assertSame('وجبة', $d['options'][0]['name_ar']);
        $this->assertSame('إحضار هوية', $d['requirements'][0]['text_ar']);
        $this->assertSame('للفرد', $d['booking_options'][0]['name_ar']);
        $this->assertNotSame('', Activity::latest('id')->first()->slug);
    }

    public function test_english_only_and_both_languages_still_work(): void
    {
        $en = $this->create(['title' => 'Yacht Trip'])->assertCreated()->json('data');
        $this->assertSame('Yacht Trip', $en['title']);
        $this->assertNull($en['title_ar']);

        $both = $this->create(['title' => 'Boat', 'title_ar' => 'قارب'])->assertCreated()->json('data');
        $this->assertSame(['Boat', 'قارب'], [$both['title'], $both['title_ar']]);
    }

    public function test_a_text_with_neither_language_is_refused_at_every_level(): void
    {
        $this->create(['description' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['title', 'title_ar']);
        $this->create(['title' => 'T', 'options' => [['description' => 'x']]])->assertStatus(422)->assertJsonValidationErrors(['options.0.name', 'options.0.name_ar']);
        $this->create(['title' => 'T', 'requirements' => [['is_mandatory' => true]]])->assertStatus(422)->assertJsonValidationErrors(['requirements.0.text', 'requirements.0.text_ar']);
        $this->create(['title' => 'T', 'booking_options' => [['booking_model' => 'per_person']]])->assertStatus(422)->assertJsonValidationErrors(['booking_options.0.name', 'booking_options.0.name_ar']);
    }

    public function test_update_adds_arabic_leaves_english_and_cannot_blank_both(): void
    {
        $uuid = $this->a['activity']->uuid;
        $title = $this->a['activity']->title;

        $this->api('PUT', "/activities/{$uuid}", ['title_ar' => 'عنوان'])->assertOk();
        $fresh = $this->a['activity']->fresh();
        $this->assertSame([$title, 'عنوان'], [$fresh->title, $fresh->title_ar]);

        // English removed, Arabic stays: fine. Both removed: refused.
        $this->api('PUT', "/activities/{$uuid}", ['title' => null])->assertOk();
        $this->api('PUT', "/activities/{$uuid}", ['title_ar' => null])->assertStatus(422)->assertJsonValidationErrors(['title', 'title_ar']);
    }

    public function test_standalone_lists_and_booking_option_endpoints_take_arabic(): void
    {
        $uuid = $this->a['activity']->uuid;

        $this->api('PUT', "/activities/{$uuid}/options", ['options' => [['name_ar' => 'مظلة']]])->assertOk();
        $this->api('PUT', "/activities/{$uuid}/requirements", ['requirements' => [['text_ar' => 'شرط']]])->assertOk();
        $this->api('PUT', "/activities/{$uuid}/options", ['options' => [['description' => 'x']]])->assertStatus(422);

        $created = $this->api('POST', "/activities/{$uuid}/booking-options", ['name_ar' => 'باقة', 'booking_model' => 'per_person'])->assertCreated()->json('data');
        $this->assertSame('باقة', $created['name_ar']);
        $this->api('PUT', "/activities/{$uuid}/booking-options/{$created['uuid']}", ['name_ar' => null])->assertStatus(422);
        $this->api('PUT', "/activities/{$uuid}/booking-options/{$created['uuid']}", ['name' => 'Package'])->assertOk();
    }

    public function test_text_features_take_an_arabic_value_and_a_required_one_accepts_either_language(): void
    {
        $category = $this->a['activity']->category_id;
        FeatureDefinition::create(['category_id' => $category, 'key' => 'guide', 'label' => 'Guide', 'label_ar' => 'المرشد', 'type' => 'text', 'is_required' => true, 'status' => 'active']);
        $uuid = $this->a['activity']->uuid;

        $this->api('PUT', "/activities/{$uuid}/features", ['features' => []])->assertStatus(422);
        $this->api('PUT', "/activities/{$uuid}/features", ['features_ar' => ['guide' => 'مرشد محلي']])->assertOk();

        $f = collect($this->api('GET', "/activities/{$uuid}")->json('data.features'))->firstWhere('key', 'guide');
        $this->assertSame(['المرشد', 'مرشد محلي'], [$f['label_ar'], $f['value_ar']]);

        // Sending only English later does not wipe the Arabic.
        $this->api('PUT', "/activities/{$uuid}/features", ['features' => ['guide' => 'Local guide']])->assertOk();
        $f = collect($this->api('GET', "/activities/{$uuid}")->json('data.features'))->firstWhere('key', 'guide');
        $this->assertSame(['Local guide', 'مرشد محلي'], [$f['value'], $f['value_ar']]);

        $this->api('PUT', "/activities/{$uuid}/features", ['features_ar' => ['nope' => 'x']])->assertStatus(422);
    }

    public function test_customer_app_and_website_show_the_language_asked_for_with_fallback(): void
    {
        $activity = $this->a['activity'];
        $activity->update(['title' => 'Yacht Trip', 'title_ar' => 'رحلة يخت', 'description' => 'English text', 'description_ar' => null]);
        $activity->category->update(['name' => 'Boats', 'name_ar' => 'قوارب']);

        $ar = $this->ca(null, 'GET', "/activities/{$activity->id}", [], ['Accept-Language' => 'ar'])->assertOk()->json('data');
        $this->assertSame(['رحلة يخت', 'قوارب', 'English text'], [$ar['title'], $ar['category']['name'], $ar['description']]); // description falls back to English

        $en = $this->ca(null, 'GET', "/activities/{$activity->id}", [], ['Accept-Language' => 'en'])->assertOk()->json('data');
        $this->assertSame(['Yacht Trip', 'Boats'], [$en['title'], $en['category']['name']]);

        $this->withSession(['public_locale' => 'ar'])->get("/activities/{$activity->slug}")->assertOk()->assertSee('رحلة يخت')->assertSee('قوارب');
        $this->withSession(['public_locale' => 'en'])->get("/activities/{$activity->slug}")->assertOk()->assertSee('Yacht Trip')->assertDontSee('رحلة يخت');
    }

    public function test_customer_search_finds_an_arabic_title(): void
    {
        $this->a['activity']->update(['title' => 'Yacht Trip', 'title_ar' => 'رحلة يخت']);
        $ids = collect($this->ca(null, 'GET', '/activities', ['q' => 'يخت'])->assertOk()->json('data'))->pluck('id');
        $this->assertContains($this->a['activity']->id, $ids->all());
    }
}
