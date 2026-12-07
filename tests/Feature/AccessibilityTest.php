<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create();
    }

    #[Test]
    public function inputs_point_to_their_hint_and_error(): void
    {
        // A hint, no error yet. Fields without either get no attribute at all.
        $this->actingAs($this->owner)->get('/settings/tokens')
            ->assertSee('aria-describedby="token-name-hint"', false)
            ->assertSee('id="token-name-hint"', false);
        $this->actingAs($this->owner)->get('/categories/create')->assertDontSee('aria-describedby="name', false);

        // After a failed save: the error too.
        $this->actingAs($this->owner)->from('/products/create')->followingRedirects()
            ->post('/products', ['name' => ''])
            ->assertSee('id="name-error"', false)
            ->assertSee('aria-describedby="name-error"', false);
    }

    #[Test]
    public function repeated_buttons_say_which_item_they_act_on(): void
    {
        $category = Category::factory()->create(['name' => 'Books']);
        Product::factory()->for($category)->create(['name' => 'Sapiens & Friends']);
        User::factory()->withRole(Roles::STAFF)->create(['name' => 'Amir']);

        $this->actingAs($this->owner)->get('/products')
            ->assertSee('aria-label="Edit Sapiens &amp; Friends"', false)
            ->assertSee('aria-label="Delete Sapiens &amp; Friends"', false);
        $this->actingAs($this->owner)->get('/categories')
            ->assertSee('aria-label="Edit Books"', false)
            ->assertSee('aria-label="Delete Books"', false);
        $this->actingAs($this->owner)->get('/team')
            ->assertSee('aria-label="Remove Amir"', false)
            ->assertSee('aria-label="Save the new role for Amir"', false);
    }

    #[Test]
    public function changing_a_role_needs_an_explicit_save(): void
    {
        User::factory()->withRole(Roles::STAFF)->create();

        $this->actingAs($this->owner)->get('/team')->assertOk()->assertDontSee('requestSubmit', false);
    }

    #[Test]
    public function an_empty_product_list_says_why_it_is_empty(): void
    {
        $this->actingAs($this->owner)->get('/products')->assertSee('No products yet')->assertDontSee('Clear filters');

        Product::factory()->create(['name' => 'Desk Lamp']);

        $this->actingAs($this->owner)->get('/products?search=sofa')
            ->assertSee('Nothing matches those filters')
            ->assertSee('Clear filters')
            ->assertDontSee('No products yet');
    }

    #[Test]
    public function the_phone_filter_button_says_how_many_filters_are_in_use(): void
    {
        $this->actingAs($this->owner)->get('/products?search=mug')
            ->assertSee('aria-controls="product-filters"', false)
            ->assertSee('id="product-filters"', false)
            ->assertDontSee('in use');

        $this->actingAs($this->owner)->get('/products?low_stock=1&sort=name')
            ->assertSee('2<span class="sr-only"> in use</span>', false);
    }
}
