<?php

namespace Tests\Feature;

use App\Exports\ProductsExport;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Notifications\LowStockNotification;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Each product has its own low-stock level (low_stock_at), 10 unless set.
 */
class LowStockLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create();
    }

    #[Test]
    public function new_products_start_at_the_default_level(): void
    {
        $category = Category::factory()->create();
        Sanctum::actingAs($this->owner, ['*']);

        $this->postJson('/api/products', ['category_id' => $category->id, 'name' => 'Rice 5kg', 'price' => 20, 'stock' => 30])
            ->assertCreated()
            ->assertJsonPath('data.low_stock_at', Product::DEFAULT_LOW_STOCK_AT);

        $this->postJson('/api/products', ['category_id' => $category->id, 'name' => 'Bread', 'price' => 4, 'stock' => 30, 'low_stock_at' => 20])
            ->assertCreated()
            ->assertJsonPath('data.low_stock_at', 20);

        $this->postJson('/api/products', ['category_id' => $category->id, 'name' => 'Eggs', 'price' => 12, 'stock' => 30, 'low_stock_at' => -1])
            ->assertJsonValidationErrors('low_stock_at');
    }

    #[Test]
    public function each_product_is_judged_by_its_own_level(): void
    {
        // Low: at or below its level. Not low: above it, even though below 10.
        $bread = Product::factory()->create(['name' => 'Bread', 'stock' => 15, 'low_stock_at' => 20]);
        Product::factory()->create(['name' => 'Monitor', 'stock' => 2, 'low_stock_at' => 2]);
        Product::factory()->create(['name' => 'Keyboard', 'stock' => 3, 'low_stock_at' => 1]);
        // 0 means "only when out of stock".
        Product::factory()->create(['name' => 'Gift card', 'stock' => 1, 'low_stock_at' => 0]);

        $this->assertSame(['Bread', 'Monitor'], Product::lowStock(true)->orderBy('name')->pluck('name')->all());
        $this->assertSame(2, app(DashboardService::class)->totals()['low_stock']);

        $this->actingAs($this->owner)->get('/products?low_stock=1')
            ->assertSee('Bread')->assertSee('Monitor')->assertDontSee('Keyboard')->assertDontSee('Gift card');
        $this->actingAs($this->owner)->get("/products/{$bread->id}")->assertSee('15 left');
    }

    #[Test]
    public function the_alert_follows_the_products_own_level(): void
    {
        Notification::fake();
        $bread = Product::factory()->create(['stock' => 30, 'low_stock_at' => 20]);

        $bread->update(['stock' => 21]);
        Notification::assertNothingSent();

        $bread->update(['stock' => 20]);
        Notification::assertSentToTimes($this->owner, LowStockNotification::class, 1);
    }

    #[Test]
    public function the_level_goes_through_import_and_export(): void
    {
        Category::factory()->create(['name' => 'Bakery']);
        Sanctum::actingAs($this->owner, ['*']);

        $rows = [['Bread', 'Bakery', null, 4.5, 30, 20, 'enabled'], ['Buns', 'Bakery', null, 3, 12, null, 'enabled']];
        $file = new class($rows) implements FromArray, WithHeadings, WithStrictNullComparison
        {
            public function __construct(private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return ['Name', 'Category', 'Description', 'Price', 'Stock', 'Low stock at', 'Status'];
            }
        };

        $this->post('/api/products/import', ['file' => UploadedFile::fake()->createWithContent('bakery.xlsx', Excel::raw($file, ExcelFormat::XLSX))], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('imported', 2);

        $this->assertSame(['Bread' => 20, 'Buns' => Product::DEFAULT_LOW_STOCK_AT], Product::orderBy('name')->pluck('low_stock_at', 'name')->all());

        $export = new ProductsExport(Product::query());
        $this->assertContains('Low stock at', $export->headings());
        $this->assertContains(20, $export->map(Product::where('name', 'Bread')->firstOrFail()));
    }
}
