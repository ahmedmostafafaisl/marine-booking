<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryBilingualTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        Admin::create(['user_id' => $user->id, 'job_title' => 'Test']);
        $user->syncRoles(['content_admin']);

        return $user;
    }

    private function store(array $data)
    {
        return $this->actingAs($this->admin(), 'web')->post(route('admin.categories.store'), $data + ['status' => 'active']);
    }

    public function test_english_only_is_accepted(): void
    {
        $this->store(['name' => 'Diving'])->assertSessionHasNoErrors();
        $c = Category::firstOrFail();
        $this->assertSame('Diving', $c->name);
        $this->assertNull($c->name_ar);
        $this->assertSame('diving', $c->slug);
    }

    public function test_arabic_only_is_accepted_and_gets_a_slug(): void
    {
        $this->store(['name_ar' => 'الغوص', 'description_ar' => 'وصف'])->assertSessionHasNoErrors();
        $c = Category::firstOrFail();
        $this->assertSame('الغوص', $c->name_ar);
        $this->assertSame('', $c->getRawOriginal('name'));
        $this->assertNotSame('', $c->slug);
    }

    public function test_both_languages_are_stored_independently(): void
    {
        $this->store(['name' => 'Diving', 'name_ar' => 'الغوص'])->assertSessionHasNoErrors();
        $c = Category::firstOrFail();
        $this->assertSame(['Diving', 'الغوص'], [$c->name, $c->name_ar]);
    }

    public function test_neither_language_is_rejected(): void
    {
        $this->store(['description' => 'x'])->assertSessionHasErrors(['name', 'name_ar']);
        $this->assertSame(0, Category::count());
    }

    public function test_localized_display_follows_locale_with_fallback(): void
    {
        $c = Category::create(['name' => 'Diving', 'name_ar' => 'الغوص', 'slug' => 'd', 'status' => 'active']);
        app()->setLocale('ar');
        $this->assertSame('الغوص', $c->localized('name'));
        app()->setLocale('en');
        $this->assertSame('Diving', $c->localized('name'));
        $c->name_ar = null;
        app()->setLocale('ar');
        $this->assertSame('Diving', $c->localized('name'));
    }

    public function test_update_can_add_arabic_without_touching_english(): void
    {
        $c = Category::create(['name' => 'Diving', 'slug' => 'diving', 'status' => 'active']);
        $this->actingAs($this->admin(), 'web')->put(route('admin.categories.update', $c), [
            'name' => 'Diving', 'name_ar' => 'الغوص', 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('Diving', $c->name);
        $this->assertSame('الغوص', $c->name_ar);
        $this->assertSame('diving', $c->slug);
    }
}
