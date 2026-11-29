<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlatformAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_are_sent_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    #[Test]
    public function shop_users_even_owners_get_a_404_so_the_area_stays_hidden(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/shops')->assertNotFound();
    }

    #[Test]
    public function a_platform_admin_can_open_the_admin_area_when_two_factor_is_not_required(): void
    {
        config(['bandaros.admin_requires_2fa' => false]);

        $this->actingAs(User::factory()->platformAdmin()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Platform overview');
    }

    #[Test]
    public function when_two_factor_is_required_an_admin_without_it_is_sent_to_set_it_up(): void
    {
        config(['bandaros.admin_requires_2fa' => true]);
        $admin = User::factory()->platformAdmin()->create();

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('admin.account'));
        $this->actingAs($admin)->get('/admin/account')->assertOk()->assertSee('Two-factor authentication');

        $admin->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($admin->fresh())->get('/admin')->assertOk();
    }

    #[Test]
    public function an_admin_who_belongs_to_no_shop_lands_on_the_admin_area_instead_of_a_403(): void
    {
        $admin = User::factory()->platformAdmin()->create();

        $this->assertCount(0, $admin->teams);
        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('admin.overview'));
    }

    #[Test]
    public function the_make_admin_command_promotes_and_revokes(): void
    {
        $user = User::factory()->create(['email' => 'staff.member@example.com']);

        $this->artisan('bandaros:make-admin', ['email' => 'staff.member@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->isPlatformAdmin());

        $this->artisan('bandaros:make-admin', ['email' => 'staff.member@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->isPlatformAdmin());

        $this->artisan('bandaros:make-admin', ['email' => 'nobody@example.com'])->assertFailed();
    }

    #[Test]
    public function the_admin_flag_cannot_be_set_through_mass_assignment(): void
    {
        $user = User::factory()->create();

        $user->fill(['is_platform_admin' => true])->save();

        $this->assertFalse($user->fresh()->isPlatformAdmin());
    }
}
