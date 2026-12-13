<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LowStockNotification;
use App\Support\CurrentTeam;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stock changes with a reason, from the product page and the API.
 */
class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->admin()->create();
        $this->staff = User::factory()->withRole(Roles::STAFF)->create(['name' => 'Amir']);
        $this->product = Product::factory()->create(['name' => 'Rice 5kg', 'stock' => 40, 'low_stock_at' => 10]);
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function reasons(): array
    {
        return [
            'received adds' => ['received', 24, 64],
            'sold takes away' => ['sold', 15, 25],
            'damaged takes away' => ['damaged', 2, 38],
            'returned adds' => ['returned', 1, 41],
            'a count sets the number' => ['counted', 37, 37],
            'a count can be zero' => ['counted', 0, 0],
        ];
    }

    #[Test]
    #[DataProvider('reasons')]
    public function each_reason_changes_stock_the_right_way(string $reason, int $quantity, int $expected): void
    {
        $this->actingAs($this->staff)
            ->post("/products/{$this->product->id}/stock", ['reason' => $reason, 'quantity' => $quantity, 'note' => 'Invoice 1043'])
            ->assertRedirect("/products/{$this->product->id}#adjust-stock")
            ->assertSessionHas('success', "Stock updated: 40 → {$expected}.");

        $this->assertSame($expected, $this->product->fresh()->stock);
        $movement = $this->product->stockMovements()->latest('id')->firstOrFail();
        $this->assertSame([$reason, 'Invoice 1043', 40, $expected, $this->staff->id], [$movement->reason, $movement->note, $movement->old_stock, $movement->new_stock, $movement->user_id]);
    }

    #[Test]
    public function the_history_shows_the_reason_and_note(): void
    {
        $this->actingAs($this->staff)->post("/products/{$this->product->id}/stock", ['reason' => 'damaged', 'quantity' => 2, 'note' => 'Bag split open']);

        $this->actingAs($this->staff)->get("/products/{$this->product->id}")
            ->assertSee('Damaged or lost')
            ->assertSee('Bag split open')
            ->assertSee('40 &rarr; 38', false);
    }

    #[Test]
    public function a_count_that_matches_is_still_recorded(): void
    {
        $this->actingAs($this->staff)->post("/products/{$this->product->id}/stock", ['reason' => 'counted', 'quantity' => 40])->assertRedirect();

        $movement = $this->product->stockMovements()->latest('id')->firstOrFail();
        $this->assertSame(['counted', 0], [$movement->reason, $movement->change]);
    }

    #[Test]
    public function stock_cannot_go_below_zero(): void
    {
        $this->actingAs($this->staff)->from("/products/{$this->product->id}")
            ->post("/products/{$this->product->id}/stock", ['reason' => 'sold', 'quantity' => 41])
            ->assertRedirect("/products/{$this->product->id}#adjust-stock")
            ->assertSessionHasErrors(['quantity' => "Only 40 in stock, so you can't take away 41."]);

        $this->assertSame(40, $this->product->fresh()->stock);
        $this->assertSame(1, $this->product->stockMovements()->count());   // just "created"
    }

    #[Test]
    public function the_input_is_checked(): void
    {
        $this->actingAs($this->staff)->from("/products/{$this->product->id}")
            ->post("/products/{$this->product->id}/stock", ['reason' => 'stolen', 'quantity' => 0, 'note' => str_repeat('x', 256)])
            ->assertRedirect("/products/{$this->product->id}#adjust-stock")
            ->assertSessionHasErrors(['reason' => 'Choose why the stock changed.', 'quantity', 'note']);

        // Only a count may be 0.
        $this->actingAs($this->staff)->from("/products/{$this->product->id}")
            ->post("/products/{$this->product->id}/stock", ['reason' => 'received', 'quantity' => 0])
            ->assertSessionHasErrors('quantity');
    }

    #[Test]
    public function a_sale_that_crosses_the_low_stock_level_sends_the_alert(): void
    {
        Notification::fake();

        $this->actingAs($this->staff)->post("/products/{$this->product->id}/stock", ['reason' => 'sold', 'quantity' => 30]);

        Notification::assertSentTimes(LowStockNotification::class, 1);
    }

    #[Test]
    public function viewers_cannot_adjust_stock_or_see_the_form(): void
    {
        $viewer = User::factory()->withRole(Roles::VIEWER)->create();

        $this->actingAs($viewer)->get("/products/{$this->product->id}")->assertOk()->assertDontSee('Adjust stock');
        $this->actingAs($viewer)->post("/products/{$this->product->id}/stock", ['reason' => 'sold', 'quantity' => 1])->assertForbidden();
        $this->actingAs($this->staff)->get("/products/{$this->product->id}")->assertSee('Adjust stock');

        $this->assertSame(40, $this->product->fresh()->stock);
    }

    #[Test]
    public function another_shops_product_is_not_found(): void
    {
        app(CurrentTeam::class)->set(Team::factory()->create());
        $theirs = Product::factory()->create(['stock' => 5]);
        app(CurrentTeam::class)->set(null);

        $this->actingAs($this->staff)->post("/products/{$theirs->id}/stock", ['reason' => 'sold', 'quantity' => 1])->assertNotFound();
        Sanctum::actingAs($this->staff, ['*']);
        $this->postJson("/api/products/{$theirs->id}/stock-adjustments", ['reason' => 'sold', 'quantity' => 1])->assertNotFound();

        $this->assertSame(5, $theirs->fresh()->stock);
    }

    #[Test]
    public function the_api_adjusts_stock_and_returns_the_history_entry(): void
    {
        Sanctum::actingAs($this->staff, ['*']);

        $this->postJson("/api/products/{$this->product->id}/stock-adjustments", ['reason' => 'received', 'quantity' => 24, 'note' => 'Invoice 1043'])
            ->assertCreated()
            ->assertJsonPath('data.reason', 'received')
            ->assertJsonPath('data.note', 'Invoice 1043')
            ->assertJsonPath('data.old_stock', 40)
            ->assertJsonPath('data.new_stock', 64)
            ->assertJsonPath('data.change', 24)
            ->assertJsonPath('data.user.name', 'Amir');

        $this->postJson("/api/products/{$this->product->id}/stock-adjustments", ['reason' => 'sold', 'quantity' => 100])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity' => "Only 64 in stock, so you can't take away 100."]);
    }

    #[Test]
    public function read_only_tokens_and_viewers_are_refused_by_the_api(): void
    {
        Sanctum::actingAs($this->staff, ['read']);
        $this->postJson("/api/products/{$this->product->id}/stock-adjustments", ['reason' => 'sold', 'quantity' => 1])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole(Roles::VIEWER)->create(), ['*']);
        $this->postJson("/api/products/{$this->product->id}/stock-adjustments", ['reason' => 'sold', 'quantity' => 1])->assertForbidden();

        $this->assertSame(40, $this->product->fresh()->stock);
    }

    #[Test]
    public function stock_is_changed_with_a_reason_not_typed_into_the_edit_form(): void
    {
        $this->actingAs($this->staff)->get("/products/{$this->product->id}/edit")
            ->assertDontSee('name="stock"', false)
            ->assertSee('Adjust stock');
        $this->actingAs($this->staff)->get('/products/create')->assertSee('name="stock"', false)->assertSee('Opening stock');

        // The API can still set stock directly, for existing clients; it's recorded as "Edited".
        Sanctum::actingAs($this->staff, ['*']);
        $this->patchJson("/api/products/{$this->product->id}", ['stock' => 45])->assertOk()->assertJsonPath('data.stock', 45);
        $this->assertSame(StockMovement::REASON_UPDATED, $this->product->stockMovements()->latest('id')->value('reason'));
    }
}
