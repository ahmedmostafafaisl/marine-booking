<?php

namespace Tests\Feature\Provider;

use App\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsActivityPayloads;
use Tests\Concerns\BuildsProviderAppScenarios;
use Tests\TestCase;

/**
 * The city of an activity. Create needs an ACTIVE city. An edit is partial like every other field: a city that is left out is left alone (older
 * activities have none), a city that is sent must be an active one and can not be emptied.
 */
class ActivityCityValidationTest extends TestCase
{
    use BuildsActivityPayloads;
    use BuildsProviderAppScenarios;
    use RefreshDatabase;

    private array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->approvedProvider();
    }

    private function send(string $method, string $url, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer {$this->a['token']}", 'Accept' => 'application/json'])->json($method, $url, $data);
    }

    private function create(array $payload)
    {
        return $this->send('POST', '/api/v1/provider/activities', $payload);
    }

    private function edit(array $payload)
    {
        return $this->send('PUT', "/api/v1/provider/activities/{$this->a['activity']->uuid}", $payload);
    }

    public function test_create_without_a_city_is_refused_and_stores_nothing(): void
    {
        $payload = $this->activityPayload($this->a['activity']->category_id, ['title' => 'No city']);
        unset($payload['city_id']);

        $this->create($payload)->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->assertDatabaseMissing('activities', ['title' => 'No city']);
    }

    public function test_create_with_a_null_or_unknown_city_is_refused(): void
    {
        $this->create($this->activityPayload($this->a['activity']->category_id, ['city_id' => null]))->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->create($this->activityPayload($this->a['activity']->category_id, ['city_id' => 999999]))->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->create($this->activityPayload($this->a['activity']->category_id, ['city_id' => 'abc']))->assertStatus(422)->assertJsonValidationErrors('city_id');
    }

    public function test_create_in_an_inactive_city_is_refused(): void
    {
        $closed = $this->activeCity(['is_active' => false]);

        $this->create($this->activityPayload($this->a['activity']->category_id, ['city_id' => $closed->id, 'title' => 'Closed city']))
            ->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->assertDatabaseMissing('activities', ['title' => 'Closed city']);
    }

    public function test_create_in_an_active_city_keeps_that_city(): void
    {
        $city = $this->activeCity();

        $r = $this->create($this->activityPayload($this->a['activity']->category_id, ['city_id' => $city->id, 'title' => 'Good city']))->assertCreated();

        $this->assertSame($city->id, Activity::where('title', 'Good city')->value('city_id'));
        $this->assertNotNull($r->json('data'));
    }

    public function test_an_edit_that_leaves_the_city_out_leaves_it_alone(): void
    {
        $city = $this->activeCity();
        $this->a['activity']->update(['city_id' => $city->id]);

        $this->edit(['title' => 'Renamed only'])->assertOk();

        $this->assertSame([$city->id, 'Renamed only'], [$this->a['activity']->fresh()->city_id, $this->a['activity']->fresh()->title]);
    }

    public function test_an_older_activity_without_a_city_can_still_be_edited(): void
    {
        $this->a['activity']->update(['city_id' => null]);

        $this->edit(['title' => 'Still editable'])->assertOk();
        $this->assertNull($this->a['activity']->fresh()->city_id);
    }

    public function test_an_edit_can_move_the_activity_to_another_active_city(): void
    {
        $new = $this->activeCity();

        $this->edit(['city_id' => $new->id])->assertOk();

        $this->assertSame($new->id, $this->a['activity']->fresh()->city_id);
    }

    public function test_an_edit_can_not_empty_or_inactivate_the_city(): void
    {
        $city = $this->activeCity();
        $this->a['activity']->update(['city_id' => $city->id]);
        $closed = $this->activeCity(['is_active' => false]);

        $this->edit(['city_id' => null])->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->edit(['city_id' => $closed->id])->assertStatus(422)->assertJsonValidationErrors('city_id');
        $this->edit(['city_id' => 999999])->assertStatus(422)->assertJsonValidationErrors('city_id');

        $this->assertSame($city->id, $this->a['activity']->fresh()->city_id);
    }
}
