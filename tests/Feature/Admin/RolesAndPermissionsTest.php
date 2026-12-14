<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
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

    public function test_a_super_admin_creates_a_role_with_permissions(): void
    {
        $this->actingAs($this->staff('super_admin'), 'web')
            ->post(route('admin.roles.store'), ['name' => 'finance_viewer', 'permissions' => ['payments.view', 'reports.view']])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::findByName('finance_viewer', 'web');
        $this->assertEqualsCanonicalizing(['payments.view', 'reports.view'], $role->permissions->pluck('name')->all());
    }

    public function test_a_super_admin_changes_the_permissions_of_a_role(): void
    {
        $role = Role::findByName('content_admin', 'web');

        $this->actingAs($this->staff('super_admin'), 'web')
            ->put(route('admin.roles.update', $role), ['permissions' => ['payments.view']])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertSame(['payments.view'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_nobody_else_creates_or_changes_or_deletes_a_role_even_with_the_roles_permissions(): void
    {
        $admin = $this->staff('admin');
        $admin->givePermissionTo(['roles.view', 'roles.create', 'roles.update', 'roles.delete']);
        $custom = Role::create(['name' => 'temp_role', 'guard_name' => 'web']);

        $this->actingAs($admin, 'web')->get(route('admin.roles.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.roles.create'))->assertForbidden();
        $this->actingAs($admin, 'web')->post(route('admin.roles.store'), ['name' => 'sneaky_role'])->assertForbidden();
        $this->actingAs($admin, 'web')->put(route('admin.roles.update', $custom), ['permissions' => ['users.view']])->assertForbidden();
        $this->actingAs($admin, 'web')->delete(route('admin.roles.destroy', $custom))->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'sneaky_role']);
        $this->assertDatabaseHas('roles', ['name' => 'temp_role']);
    }

    public function test_someone_without_roles_view_cannot_even_look(): void
    {
        $this->actingAs($this->staff('content_admin'), 'web')->get(route('admin.roles.index'))->assertForbidden();
    }

    public function test_the_super_admin_role_and_the_reserved_permissions_stay_as_they_are(): void
    {
        $super = $this->staff('super_admin');
        $before = Role::findByName('super_admin', 'web')->permissions->count();

        $this->actingAs($super, 'web')->put(route('admin.roles.update', Role::findByName('super_admin', 'web')), ['permissions' => ['users.view']])->assertForbidden();
        $this->assertSame($before, Role::findByName('super_admin', 'web')->permissions()->count());

        // roles.* cannot be handed to another role
        $this->actingAs($super, 'web')->post(route('admin.roles.store'), ['name' => 'power_role', 'permissions' => ['roles.update']])->assertSessionHasErrors('permissions.*');
        $this->assertDatabaseMissing('roles', ['name' => 'power_role']);
    }

    public function test_a_system_role_keeps_its_name_and_cannot_be_deleted(): void
    {
        $super = $this->staff('super_admin');
        $role = Role::findByName('support_admin', 'web');

        $this->actingAs($super, 'web')->put(route('admin.roles.update', $role), ['name' => 'renamed', 'permissions' => []])->assertSessionHasErrors('name');
        $this->actingAs($super, 'web')->delete(route('admin.roles.destroy', $role))->assertForbidden();
        $this->assertDatabaseHas('roles', ['name' => 'support_admin']);
    }

    public function test_a_role_that_is_in_use_cannot_be_deleted_but_an_unused_one_can(): void
    {
        $super = $this->staff('super_admin');
        $used = Role::create(['name' => 'used_role', 'guard_name' => 'web']);
        $free = Role::create(['name' => 'free_role', 'guard_name' => 'web']);
        $this->staff('admin')->assignRole($used);

        $this->actingAs($super, 'web')->delete(route('admin.roles.destroy', $used))->assertForbidden();
        $this->actingAs($super, 'web')->delete(route('admin.roles.destroy', $free))->assertRedirect(route('admin.roles.index'));

        $this->assertDatabaseHas('roles', ['name' => 'used_role']);
        $this->assertDatabaseMissing('roles', ['name' => 'free_role']);
    }

    public function test_the_overview_and_the_forms_render_in_both_languages(): void
    {
        $super = $this->staff('super_admin');

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $this->actingAs($super, 'web')->withSession(['locale' => $locale])->get(route('admin.roles.index'))->assertOk();
            $this->actingAs($super, 'web')->get(route('admin.permissions.index'))->assertOk()->assertSee('users.view');
            $this->actingAs($super, 'web')->get(route('admin.roles.create'))->assertOk();
            $this->actingAs($super, 'web')->get(route('admin.roles.edit', Role::findByName('admin', 'web')))->assertOk();
        }
    }

    public function test_a_custom_role_can_be_given_to_a_staff_member(): void
    {
        $super = $this->staff('super_admin');
        Role::create(['name' => 'auditor', 'guard_name' => 'web'])->givePermissionTo(Permission::findByName('payments.view', 'web'));

        $this->actingAs($super, 'web')->post(route('admin.users.store'), [
            'name' => 'Aud Itor', 'email' => 'auditor@example.com', 'phone' => '+966500000123', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123', 'role' => 'auditor', 'job_title' => 'Auditor',
        ])->assertSessionDoesntHaveErrors('role');
    }
}
