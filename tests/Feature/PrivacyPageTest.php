<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Privacy & shops" must open for everyone with an account, including
 * people with no usable shop, without ever showing another shop's data.
 */
class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    private function userWithoutShop(): User
    {
        $user = User::factory()->create(['name' => 'Loner Lim']);
        $user->teams()->detach();
        $user->forceFill(['current_team_id' => null])->save();

        return $user->fresh();
    }

    #[Test]
    public function members_see_only_their_own_shops_and_roles(): void
    {
        Team::factory()->create(['name' => 'Someone Elses Shop']);
        $viewer = User::factory()->withRole(Roles::VIEWER)->create();

        $this->actingAs($viewer)->get('/settings/privacy')
            ->assertOk()
            ->assertSee('Test Shop')
            ->assertSee('Viewer')
            ->assertSee('aria-label="Main navigation"', false)
            ->assertDontSee('Someone Elses Shop');
    }

    #[Test]
    public function someone_without_a_shop_is_sent_here_and_sees_no_shop_data(): void
    {
        Product::factory()->create(['name' => 'Secret Product'])->delete();
        $loner = $this->userWithoutShop();

        $this->actingAs($loner)->get('/dashboard')->assertRedirect('/settings/privacy');
        $this->actingAs($loner)->get('/settings/privacy')
            ->assertOk()
            ->assertSee('not in a shop')
            // The app's menu counts trash for the current shop, so it must not be here.
            ->assertDontSee('aria-label="Main navigation"', false)
            ->assertDontSee('Test Shop')
            ->assertDontSee('Secret Product');
    }

    #[Test]
    public function messages_survive_the_redirect_to_this_page(): void
    {
        $this->actingAs($this->userWithoutShop())
            ->withSession(['success' => 'You left the shop.', '_flash' => ['new' => [], 'old' => ['success']]])
            ->get('/dashboard')
            ->assertSessionHas('success', 'You left the shop.');
    }

    #[Test]
    public function someone_without_a_shop_can_start_one(): void
    {
        $loner = $this->userWithoutShop();

        $this->actingAs($loner)->post('/shops', ['shop_name' => ''])->assertSessionHasErrors('shop_name');
        $this->actingAs($loner)->post('/shops', ['shop_name' => 'Kedai Baru'])->assertRedirect('/dashboard');

        $shop = Team::where('name', 'Kedai Baru')->firstOrFail();
        $this->assertSame(Roles::OWNER, $loner->fresh()->teamRole($shop));
        $this->assertSame('free', $shop->plan);
        $this->actingAs($loner->fresh())->get('/dashboard')->assertOk()->assertSee('Kedai Baru');

        // Only for people with no shop.
        $this->actingAs($loner->fresh())->post('/shops', ['shop_name' => 'Second'])->assertSessionHas('error');
        $this->assertDatabaseMissing('teams', ['name' => 'Second']);
    }

    #[Test]
    public function members_of_a_suspended_shop_can_still_open_it(): void
    {
        $owner = User::factory()->admin()->create();
        $this->defaultTeam->forceFill(['suspended_at' => now()])->save();
        $owner = $owner->fresh();

        $this->actingAs($owner)->get('/dashboard')->assertForbidden()->assertSee('close your account');
        $this->actingAs($owner)->get('/settings/privacy')
            ->assertOk()
            ->assertSee('Suspended')
            ->assertDontSee('aria-label="Main navigation"', false);
    }

    #[Test]
    public function an_unverified_person_can_open_it_but_not_start_a_shop(): void
    {
        $user = User::factory()->unverified()->create();
        $user->teams()->detach();

        $this->actingAs($user)->get('/settings/privacy')->assertOk()->assertDontSee('Create shop');
        $this->actingAs($user)->post('/shops', ['shop_name' => 'X'])->assertRedirect('/email/verify');
    }

    #[Test]
    public function guests_must_log_in(): void
    {
        $this->get('/settings/privacy')->assertRedirect('/login');
    }
}
