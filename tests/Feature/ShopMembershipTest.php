<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Category;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ImportFinishedNotification;
use App\Notifications\OwnershipReceivedNotification;
use App\Notifications\ShopDeletedNotification;
use App\Services\TeamService;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Leaving a shop, handing it over, and deleting it.
 */
class ShopMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private Team $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = $this->defaultTeam;
        $this->owner = User::factory()->admin()->create(['name' => 'Owner Ali']);
        $this->staff = User::factory()->withRole(Roles::STAFF)->create(['name' => 'Staff Siti']);
    }

    /**
     * @return array<int, int> ids of everyone who owns the shop
     */
    private function owners(): array
    {
        return $this->shop->membersWithRole([Roles::OWNER])->pluck('id')->all();
    }

    #[Test]
    public function a_member_can_leave(): void
    {
        $this->actingAs($this->staff)->post("/shops/{$this->shop->id}/leave")
            ->assertRedirect('/settings/privacy')
            ->assertSessionHas('success', 'You left Test Shop.');

        $staff = $this->staff->fresh();
        $this->assertFalse($staff->belongsToTeam($this->shop));
        $this->assertNull($staff->teamRole($this->shop));
        $this->assertNull($staff->current_team_id);
        $this->assertSame(1, Activity::where('event', 'member_left')->count());

        $this->actingAs($staff)->get('/products')->assertRedirect('/settings/privacy');
    }

    #[Test]
    public function the_owner_cannot_leave_without_handing_over(): void
    {
        $this->actingAs($this->owner)->post("/shops/{$this->shop->id}/leave")->assertForbidden();

        $this->assertSame([$this->owner->id], $this->owners());
    }

    #[Test]
    public function handing_over_swaps_the_roles_and_tells_the_new_owner(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)
            ->post("/shops/{$this->shop->id}/transfer", ['new_owner' => $this->staff->id, 'password' => 'password'])
            ->assertRedirect('/settings/privacy')
            ->assertSessionHas('success');

        $this->assertSame([$this->staff->id], $this->owners());
        $this->assertSame(Roles::ADMIN, $this->owner->fresh()->teamRole($this->shop));
        $this->assertSame(1, Activity::where('event', 'ownership_transferred')->count());
        Notification::assertSentTo($this->staff, OwnershipReceivedNotification::class, function ($notification) {
            // The stored copy would outlive the old owner's account.
            $this->assertStringNotContainsString('Owner Ali', (string) json_encode($notification->toArray($this->staff)));

            return true;
        });

        // The old owner can leave now, and no longer owns anything to hand over.
        $this->actingAs($this->owner->fresh())->post("/shops/{$this->shop->id}/transfer", ['new_owner' => $this->staff->id, 'password' => 'password'])->assertForbidden();
        $this->actingAs($this->owner->fresh())->post("/shops/{$this->shop->id}/leave")->assertSessionHas('success');
    }

    #[Test]
    public function a_shop_only_goes_to_a_verified_member_and_with_the_password(): void
    {
        $bag = "transferShop{$this->shop->id}";
        $unverified = User::factory()->unverified()->withRole(Roles::STAFF)->create();
        $outsider = User::factory()->create();
        $outsider->teams()->sync([Team::factory()->create()->id]);

        foreach ([$unverified->id, $outsider->id, $this->owner->id, 999999, 'abc'] as $id) {
            $this->actingAs($this->owner)
                ->post("/shops/{$this->shop->id}/transfer", ['new_owner' => $id, 'password' => 'password'])
                ->assertRedirect("/settings/privacy#shop-{$this->shop->id}")
                ->assertSessionHasErrorsIn($bag, 'new_owner');
            // Not the limit on tries, which is tested below.
            $this->travel(1)->minutes();
        }

        $this->actingAs($this->owner)
            ->post("/shops/{$this->shop->id}/transfer", ['new_owner' => $this->staff->id, 'password' => 'wrong'])
            ->assertSessionHasErrorsIn($bag, 'password');

        $this->assertSame([$this->owner->id], $this->owners());
    }

    #[Test]
    public function a_stale_handover_never_makes_a_second_owner(): void
    {
        $third = User::factory()->withRole(Roles::STAFF)->create();
        $service = app(TeamService::class);
        $service->transfer($this->shop, $this->owner, $this->staff);

        // Passed the policy check a moment before the first handover finished.
        try {
            $service->transfer($this->shop, $this->owner->fresh(), $third);
            $this->fail('A former owner handed the shop over.');
        } catch (ValidationException) {
            $this->assertSame([$this->staff->id], $this->owners());
        }

        // Nor can a new owner be removed by a request that was already under way.
        $this->expectException(HttpException::class);
        $service->removeMember($this->shop, $this->staff->fresh());
    }

    #[Test]
    public function deleting_a_shop_leaves_nothing_behind_and_spares_other_shops(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Notification::fake();

        $other = Team::factory()->create(['name' => 'Other Shop']);
        app(CurrentTeam::class)->set($other);
        $theirs = Product::factory()->create(['image_path' => 'products/theirs.jpg']);
        app(CurrentTeam::class)->set($this->shop);

        $product = Product::factory()->create(['image_path' => 'products/a.jpg', 'thumbnail_path' => 'products/thumbs/a.webp']);
        Product::factory()->create(['image_path' => 'products/trashed.jpg'])->delete();
        Category::factory()->create();
        app(TeamService::class)->invite($this->shop, $this->owner, 'new@example.com', Roles::STAFF);
        $product->update(['stock' => $product->stock + 5]);

        foreach (['products/a.jpg', 'products/thumbs/a.webp', 'products/trashed.jpg', 'products/theirs.jpg'] as $file) {
            Storage::disk('public')->put($file, 'x');
        }
        Storage::disk('local')->put("exports/{$this->shop->id}/x.xlsx", 'x');
        Storage::disk('local')->put("exports/{$other->id}/x.xlsx", 'x');
        foreach ([$this->shop, $other] as $team) {
            DB::table('notifications')->insert([
                'id' => fake()->uuid(), 'type' => ImportFinishedNotification::class, 'notifiable_type' => $this->staff->getMorphClass(),
                'notifiable_id' => $this->staff->id, 'data' => json_encode(['team_id' => $team->id]), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($this->owner)
            ->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Test Shop', 'password' => 'password'])
            ->assertRedirect('/settings/privacy')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('teams', ['id' => $this->shop->id]);
        foreach (['products', 'categories', 'stock_movements', 'team_user', 'team_invitations', 'activity_log', 'model_has_roles'] as $table) {
            $this->assertSame(0, DB::table($table)->where('team_id', $this->shop->id)->count(), $table);
        }
        $this->assertSame([$other->id], DB::table('notifications')->get()->map(fn ($n) => json_decode($n->data)->team_id)->all());
        Storage::disk('public')->assertMissing(['products/a.jpg', 'products/thumbs/a.webp', 'products/trashed.jpg']);
        Storage::disk('local')->assertMissing("exports/{$this->shop->id}/x.xlsx");

        // The other shop is untouched, and everyone keeps their account.
        $this->assertDatabaseHas('products', ['id' => $theirs->id]);
        Storage::disk('public')->assertExists('products/theirs.jpg');
        Storage::disk('local')->assertExists("exports/{$other->id}/x.xlsx");
        $this->assertNotNull($this->staff->fresh());
        Notification::assertSentTo($this->staff, ShopDeletedNotification::class);
        Notification::assertNotSentTo($this->owner, ShopDeletedNotification::class);
    }

    #[Test]
    public function deleting_a_shop_needs_its_exact_name_and_the_password(): void
    {
        $bag = "deleteShop{$this->shop->id}";

        $this->actingAs($this->owner)->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Wrong', 'password' => 'password'])
            ->assertRedirect("/settings/privacy#shop-{$this->shop->id}")
            ->assertSessionHasErrorsIn($bag, 'confirm_name');
        $this->actingAs($this->owner)->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Test Shop', 'password' => 'wrong'])
            ->assertSessionHasErrorsIn($bag, 'password');

        $this->assertNotNull($this->shop->fresh());
    }

    #[Test]
    public function only_the_owner_can_hand_over_or_delete(): void
    {
        $admin = User::factory()->withRole(Roles::ADMIN)->create();

        $this->actingAs($admin)->post("/shops/{$this->shop->id}/transfer", ['new_owner' => $admin->id, 'password' => 'password'])->assertForbidden();
        $this->actingAs($admin)->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Test Shop', 'password' => 'password'])->assertForbidden();
        $this->actingAs($admin)->get('/settings/privacy')->assertSee('Leave')->assertDontSee('Delete shop');
        $this->actingAs($this->owner)->get('/settings/privacy')->assertSee('Delete shop')->assertSee('Staff Siti');
    }

    #[Test]
    public function another_shop_is_not_found(): void
    {
        $other = Team::factory()->create(['name' => 'Other Shop']);

        $this->actingAs($this->owner)->post("/shops/{$other->id}/leave")->assertNotFound();
        $this->actingAs($this->owner)->post("/shops/{$other->id}/transfer", ['new_owner' => $this->owner->id, 'password' => 'password'])->assertNotFound();
        $this->actingAs($this->owner)->delete("/shops/{$other->id}", ['confirm_name' => 'Other Shop', 'password' => 'password'])->assertNotFound();
        $this->assertNotNull($other->fresh());
    }

    #[Test]
    public function password_guesses_are_limited(): void
    {
        foreach (range(1, 6) as $try) {
            $this->actingAs($this->owner)->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Test Shop', 'password' => "guess{$try}"]);
        }

        // Even the right password has to wait.
        $this->actingAs($this->owner)->delete("/shops/{$this->shop->id}", ['confirm_name' => 'Test Shop', 'password' => 'password'])
            ->assertSessionHas('error', 'Too many tries. Wait a minute, then try again.');
        $this->assertNotNull($this->shop->fresh());
    }
}
