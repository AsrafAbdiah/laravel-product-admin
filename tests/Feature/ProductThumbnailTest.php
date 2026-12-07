<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductThumbnail;
use App\Support\Initials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductThumbnailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    private function createWithPhoto(): Product
    {
        $this->post('/products', [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Desk Lamp',
            'price' => '59.90',
            'stock' => 8,
            'enabled' => 1,
            'image' => UploadedFile::fake()->image('lamp.png', 600, 400),
        ])->assertSessionHasNoErrors();

        return Product::sole();
    }

    private function update(Product $product, array $changes): void
    {
        $this->put("/products/{$product->id}", $changes + [
            'category_id' => $product->category_id,
            'name' => $product->name,
            'price' => $product->price,
            'stock' => $product->stock,
            'enabled' => 1,
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function uploading_a_photo_makes_a_small_square_copy_for_lists(): void
    {
        $product = $this->createWithPhoto();

        Storage::disk('public')->assertExists($product->thumbnail_path);
        [$width, $height, $type] = getimagesize(Storage::disk('public')->path($product->thumbnail_path));
        $this->assertSame([ProductThumbnail::SIZE, ProductThumbnail::SIZE, IMAGETYPE_WEBP], [$width, $height, $type]);

        // Lists load the small copy; the product's own page loads the original.
        $this->get('/products')->assertSee($product->thumbnail_url)->assertDontSee($product->image_url);
        $this->get("/products/{$product->id}")->assertSee($product->image_url);
    }

    #[Test]
    public function replacing_the_photo_replaces_the_thumbnail_too(): void
    {
        $product = $this->createWithPhoto();
        $old = $product->thumbnail_path;

        $this->update($product, ['image' => UploadedFile::fake()->image('new.png', 300, 300)]);

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($product->fresh()->thumbnail_path);
    }

    #[Test]
    public function editing_other_fields_keeps_the_photo_and_thumbnail(): void
    {
        $product = $this->createWithPhoto();

        $this->update($product, ['name' => 'Renamed Lamp']);

        Storage::disk('public')->assertExists([$product->image_path, $product->thumbnail_path]);
        $this->assertSame($product->thumbnail_path, $product->fresh()->thumbnail_path);
    }

    #[Test]
    public function removing_the_photo_or_deleting_the_product_for_good_removes_both_files(): void
    {
        $product = $this->createWithPhoto();
        $this->update($product, ['remove_image' => 1]);
        Storage::disk('public')->assertMissing([$product->image_path, $product->thumbnail_path]);
        $this->assertNull($product->fresh()->thumbnail_path);

        $product->fresh()->forceDelete();
        $another = $this->createWithPhoto();
        $another->delete();
        $this->delete("/products/{$another->id}/force")->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing([$another->image_path, $another->thumbnail_path]);
    }

    #[Test]
    #[RequiresPhpExtension('exif')]
    public function sideways_phone_photos_are_turned_upright(): void
    {
        // Stored sideways: red on the left, blue on the right, plus a note
        // (EXIF orientation 6) to turn it a quarter clockwise: red goes on top.
        $image = imagecreatetruecolor(400, 400);
        imagefilledrectangle($image, 0, 0, 199, 399, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 200, 0, 399, 399, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();

        $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
        $exif = "Exif\0\0".$tiff;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        Storage::disk('public')->put('products/phone.jpg', $jpeg);

        $path = app(ProductThumbnail::class)->make('products/phone.jpg');

        $thumb = imagecreatefromwebp(Storage::disk('public')->path($path));
        $top = imagecolorsforindex($thumb, imagecolorat($thumb, 100, 20));
        $bottom = imagecolorsforindex($thumb, imagecolorat($thumb, 100, 180));
        $this->assertGreaterThan($top['blue'], $top['red']);
        $this->assertGreaterThan($bottom['red'], $bottom['blue']);
    }

    #[Test]
    public function huge_broken_or_missing_pictures_get_no_thumbnail(): void
    {
        $thumbnails = app(ProductThumbnail::class);

        // A tiny file that claims to be 30,000 x 30,000 pixels: never decoded.
        $ihdr = 'IHDR'.pack('NN', 30000, 30000)."\x08\x02\0\0\0";
        Storage::disk('public')->put('products/bomb.png', "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr)));
        Storage::disk('public')->put('products/broken.jpg', 'not a picture');

        $this->assertNull($thumbnails->make('products/bomb.png'));
        $this->assertNull($thumbnails->make('products/broken.jpg'));
        $this->assertNull($thumbnails->make('products/missing.jpg'));
    }

    #[Test]
    public function without_a_thumbnail_lists_fall_back_to_the_original_photo(): void
    {
        $product = Product::factory()->create(['image_path' => 'products/old.jpg']);

        $this->assertSame($product->image_url, $product->thumbnail_url);
        $this->get('/products')->assertSee($product->image_url);
    }

    #[Test]
    public function the_command_makes_missing_thumbnails_without_touching_anything_else(): void
    {
        Storage::disk('public')->put('products/old.png', UploadedFile::fake()->image('old.png', 300, 300)->getContent());
        $this->travel(-3)->days();
        $product = Product::factory()->create(['image_path' => 'products/old.png']);
        $gone = Product::factory()->create(['image_path' => 'products/gone.png']);
        $this->travelBack();

        $this->artisan('bandaros:make-thumbnails')
            ->expectsOutput('Made 1 thumbnail(s), skipped 1.')
            ->assertSuccessful();

        $fresh = $product->fresh();
        Storage::disk('public')->assertExists($fresh->thumbnail_path);
        $this->assertTrue($product->updated_at->equalTo($fresh->updated_at));
        $this->assertNull($gone->fresh()->thumbnail_path);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'two words' => ['Desk Lamp', 'DL'],
            'one word' => ['Sapiens', 'SA'],
            'starts with a number' => ['27" IPS Monitor', 'IM'],
            'hyphenated' => ['T-shirt', 'TS'],
            'only numbers' => ['500', '50'],
            'other alphabets' => ['咖啡 豆', '咖豆'],
        ];
    }

    #[Test]
    #[DataProvider('names')]
    public function products_without_a_photo_show_their_initials(string $name, string $initials): void
    {
        $this->assertSame($initials, Initials::of($name));

        $product = Product::factory()->create(['name' => $name, 'image_path' => null]);
        $this->get('/products')->assertSee('tile-'.($product->category_id % 6), false)->assertSee($initials);
    }
}
