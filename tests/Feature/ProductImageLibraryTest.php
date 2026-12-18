<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\MediaUploadService;
use App\Services\MediaUsageService;
use App\Services\ProductImageMediaSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Product pictures appear in Media Library > Products, but keep their own
 * product-images/ path, thumbnails and product_images row.
 */
class ProductImageLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function png(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pi');
        imagepng(imagecreatetruecolor(20, 10), $tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    #[Test]
    public function a_new_product_image_is_listed_in_the_products_folder_without_moving_the_file(): void
    {
        Storage::disk('public')->put('product-images/a.png', $this->png());
        $product = Product::factory()->create(['oem_number' => '06L906036L']);

        ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/a.png', 'is_featured' => true]);

        $media = MediaFile::where('file_path', 'product-images/a.png')->firstOrFail();
        $this->assertSame(MediaFolder::forKey('products')->id, $media->folder_id);
        $this->assertSame('image', $media->kind);
        $this->assertSame('06L906036L', $media->title);
        $this->assertSame(20, $media->width);
        Storage::disk('public')->assertExists('product-images/a.png');
    }

    #[Test]
    public function the_same_path_is_registered_only_once(): void
    {
        Storage::disk('public')->put('product-images/a.png', $this->png());
        $product = Product::factory()->create();

        ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/a.png']);
        ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/a.png']);

        $this->assertSame(1, MediaFile::where('file_path', 'product-images/a.png')->count());
    }

    #[Test]
    public function a_row_whose_file_is_missing_still_saves_and_is_not_registered(): void
    {
        $product = Product::factory()->create();

        $image = ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/gone.jpg']);

        $this->assertNotNull($image->id);
        $this->assertSame(0, MediaFile::where('file_path', 'product-images/gone.jpg')->count());
    }

    #[Test]
    public function uploads_into_the_products_folder_land_in_product_images(): void
    {
        $media = app(MediaUploadService::class)->store(
            UploadedFile::fake()->image('bolt.png', 40, 40),
            MediaFolder::forKey('products')->id,
        );

        $this->assertStringStartsWith('product-images/'.now()->format('Y/m').'/', $media->file_path);

        $sub = MediaFolder::create(['parent_id' => MediaFolder::forKey('products')->id, 'name' => 'Brakes']);
        $nested = app(MediaUploadService::class)->store(UploadedFile::fake()->image('pad.png', 40, 40), $sub->id);
        $this->assertStringStartsWith('product-images/', $nested->file_path);

        $blog = app(MediaUploadService::class)->store(UploadedFile::fake()->image('post.png', 40, 40), MediaFolder::forKey('blog')->id);
        $this->assertStringStartsWith('media/', $blog->file_path);
    }

    #[Test]
    public function a_file_in_use_by_a_product_cannot_be_deleted_and_shows_as_used(): void
    {
        Storage::disk('public')->put('product-images/a.png', $this->png());
        $product = Product::factory()->create();
        ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/a.png']);
        $media = MediaFile::where('file_path', 'product-images/a.png')->firstOrFail();

        $usage = app(MediaUsageService::class);
        $this->assertSame(['product image' => 1], $usage->usages($media));
        $this->assertSame([$media->id], $usage->usedIds([$media->id]));

        $this->expectException(\RuntimeException::class);
        $usage->delete($media);
    }

    #[Test]
    public function deleting_an_unused_product_file_also_removes_its_generated_siblings(): void
    {
        $disk = Storage::disk('public');
        $disk->put('product-images/b.png', $this->png());
        $disk->put('product-images/b-thumb.png', $this->png());
        $disk->put('product-images/b-medium.png', $this->png());
        $media = MediaFile::create([
            'file_name' => 'b.png', 'file_path' => 'product-images/b.png', 'file_url' => '/x', 'mime_type' => 'image/png', 'kind' => 'image', 'size' => 1,
        ]);

        app(MediaUsageService::class)->delete($media);

        $disk->assertMissing('product-images/b.png');
        $disk->assertMissing('product-images/b-thumb.png');
        $disk->assertMissing('product-images/b-medium.png');
        $this->assertNull(MediaFile::find($media->id));
    }

    #[Test]
    public function adopt_copies_a_file_from_another_folder_into_product_images_and_leaves_the_original(): void
    {
        Storage::disk('public')->put('media/2026/12/x.png', $this->png());

        $adopted = app(ProductImageMediaSync::class)->adopt('media/2026/12/x.png');

        $this->assertStringStartsWith('product-images/', $adopted);
        $this->assertStringEndsWith('.png', $adopted);
        Storage::disk('public')->assertExists($adopted);
        Storage::disk('public')->assertExists('media/2026/12/x.png');
        $this->assertSame('product-images/keep.png', app(ProductImageMediaSync::class)->adopt('product-images/keep.png'));
        $this->assertNull(app(ProductImageMediaSync::class)->adopt(null));
    }

    #[Test]
    public function deleting_an_admin_keeps_the_media_rows_they_uploaded(): void
    {
        $admin = Admin::factory()->create(['is_active' => true]);
        $media = MediaFile::create([
            'uploaded_by' => $admin->id, 'file_name' => 'k.png', 'file_path' => 'media/k.png', 'file_url' => '/x',
            'mime_type' => 'image/png', 'kind' => 'image', 'size' => 1,
        ]);

        $admin->delete();

        $this->assertNotNull(MediaFile::find($media->id));
        $this->assertNull($media->fresh()->uploaded_by);
    }

    #[Test]
    public function saving_a_product_image_from_another_folder_copies_it_once_at_save_time(): void
    {
        Storage::disk('public')->put('media/2026/12/pick.png', $this->png());
        $product = Product::factory()->create();

        $image = new ProductImage(['product_id' => $product->id, 'path' => 'media/2026/12/pick.png']);
        $this->assertCount(0, Storage::disk('public')->allFiles('product-images')); // nothing copied by merely building it

        $image->save();
        $image->save(); // an unchanged re-save must not copy again

        $this->assertStringStartsWith('product-images/', $image->fresh()->path);
        $this->assertCount(1, array_filter(Storage::disk('public')->allFiles('product-images'), fn ($f) => ! str_contains($f, '-thumb') && ! str_contains($f, '-medium')));
        Storage::disk('public')->assertExists('media/2026/12/pick.png');
    }

    #[Test]
    public function the_backfill_command_registers_existing_pictures_and_is_repeatable(): void
    {
        Storage::disk('public')->put('product-images/old.png', $this->png());
        $product = Product::factory()->create();
        ProductImage::create(['product_id' => $product->id, 'path' => 'product-images/old.png']);
        MediaFile::where('file_path', 'product-images/old.png')->delete(); // as if created before the library existed

        $this->artisan('media:sync-product-images', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, MediaFile::where('file_path', 'product-images/old.png')->count());

        $this->artisan('media:sync-product-images')->assertSuccessful();
        $this->artisan('media:sync-product-images')->assertSuccessful();
        $this->assertSame(1, MediaFile::where('file_path', 'product-images/old.png')->count());
    }
}
