<?php

namespace Tests\Feature;

use App\Exports\ProductsExport;
use App\Models\Category;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Services\ProductService;
use App\Support\CurrentTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Product codes: optional, unique within a shop, compared in capitals.
 */
class SkuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create();
        $this->category = Category::factory()->create(['name' => 'Bakery']);
        Sanctum::actingAs($this->owner, ['*']);
    }

    private function create(array $data)
    {
        return $this->postJson('/api/products', [
            'category_id' => $this->category->id, 'name' => 'Bread', 'price' => 4, 'stock' => 10, ...$data,
        ]);
    }

    #[Test]
    public function a_sku_is_tidied_and_saved_in_capitals(): void
    {
        $this->create(['sku' => '  bread-001 '])->assertCreated()->assertJsonPath('data.sku', 'BREAD-001');
        $this->create(['sku' => ''])->assertCreated()->assertJsonPath('data.sku', null);
        $this->create(['sku' => '9556001234567'])->assertCreated()->assertJsonPath('data.sku', '9556001234567');
    }

    #[Test]
    public function a_sku_can_only_use_safe_characters(): void
    {
        foreach (['-BREAD', 'BREAD 1', '=SUM(A1)', 'ROTI#1', str_repeat('A', 65)] as $bad) {
            $this->create(['sku' => $bad])->assertJsonValidationErrors('sku');
        }
        $this->create(['sku' => 'A.B_C/D-1'])->assertCreated();
    }

    #[Test]
    public function a_sku_is_unique_within_a_shop_but_not_across_shops(): void
    {
        $this->create(['sku' => 'BREAD-001'])->assertCreated();

        $this->create(['sku' => 'bread-001'])
            ->assertJsonValidationErrors(['sku' => 'Another product already uses this SKU.']);

        // Another shop may use the same code.
        $otherShop = Team::factory()->create();
        app(CurrentTeam::class)->set($otherShop);
        $this->assertTrue(Product::factory()->create(['sku' => 'BREAD-001'])->exists);
    }

    #[Test]
    public function editing_a_product_keeps_its_own_sku(): void
    {
        $bread = Product::factory()->create(['sku' => 'BREAD-001']);
        Product::factory()->create(['sku' => 'BUN-001']);

        $this->putJson("/api/products/{$bread->id}", ['sku' => 'BREAD-001', 'price' => 5])->assertOk();
        $this->putJson("/api/products/{$bread->id}", ['sku' => 'BUN-001'])->assertJsonValidationErrors('sku');
    }

    #[Test]
    public function a_product_in_the_trash_still_holds_its_sku(): void
    {
        Product::factory()->create(['sku' => 'BREAD-001'])->delete();

        $this->create(['sku' => 'BREAD-001'])->assertJsonValidationErrors([
            'sku' => 'A product in the trash already uses this SKU. Restore it, or delete it for good, first.',
        ]);
    }

    #[Test]
    public function products_can_be_found_by_sku(): void
    {
        Product::factory()->create(['name' => 'Wholemeal Bread', 'sku' => 'BAKE-001']);
        Product::factory()->create(['name' => 'Croissant', 'sku' => 'BAKE-002']);
        Product::factory()->create(['name' => 'Bakewell Tart']);

        $this->getJson('/api/products?search=bake-00')->assertOk()->assertJsonPath('meta.total', 2);
        $this->actingAs($this->owner)->get('/products?search=BAKE-002')->assertSee('Croissant')->assertDontSee('Wholemeal Bread');
        $this->actingAs($this->owner)->getJson('/search?q=bake-001')
            ->assertJsonPath('products.0.name', 'Wholemeal Bread')
            ->assertJsonPath('products.0.sku', 'BAKE-001');

        // The name search still works, and stays inside this shop.
        $this->getJson('/api/products?search=Bakewell')->assertJsonPath('meta.total', 1);
        app(CurrentTeam::class)->set(Team::factory()->create());
        Product::factory()->create(['name' => 'Other shop bread', 'sku' => 'BAKE-009']);
        app(CurrentTeam::class)->set($this->owner->currentTeam);
        $this->getJson('/api/products?search=BAKE-0')->assertJsonPath('meta.total', 2);
    }

    #[Test]
    public function skus_go_through_import_and_export_as_text(): void
    {
        Product::factory()->create(['name' => 'Old Bread', 'sku' => 'BREAD-001']);
        Product::factory()->create(['name' => 'Barcode bun', 'sku' => '0123456789012']);
        $rows = [
            ['Baguette', 'bake-002', 'Bakery', 6, 10, 'enabled'],
            ['Same code twice', 'BAKE-002', 'Bakery', 2, 10, 'enabled'],
            ['Taken code', 'bread-001', 'Bakery', 2, 10, 'enabled'],
            ['No code', null, 'Bakery', 2, 10, 'enabled'],
        ];
        $file = new class($rows) implements FromArray, WithHeadings, WithStrictNullComparison
        {
            public function __construct(private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return ['Name', 'SKU', 'Category', 'Price', 'Stock', 'Status'];
            }
        };

        $this->post('/api/products/import', ['file' => UploadedFile::fake()->createWithContent('bakery.xlsx', Excel::raw($file, ExcelFormat::XLSX))], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('failed.0.errors', ['Another product already uses this SKU.'])
            ->assertJsonPath('failed.1.errors', ['Another product already uses this SKU.']);

        $this->assertSame('BAKE-002', Product::where('name', 'Baguette')->value('sku'));
        $this->assertNull(Product::where('name', 'No code')->value('sku'));

        // Exported as text, so the barcode's leading zero survives.
        $path = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
        file_put_contents($path, Excel::raw(new ProductsExport(app(ProductService::class)->query(['search' => 'Barcode'])), ExcelFormat::XLSX));
        $cell = IOFactory::load($path)->getActiveSheet()->getCell('C2');
        @unlink($path);

        $this->assertSame('0123456789012', $cell->getValue());
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
    }
}
