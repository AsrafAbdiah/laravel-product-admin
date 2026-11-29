<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ShopSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bandaros.admin_requires_2fa' => false]);

        $this->owner = User::factory()->admin()->create();
        $this->admin = User::factory()->platformAdmin()->create(['name' => 'BandarOS Support']);
    }

    #[Test]
    public function an_admin_can_change_a_shops_plan_and_the_shop_sees_it_in_its_activity(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.shops.plan', $this->defaultTeam), ['plan' => 'free'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('free', $this->defaultTeam->fresh()->plan);

        $entry = Activity::withoutGlobalScope('team')->where('log_name', 'platform')->sole();
        $this->assertSame($this->defaultTeam->id, $entry->team_id);
        $this->assertTrue($entry->causer->is($this->admin));
        $this->assertSame('changed the plan from Pro to Free', $entry->description);

        // Only the platform entry: the change isn't also logged as the owner's own edit.
        $this->assertSame(0, Activity::withoutGlobalScope('team')->where('log_name', 'team')->count());

        $this->actingAs($this->owner->fresh())
            ->get('/activity')
            ->assertOk()
            ->assertSee('BandarOS Support')
            ->assertSee('changed the plan from Pro to Free');
    }

    #[Test]
    public function only_known_plans_can_be_set(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.shops.plan', $this->defaultTeam), ['plan' => 'enterprise'])
            ->assertSessionHasErrors('plan');
    }

    #[Test]
    public function suspending_needs_a_reason(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.shops.suspend', $this->defaultTeam), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertFalse($this->defaultTeam->fresh()->isSuspended());
    }

    #[Test]
    public function members_of_a_suspended_shop_are_blocked_on_the_web_and_the_api(): void
    {
        $this->actingAs($this->admin)->post(route('admin.shops.suspend', $this->defaultTeam), ['reason' => 'Unpaid invoice']);

        $this->actingAs($this->owner->fresh())
            ->get('/dashboard')
            ->assertForbidden()
            ->assertSee('is suspended')
            ->assertSee('Unpaid invoice');

        Sanctum::actingAs($this->owner->fresh(), ['*']);
        $this->getJson('/api/products')->assertForbidden()->assertJson(['message' => 'This shop is suspended.']);

        $this->assertSame('suspended the shop: Unpaid invoice',
            Activity::withoutGlobalScope('team')->where('log_name', 'platform')->value('description'));
    }

    #[Test]
    public function lifting_the_suspension_restores_access(): void
    {
        $this->defaultTeam->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Test'])->save();

        $this->actingAs($this->admin)->delete(route('admin.shops.unsuspend', $this->defaultTeam))->assertSessionHas('success');

        $this->assertFalse($this->defaultTeam->fresh()->isSuspended());
        $this->actingAs($this->owner->fresh())->get('/dashboard')->assertOk();
    }

    #[Test]
    public function a_member_of_two_shops_is_moved_to_the_one_that_is_still_active(): void
    {
        $otherShop = Team::factory()->create(['name' => 'Second Shop']);
        $this->owner->teams()->attach($otherShop);
        $this->owner->setTeamRole($otherShop, Roles::OWNER);

        $this->defaultTeam->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Test'])->save();

        $this->actingAs($this->owner->fresh())->get('/dashboard')->assertOk();
        $this->assertSame($otherShop->id, $this->owner->fresh()->current_team_id);
    }

    #[Test]
    public function members_cannot_switch_into_a_suspended_shop(): void
    {
        $otherShop = Team::factory()->create(['suspended_at' => null]);
        $this->owner->teams()->attach($otherShop);
        $otherShop->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Test'])->save();

        $this->actingAs($this->owner->fresh())
            ->post(route('teams.switch', $otherShop))
            ->assertSessionHas('error');

        $this->assertSame($this->defaultTeam->id, $this->owner->fresh()->current_team_id);
    }

    #[Test]
    public function shop_users_cannot_use_the_admin_actions(): void
    {
        $this->actingAs($this->owner)
            ->post(route('admin.shops.suspend', $this->defaultTeam), ['reason' => 'Nope'])
            ->assertNotFound();

        $this->assertFalse($this->defaultTeam->fresh()->isSuspended());
        app(CurrentTeam::class)->set($this->defaultTeam);
    }
}
