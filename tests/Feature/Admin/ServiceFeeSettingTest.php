<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\SiteSetting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\PlatformFees;
use App\Support\Money\CheckoutTotals;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The customer service fee percent: set in the dashboard (Settings > Fees), falls back to CUSTOMER_SERVICE_FEE_PERCENT, and is applied by the one shared formula. */
class ServiceFeeSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(string $role)
    {
        $user = User::factory()->admin()->create();
        Admin::create(['user_id' => $user->id, 'job_title' => 'Test']);
        $user->syncRoles([$role]);

        return $this->actingAs($user, 'web');
    }

    public function test_the_page_shows_the_env_value_until_one_is_saved(): void
    {
        config(['customer_app.service_fee_percent' => 2.5]);

        $this->staff('super_admin')->get(route('admin.fees.edit'))->assertOk()->assertSee('2.5')->assertSee(__('admin.settings.groups.fees'));
        $this->assertSame(2.5, app(PlatformFees::class)->serviceFeePercent());
    }

    public function test_a_super_admin_saves_it_and_every_total_follows(): void
    {
        config(['customer_app.service_fee_percent' => 0]);

        $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => '0.01'])->assertRedirect(route('admin.fees.edit'))->assertSessionHasNoErrors();

        $this->assertSame(0.01, app(PlatformFees::class)->serviceFeePercent());
        // 0.01% of 900 = 0.09, total 900.09.
        $this->assertSame(['service_fee' => 0.09, 'vat' => 0.0, 'total' => 900.09], CheckoutTotals::compute(900, 0));

        // Saved again with a new value: the change is seen at once (no stale cache).
        $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(45.0, CheckoutTotals::compute(900, 0)['service_fee']);
    }

    public function test_emptying_the_field_goes_back_to_the_env_value(): void
    {
        config(['customer_app.service_fee_percent' => 1.5]);
        $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => '7'])->assertSessionHasNoErrors();
        $this->assertSame(7.0, app(PlatformFees::class)->serviceFeePercent());

        $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => ''])->assertSessionHasNoErrors();

        $this->assertSame(1.5, app(PlatformFees::class)->serviceFeePercent());
        $this->assertSame(0, SiteSetting::where('key', PlatformFees::SERVICE_FEE_KEY)->count());
    }

    public function test_only_a_number_from_0_to_100_with_up_to_four_decimals_is_accepted(): void
    {
        foreach (['-1', '101', 'abc', '1.23456', '1,5', '1e2'] as $bad) {
            $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => $bad])->assertSessionHasErrors('customer_service_fee_percent');
        }
        $this->assertSame(0, SiteSetting::where('key', PlatformFees::SERVICE_FEE_KEY)->count());

        foreach (['0', '100', '12.5', '0.0001'] as $ok) {
            $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => $ok])->assertSessionHasNoErrors();
        }
    }

    public function test_staff_without_the_settings_permission_can_neither_see_nor_change_it(): void
    {
        $this->staff('support_admin')->get(route('admin.fees.edit'))->assertForbidden();
        $this->staff('support_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => '9'])->assertForbidden();
        $this->assertSame(0, SiteSetting::where('key', PlatformFees::SERVICE_FEE_KEY)->count());
    }

    public function test_the_fee_is_not_published_by_the_public_settings_api(): void
    {
        $this->staff('super_admin')->put(route('admin.fees.update'), ['customer_service_fee_percent' => '3'])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('service_fee', (string) $this->getJson('/api/v1/public/settings')->getContent());
    }

    public function test_a_float_is_written_as_the_short_number_even_when_php_ini_asks_for_more_digits(): void
    {
        ini_set('serialize_precision', '20');
        $this->assertNotSame('0.09', json_encode(0.09), 'the ini value is in force');

        (new AppServiceProvider($this->app))->register();

        $this->assertSame('{"service_fee":0.09,"total":900.09}', json_encode(['service_fee' => 0.09, 'total' => 900.09]));
    }
}
