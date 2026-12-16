<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Who can open the admin activities list. (Approving, rejecting and re-publishing an activity are gone: nobody approves an activity, the admin approves the PROVIDER. What an admin
 * can still do to an activity, suspend it and lift that, is in ActivitySuspensionTest.)
 */
class ActivityModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function makeAdmin(string $role): User
    {
        $user = User::factory()->admin()->create();
        Admin::create(['user_id' => $user->id, 'job_title' => 'Test']);
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_support_admin_cannot_access_activities_queue(): void
    {
        $admin = $this->makeAdmin('support_admin'); // has no activities.* permissions at all

        $response = $this->actingAs($admin, 'web')->get(route('admin.activities.index'));

        $response->assertStatus(403);
    }
}
