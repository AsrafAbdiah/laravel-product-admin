<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Team;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $siti;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bandaros.admin_requires_2fa' => false]);

        $this->siti = User::factory()->withRole(Roles::OWNER)->create(['name' => 'Siti']);
        $this->admin = User::factory()->platformAdmin()->create(['name' => 'BandarOS Support']);
    }

    /**
     * Logged in as the admin, with a recent password confirmation.
     */
    private function asConfirmedAdmin(): static
    {
        return $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function startViewing(): void
    {
        $this->asConfirmedAdmin()
            ->post(route('admin.shops.impersonate.store', [$this->defaultTeam, $this->siti]))
            ->assertRedirect(route('dashboard'));
    }

    /**
     * @return array<int, string>
     */
    private function platformLog(): array
    {
        return Activity::withoutGlobalScope('team')->where('log_name', 'platform')->orderBy('id')->pluck('description')->all();
    }

    #[Test]
    public function the_admin_must_re_enter_their_password_first(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.shops.impersonate', [$this->defaultTeam, $this->siti]))
            ->assertRedirect(route('password.confirm'));

        $this->asConfirmedAdmin()
            ->get(route('admin.shops.impersonate', [$this->defaultTeam, $this->siti]))
            ->assertOk()
            ->assertSee('Start viewing as Siti');
    }

    #[Test]
    public function starting_logs_in_as_the_member_shows_the_banner_and_is_audited(): void
    {
        $this->startViewing();

        $this->assertAuthenticatedAs($this->siti);
        $this->get('/dashboard')->assertOk()->assertSee('Stop viewing')->assertSee('as <span class="font-semibold">Siti</span>', false);

        $entry = Activity::withoutGlobalScope('team')->where('log_name', 'platform')->sole();
        $this->assertSame('started viewing the shop as Siti', $entry->description);
        $this->assertSame($this->defaultTeam->id, $entry->team_id);
        $this->assertTrue($entry->causer->is($this->admin));
    }

    #[Test]
    public function stopping_returns_to_the_admin_account_and_is_audited(): void
    {
        $this->startViewing();

        $this->post(route('impersonation.stop'))->assertRedirect(route('admin.shops.show', $this->defaultTeam));

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame(['started viewing the shop as Siti', 'stopped viewing the shop as Siti'], $this->platformLog());
        $this->get('/dashboard')->assertRedirect(route('admin.overview'));   // no banner state left behind
    }

    #[Test]
    public function logging_out_while_viewing_just_stops_viewing(): void
    {
        $this->startViewing();

        $this->post(route('logout'))->assertRedirect(route('admin.shops.show', $this->defaultTeam));

        $this->assertAuthenticatedAs($this->admin);
    }

    #[Test]
    public function the_session_ends_by_itself_after_the_time_limit(): void
    {
        $this->startViewing();

        $this->travel(31)->minutes();

        $this->get('/products')->assertRedirect(route('admin.shops.show', $this->defaultTeam));
        $this->assertAuthenticatedAs($this->admin);
        $this->assertStringContainsString('automatically stopped viewing', $this->platformLog()[1]);
    }

    #[Test]
    public function account_security_actions_are_blocked_while_viewing(): void
    {
        $this->startViewing();

        $this->from('/settings/tokens')->post(route('settings.tokens.store'), ['name' => 'Sneaky', 'ability' => 'write'])
            ->assertRedirect('/settings/tokens')
            ->assertSessionHas('error');
        $this->assertSame(0, $this->siti->tokens()->count());

        $this->put(route('user-password.update'), [
            'current_password' => 'password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertSessionHas('error');

        $this->post(route('two-factor.enable'))->assertSessionHas('error');
        $this->assertNull($this->siti->fresh()->two_factor_secret);

        // Nor may staff take this person's data, or close their shop or account.
        $shop = $this->siti->currentTeam;
        $this->post('/settings/privacy/download', ['password' => 'password'])->assertSessionHas('error');
        $this->post("/shops/{$shop->id}/leave")->assertSessionHas('error');
        $this->post("/shops/{$shop->id}/transfer", ['new_owner' => 1, 'password' => 'password'])->assertSessionHas('error');
        $this->delete("/shops/{$shop->id}", ['confirm_name' => $shop->name, 'password' => 'password'])->assertSessionHas('error');
        $this->delete('/settings/privacy/account', ['password' => 'password'])->assertSessionHas('error');
        $this->assertNotNull($this->siti->fresh());
        $this->assertNotNull($shop->fresh());

        // And the admin area can't be reached from inside the viewed account.
        $this->get('/admin')->assertSessionHas('error');
    }

    #[Test]
    public function other_admins_and_non_members_cannot_be_impersonated(): void
    {
        // The factory adds new users to the test shop; this one isn't a member.
        $outsider = User::factory()->create();
        $outsider->teams()->detach($this->defaultTeam);
        $this->asConfirmedAdmin()
            ->post(route('admin.shops.impersonate.store', [$this->defaultTeam, $outsider]))
            ->assertNotFound();

        $otherAdmin = User::factory()->platformAdmin()->create();
        $otherAdmin->teams()->attach($this->defaultTeam);
        $this->asConfirmedAdmin()
            ->post(route('admin.shops.impersonate.store', [$this->defaultTeam, $otherAdmin]))
            ->assertForbidden();

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame([], $this->platformLog());
    }

    #[Test]
    public function viewing_a_shop_never_changes_the_users_own_current_shop(): void
    {
        // Siti is also in another shop, and that's the one she was last using.
        $herOtherShop = Team::factory()->create(['name' => 'Her Other Shop']);
        $this->siti->teams()->attach($herOtherShop);
        $this->siti->setTeamRole($herOtherShop, Roles::OWNER);
        $this->siti->switchTeam($herOtherShop);

        $this->startViewing();

        // The admin sees the shop they chose (the test shop)...
        $this->get('/dashboard')->assertOk()->assertSee($this->defaultTeam->name);
        // ...but Siti's own choice is untouched, during and after.
        $this->assertSame($herOtherShop->id, $this->siti->fresh()->current_team_id);

        $this->post(route('impersonation.stop'));
        $this->assertSame($herOtherShop->id, $this->siti->fresh()->current_team_id);
    }

    #[Test]
    public function members_of_a_suspended_shop_cannot_be_viewed(): void
    {
        $this->defaultTeam->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Test'])->save();

        $this->asConfirmedAdmin()
            ->post(route('admin.shops.impersonate.store', [$this->defaultTeam, $this->siti]))
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($this->admin);
    }

    #[Test]
    public function shop_users_cannot_start_impersonating(): void
    {
        $this->actingAs($this->siti)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.shops.impersonate.store', [$this->defaultTeam, User::factory()->create()]))
            ->assertNotFound();
    }
}
