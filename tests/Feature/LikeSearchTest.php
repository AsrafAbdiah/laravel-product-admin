<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * % and _ typed into a search box are plain characters, not wildcards.
 */
class LikeSearchTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_product_search_matches_percent_and_underscore_literally(): void
    {
        Product::factory()->create(['name' => '50% off voucher']);
        Product::factory()->create(['name' => 'Gift card 500']);
        Product::factory()->create(['name' => 'USB_C cable']);

        Sanctum::actingAs(User::factory()->admin()->create(), ['*']);

        $names = fn (string $term) => collect($this->getJson('/api/products?search='.urlencode($term))->json('data'))->pluck('name')->all();

        $this->assertSame(['50% off voucher'], $names('%'));
        $this->assertSame(['USB_C cable'], $names('_'));
        $this->assertSame(['50% off voucher', 'Gift card 500'], collect($names('50'))->sort()->values()->all());
    }

    #[Test]
    public function the_admin_shop_search_matches_underscore_literally(): void
    {
        config(['bandaros.admin_requires_2fa' => false]);
        Team::factory()->create(['name' => 'Kedai_Satu']);
        Team::factory()->create(['name' => 'KedaiDua']);

        $names = $this->actingAs(User::factory()->platformAdmin()->create())
            ->get('/admin/shops?search=_')
            ->viewData('shops')
            ->pluck('name')
            ->all();

        $this->assertSame(['Kedai_Satu'], $names);
    }
}
