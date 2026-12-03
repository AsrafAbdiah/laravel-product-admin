<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LowStockNotification;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Notifications belong to a shop. Opening one from another shop switches to
 * that shop first, instead of opening "not found" in the current one.
 */
class NotificationShopTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Team $otherShop;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();

        // Owner of the default test shop, and also owner of a second shop.
        $this->user = User::factory()->admin()->create();

        $this->otherShop = Team::factory()->create(['name' => 'Second Shop']);
        $this->user->teams()->attach($this->otherShop);
        $this->user->setTeamRole($this->otherShop, Roles::OWNER);

        app(CurrentTeam::class)->set($this->otherShop);
        $this->otherProduct = Product::factory()->create(['name' => 'Teh Tarik Mix', 'stock' => 2]);
        app(CurrentTeam::class)->set($this->defaultTeam);
    }

    private function notification(array $data): DatabaseNotification
    {
        return $this->user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => LowStockNotification::class,
            'data' => $data + ['type' => 'low_stock', 'title' => 'Low stock'],
        ]);
    }

    #[Test]
    public function opening_a_notification_from_another_shop_switches_to_that_shop(): void
    {
        $url = route('products.show', $this->otherProduct, absolute: false);
        $notification = $this->notification(['team_id' => $this->otherShop->id, 'url' => $url]);

        $this->assertSame($this->defaultTeam->id, $this->user->current_team_id);

        $this->actingAs($this->user)->get(route('notifications.show', $notification->id))->assertRedirect($url);

        $this->assertSame($this->otherShop->id, $this->user->fresh()->current_team_id);
        $this->actingAs($this->user->fresh())->get($url)->assertOk()->assertSee('Teh Tarik Mix');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    #[Test]
    public function a_notification_from_a_shop_you_left_goes_back_to_the_inbox(): void
    {
        $formerShop = Team::factory()->create();
        $notification = $this->notification(['team_id' => $formerShop->id, 'url' => '/products/1']);

        $this->actingAs($this->user)
            ->get(route('notifications.show', $notification->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('error');

        $this->assertSame($this->defaultTeam->id, $this->user->fresh()->current_team_id);
    }

    #[Test]
    public function stored_links_can_only_point_to_this_site(): void
    {
        foreach (['https://evil.test/x', '//evil.test/x', '/\\evil.test/x', 'javascript:alert(1)'] as $url) {
            $notification = $this->notification(['url' => $url]);

            $this->actingAs($this->user)
                ->get(route('notifications.show', $notification->id))
                ->assertRedirect(route('notifications.index'));
        }
    }

    #[Test]
    public function the_inbox_shows_which_shop_each_notification_is_from(): void
    {
        $this->notification(['team_id' => $this->otherShop->id, 'url' => '/dashboard', 'title' => 'Teh Tarik Mix is running low']);

        $this->actingAs($this->user)->get(route('notifications.index'))->assertOk()->assertSee('· Second Shop', false);
    }

    #[Test]
    public function email_buttons_go_through_the_notification_so_the_shop_switches_too(): void
    {
        $notification = new LowStockNotification($this->otherProduct);
        $notification->id = (string) Str::uuid();

        $html = (string) $notification->toMail($this->user)->render();

        $this->assertStringContainsString(route('notifications.show', $notification->id), $html);
    }
}
