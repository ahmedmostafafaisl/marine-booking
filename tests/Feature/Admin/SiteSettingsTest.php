<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->admin()->create();
        Admin::create(['user_id' => $user->id, 'job_title' => 'Test']);
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_the_website_is_unchanged_until_something_is_set(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(__('public.home.hero_title'))
            ->assertSee(__('public.footer.tagline'))
            ->assertSee('id="chat"', false)
            ->assertSee(__('public.chat.paragraph'));

        $this->getJson('/api/v1/public/settings/chat', ['Accept-Language' => 'ar'])->assertJsonPath('data.value', trans('public.chat.paragraph', [], 'ar'))->assertJsonPath('data.en', trans('public.chat.paragraph', [], 'en'));
    }

    public function test_every_group_page_renders_for_a_super_admin_in_both_languages(): void
    {
        $super = $this->staff('super_admin');

        foreach (array_keys(config('site_settings.groups')) as $group) {
            $this->actingAs($super, 'web')->get(route('admin.settings.show', $group))->assertOk();
        }

        app()->setLocale('ar');
        $this->actingAs($super, 'web')->get(route('admin.settings.show', 'chat'))->assertOk();
        $this->actingAs($super, 'web')->get(route('admin.settings.index'))->assertRedirect(route('admin.settings.show', 'header'));
        $this->actingAs($super, 'web')->get(route('admin.settings.show', 'nope'))->assertNotFound();
    }

    public function test_what_is_saved_shows_on_the_website_and_in_the_apis_in_both_languages(): void
    {
        $this->actingAs($this->staff('super_admin'), 'web')->put(route('admin.settings.update', 'chat'), [
            'paragraph' => ['en' => 'Chat with us any day.', 'ar' => 'تحدث معنا كل يوم.'],
        ])->assertRedirect()->assertSessionHas('status');

        $this->actingAs($this->staff('super_admin'), 'web')->put(route('admin.settings.update', 'header'), [
            'brand_name' => ['en' => 'Blue Wave', 'ar' => 'الموجة الزرقاء'], 'show_language_switcher' => '1', 'cta_url' => '/about',
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('Blue Wave')->assertSee('Chat with us any day.');

        $this->getJson('/api/v1/public/settings/chat')->assertOk()
            ->assertJsonPath('data.en', 'Chat with us any day.')
            ->assertJsonPath('data.ar', 'تحدث معنا كل يوم.')
            ->assertJsonPath('data.value', 'Chat with us any day.');

        $this->getJson('/api/v1/public/settings/chat', ['Accept-Language' => 'ar'])->assertJsonPath('data.value', 'تحدث معنا كل يوم.');
        $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonPath('data.header.brand_name.ar', 'الموجة الزرقاء')->assertJsonPath('data.header.cta_url', '/about');
        $this->getJson('/api/v1/customer-app/settings/chat', ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('data.value', 'تحدث معنا كل يوم.');
        $this->getJson('/api/v1/customer-app/site-settings')->assertOk()->assertJsonPath('data.chat.paragraph.en', 'Chat with us any day.');
    }

    public function test_emptying_a_field_brings_back_the_standard_text(): void
    {
        $super = $this->staff('super_admin');
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'footer'), ['tagline' => ['en' => 'Custom tagline', 'ar' => '']]);
        $this->assertDatabaseHas('site_settings', ['key' => 'footer.tagline.en']);
        $this->get('/')->assertSee('Custom tagline');

        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'footer'), ['tagline' => ['en' => '', 'ar' => '']]);
        $this->assertDatabaseMissing('site_settings', ['key' => 'footer.tagline.en']);
        $this->get('/')->assertSee(__('public.footer.tagline'));
    }

    public function test_contact_and_social_links_show_in_the_footer_and_a_section_can_be_hidden(): void
    {
        $super = $this->staff('super_admin');
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'contact'), ['email' => 'hello@example.com', 'phone' => '+966 50 123 4567'])->assertSessionHasNoErrors();
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'social'), ['instagram' => 'https://instagram.com/blue'])->assertSessionHasNoErrors();
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'sections'), ['show_why_us' => '1', 'show_featured' => '1', 'show_categories' => '1', 'show_how_it_works' => '1', 'show_app_cta' => '1'])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('hello@example.com')->assertSee('https://instagram.com/blue')->assertDontSee(__('public.home.top_rated_title').'</h2>', false);
        $this->assertSame('0', SiteSetting::where('key', 'sections.show_top_rated')->value('value'));
    }

    public function test_the_hidden_section_does_not_render(): void
    {
        $this->actingAs($this->staff('super_admin'), 'web')->put(route('admin.settings.update', 'sections'), ['show_categories' => '1', 'show_featured' => '1', 'show_top_rated' => '1', 'show_how_it_works' => '1', 'show_app_cta' => '1']);

        $this->get('/')->assertOk()->assertDontSee(__('public.home.why_us_title'));
    }

    public function test_links_must_be_safe_and_images_must_be_pictures(): void
    {
        Storage::fake('public');
        $super = $this->staff('super_admin');

        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'social'), ['instagram' => 'javascript:alert(1)'])->assertSessionHasErrors('instagram');
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'header'), ['cta_url' => 'javascript:alert(1)'])->assertSessionHasErrors('cta_url');
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'contact'), ['email' => 'nope'])->assertSessionHasErrors('email');
        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'header'), ['logo' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->assertDatabaseCount('site_settings', 0);

        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'header'), ['logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $path = SiteSetting::where('key', 'header.logo')->value('value');
        Storage::disk('public')->assertExists($path);

        $this->actingAs($super, 'web')->put(route('admin.settings.update', 'header'), ['remove_logo' => '1'])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseMissing('site_settings', ['key' => 'header.logo']);
    }

    public function test_only_those_with_the_settings_permissions_see_and_change_them(): void
    {
        $content = $this->staff('content_admin');
        $this->actingAs($content, 'web')->get(route('admin.settings.show', 'chat'))->assertForbidden();
        $this->actingAs($content, 'web')->put(route('admin.settings.update', 'chat'), ['paragraph' => ['en' => 'x']])->assertForbidden();

        $viewer = $this->staff('content_admin');
        $viewer->givePermissionTo('settings.view');
        $this->actingAs($viewer, 'web')->get(route('admin.settings.show', 'chat'))->assertOk();
        $this->actingAs($viewer, 'web')->put(route('admin.settings.update', 'chat'), ['paragraph' => ['en' => 'x']])->assertForbidden();
        $this->assertDatabaseCount('site_settings', 0);
    }
}
