<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Manufacturer;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaUploadService;
use App\Services\MediaUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Folders, the central upload service and usage tracking of the media library.
 */
class MediaLibraryFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = Admin::factory()->create(['is_active' => true]);
    }

    private function service(): MediaUploadService
    {
        return app(MediaUploadService::class);
    }

    private function pdf(string $name = 'spec.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
    }

    // ── folders ─────────────────────────────────────────────────────────

    #[Test]
    public function the_migration_creates_the_module_folders(): void
    {
        foreach (['products', 'blog', 'pages', 'brands', 'branding', 'seo', 'documents', 'videos', 'unsorted'] as $key) {
            $this->assertNotNull(MediaFolder::forKey($key), "system folder {$key} exists");
        }
    }

    #[Test]
    public function folders_nest_and_report_their_descendants_and_ancestry(): void
    {
        $products = MediaFolder::forKey('products');
        $brakes = MediaFolder::create(['parent_id' => $products->id, 'name' => 'Brakes']);
        $pads = MediaFolder::create(['parent_id' => $brakes->id, 'name' => 'Pads']);

        $this->assertEqualsCanonicalizing([$products->id, $brakes->id, $pads->id], $products->descendantIds());
        $this->assertSame([$products->id, $brakes->id, $pads->id], array_map(fn ($f) => $f->id, $pads->ancestry()));
        $this->assertSame(3, $pads->depth());
    }

    // ── upload service ──────────────────────────────────────────────────

    #[Test]
    public function an_image_is_stored_with_kind_dimensions_and_a_default_folder(): void
    {
        $media = $this->service()->store(UploadedFile::fake()->image('part.jpg', 80, 60), null, 'A part', $this->admin->id);

        $this->assertSame('image', $media->kind);
        $this->assertSame(80, $media->width);
        $this->assertSame(60, $media->height);
        $this->assertSame(MediaFolder::forKey('unsorted')->id, $media->folder_id);
        $this->assertSame('A part', $media->alt_text);
        Storage::disk('public')->assertExists($media->file_path);
    }

    #[Test]
    public function a_pdf_lands_in_the_documents_folder_and_a_chosen_folder_wins(): void
    {
        $doc = $this->service()->store($this->pdf(), null, null, $this->admin->id);
        $this->assertSame('document', $doc->kind);
        $this->assertSame(MediaFolder::forKey('documents')->id, $doc->folder_id);
        $this->assertStringEndsWith('.pdf', $doc->file_path);

        $blog = MediaFolder::forKey('blog');
        $other = $this->service()->store($this->pdf('b.pdf'), $blog->id, null, $this->admin->id);
        $this->assertSame($blog->id, $other->folder_id);
    }

    #[Test]
    public function an_mp4_is_accepted_as_video(): void
    {
        $file = UploadedFile::fake()->createWithContent('clip.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");

        $media = $this->service()->store($file, null, null, $this->admin->id);

        $this->assertSame('video', $media->kind);
        $this->assertSame(MediaFolder::forKey('videos')->id, $media->folder_id);
    }

    #[Test]
    public function executable_and_double_extension_files_are_refused(): void
    {
        foreach (['shell.php', 'shell.php.jpg', 'page.html', 'logo.svg', 'run.exe'] as $name) {
            try {
                $this->service()->validate(UploadedFile::fake()->createWithContent($name, 'GIF89a<?php echo 1;'));
                $this->fail("{$name} should have been refused");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    #[Test]
    public function a_file_whose_content_does_not_match_its_extension_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service()->validate(UploadedFile::fake()->createWithContent('fake.pdf', 'this is not a pdf'));
    }

    #[Test]
    public function the_size_limit_of_each_kind_is_enforced(): void
    {
        config(['media.kinds.document.max_kb' => 1]);

        $big = UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('a', 5000));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('too large');

        $this->service()->validate($big);
    }

    #[Test]
    public function a_caller_can_restrict_the_accepted_kinds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service()->validate($this->pdf(), ['image']);
    }

    // ── picker endpoint keeps working, now folder-aware ─────────────────

    #[Test]
    public function the_picker_endpoint_stays_image_only_by_default_and_accepts_a_folder(): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->post('/admin/cms/media-picker/upload', ['file' => $this->pdf()])->assertStatus(422);

        $blog = MediaFolder::forKey('blog');
        $response = $this->post('/admin/cms/media-picker/upload', [
            'file' => UploadedFile::fake()->image('x.jpg', 40, 40),
            'folder_id' => $blog->id,
        ])->assertOk();

        $this->assertSame($blog->id, $response->json('file.folder_id'));
    }

    // ── usage tracking ──────────────────────────────────────────────────

    #[Test]
    public function a_file_in_use_cannot_be_deleted_and_an_unused_one_can(): void
    {
        $used = MediaFile::create([
            'uploaded_by' => $this->admin->id, 'file_name' => 'logo.png', 'file_path' => 'media/logo.png',
            'file_url' => '/storage/media/logo.png', 'mime_type' => 'image/png', 'size' => 100,
        ]);
        Manufacturer::create([
            'name' => ['en' => 'Mfr'], 'slug' => 'mfr-usage', 'country_code' => 'DE',
            'is_active' => true, 'logo_id' => $used->id,
        ]);
        $free = MediaFile::create([
            'uploaded_by' => $this->admin->id, 'file_name' => 'free.png', 'file_path' => 'media/free.png',
            'file_url' => '/storage/media/free.png', 'mime_type' => 'image/png', 'size' => 100,
        ]);

        $usage = app(MediaUsageService::class);

        $this->assertSame(['manufacturer logo' => 1], $usage->usages($used));
        $this->assertEqualsCanonicalizing([$used->id], $usage->usedIds([$used->id, $free->id]));

        try {
            $usage->delete($used);
            $this->fail('deleting a used file must throw');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('manufacturer logo', $e->getMessage());
        }
        $this->assertDatabaseHas('media_files', ['id' => $used->id]);

        $usage->delete($free);
        $this->assertDatabaseMissing('media_files', ['id' => $free->id]);
    }
}
