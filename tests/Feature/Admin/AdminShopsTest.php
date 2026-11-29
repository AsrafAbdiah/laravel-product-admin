<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminShopsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Team $otherShop;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bandaros.admin_requires_2fa' => false]);

        // The default test shop ("Test Shop", Pro): an owner and 3 products.
        User::factory()->admin()->create(['name' => 'Olivia Owner', 'email' => 'olivia@example.com']);
        Product::factory()->count(3)->for(Category::factory())->create();

        // A second shop on the Free plan: an owner and 2 products.
        $this->otherShop = Team::factory()->create(['name' => 'Kedai Lain', 'plan' => 'free']);
        app(CurrentTeam::class)->set($this->otherShop);
        User::factory()->admin()->create(['name' => 'Lim Owner', 'email' => 'lim@example.com']);
        Product::factory()->count(2)->for(Category::factory())->create();
        app(CurrentTeam::class)->set($this->defaultTeam);

        $this->admin = User::factory()->platformAdmin()->create();
    }

    #[Test]
    public function the_overview_counts_every_shop_not_just_one(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertViewHas('totals', fn (array $totals) => $totals['shops'] === 2
                && $totals['products'] === 5
                && $totals['users'] === 2   // platform admins aren't counted as users
                && $totals['plans'] === ['free' => 1, 'pro' => 1]
                && $totals['mrr'] === 49);
    }

    #[Test]
    public function the_weekly_chart_counts_new_shops_in_the_right_week(): void
    {
        $this->travel(-3)->weeks();
        Team::factory()->create();
        $this->travelBack();

        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertViewHas('weeks', fn ($weeks) => $weeks->count() === 8
                && $weeks->last()['count'] === 2          // this week: the two shops from setUp
                && $weeks[4]['count'] === 1);             // three weeks ago
    }

    #[Test]
    public function the_shop_list_shows_owners_and_counts_for_every_shop(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/shops')
            ->assertOk()
            ->assertSee('Test Shop')
            ->assertSee('Kedai Lain')
            ->assertSee('olivia@example.com')
            ->assertSee('lim@example.com')
            ->assertViewHas('shops', fn ($shops) => $shops->firstWhere('name', 'Kedai Lain')->products_count === 2
                && $shops->firstWhere('name', 'Test Shop')->products_count === 3);
    }

    #[Test]
    public function the_shop_list_can_be_searched_by_name_or_owner_email_and_filtered(): void
    {
        $names = fn ($response) => $response->viewData('shops')->pluck('name')->all();

        $this->assertSame(['Kedai Lain'], $names($this->actingAs($this->admin)->get('/admin/shops?search=lain')));
        $this->assertSame(['Kedai Lain'], $names($this->actingAs($this->admin)->get('/admin/shops?search=lim@')));
        $this->assertSame(['Test Shop'], $names($this->actingAs($this->admin)->get('/admin/shops?plan=pro')));

        $this->otherShop->forceFill(['suspended_at' => now(), 'suspended_reason' => 'Unpaid'])->save();
        $this->assertSame(['Kedai Lain'], $names($this->actingAs($this->admin)->get('/admin/shops?status=suspended')));
        $this->assertSame(['Test Shop'], $names($this->actingAs($this->admin)->get('/admin/shops?status=active')));
    }

    #[Test]
    public function a_shop_page_shows_its_members_usage_and_activity(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.shops.show', $this->otherShop))
            ->assertOk()
            ->assertSee('Kedai Lain')
            ->assertSee('Lim Owner')
            ->assertSee(ucfirst(Roles::OWNER))
            ->assertViewHas('usage', fn (array $usage) => $usage['products'] === ['used' => 2, 'max' => 100]);
    }
}
