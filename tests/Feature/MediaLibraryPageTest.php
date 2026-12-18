<?php

namespace Tests\Feature;

use App\Filament\Forms\Components\MediaPicker;
use App\Filament\Pages\Content\MediaLibrary;
use App\Models\Admin;
use App\Models\Manufacturer;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Media Library admin page (folders, move, delete rules, search) and the
 * chunked upload endpoint behind its drag-and-drop uploader.
 */
class MediaLibraryPageTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');

        $this->seed([SettingsSeeder::class, RolesSeeder::class, AdminSeeder::class]);
        $this->admin = Admin::where('email', 'superadmin@oeparts.test')->firstOrFail();
        $this->actingAs($this->admin, 'admin');
    }

    private function file(string $name, ?int $folderId = null, array $extra = []): MediaFile
    {
        return MediaFile::create(array_merge([
            'uploaded_by' => $this->admin->id,
            'folder_id' => $folderId,
            'file_name' => $name,
            'file_path' => 'media/'.$name,
            'file_url' => '/storage/media/'.$name,
            'mime_type' => 'image/png',
            'kind' => 'image',
            'size' => 1000,
        ], $extra));
    }

    private function page()
    {
        return Livewire::test(MediaLibrary::class);
    }

    #[Test]
    public function the_page_renders_with_the_module_folders(): void
    {
        $this->file('a.png', MediaFolder::forKey('blog')->id);

        $this->page()
            ->assertOk()
            ->assertSee('All media')
            ->assertSee('Products')
            ->assertSee('Brands')
            ->assertSee('a.png');
    }

    #[Test]
    public function opening_a_folder_shows_only_its_own_files_and_all_media_shows_everything(): void
    {
        $blog = MediaFolder::forKey('blog');
        $this->file('in-blog.png', $blog->id);
        $this->file('in-pages.png', MediaFolder::forKey('pages')->id);

        $this->page()->call('openFolder', $blog->id)
            ->assertSee('in-blog.png')->assertDontSee('in-pages.png')
            ->call('openFolder', null)
            ->assertSee('in-blog.png')->assertSee('in-pages.png');
    }

    #[Test]
    public function search_inside_a_folder_includes_its_subfolders(): void
    {
        $products = MediaFolder::forKey('products');
        $sub = MediaFolder::create(['parent_id' => $products->id, 'name' => 'Brakes']);
        $this->file('brake-pad.png', $sub->id);
        $this->file('other-pad.png', MediaFolder::forKey('blog')->id);

        $this->page()->call('openFolder', $products->id)
            ->set('search', 'pad')
            ->assertSee('brake-pad.png')
            ->assertDontSee('other-pad.png');
    }

    #[Test]
    public function folders_can_be_created_nested_renamed_and_blocked_when_duplicate(): void
    {
        $products = MediaFolder::forKey('products');

        $this->page()
            ->call('createFolder', 'Brakes', $products->id)
            ->call('createFolder', 'brakes', $products->id); // duplicate, case-insensitive

        $this->assertSame(1, MediaFolder::where('parent_id', $products->id)->count());

        $brakes = MediaFolder::where('name', 'Brakes')->first();
        $this->page()->call('renameFolder', $brakes->id, 'Brake parts');
        $this->assertSame('Brake parts', $brakes->fresh()->name);
    }

    #[Test]
    public function folder_depth_is_limited(): void
    {
        config(['media.max_folder_depth' => 2]);

        $products = MediaFolder::forKey('products'); // depth 1
        $this->page()->call('createFolder', 'Level 2', $products->id);
        $level2 = MediaFolder::where('name', 'Level 2')->first();

        $this->page()->call('createFolder', 'Level 3', $level2->id);

        $this->assertNull(MediaFolder::where('name', 'Level 3')->first());
    }

    #[Test]
    public function a_folder_cannot_be_moved_into_itself_and_system_folders_cannot_move_or_be_deleted(): void
    {
        $products = MediaFolder::forKey('products');
        $a = MediaFolder::create(['parent_id' => $products->id, 'name' => 'A']);
        $b = MediaFolder::create(['parent_id' => $a->id, 'name' => 'B']);

        $this->page()
            ->call('moveFolder', $a->id, $b->id)           // into its own child
            ->call('moveFolder', $products->id, $a->id)    // system folder
            ->call('deleteFolder', $products->id);         // system folder

        $this->assertSame($products->id, $a->fresh()->parent_id);
        $this->assertNull($products->fresh()->parent_id);
        $this->assertNotNull(MediaFolder::forKey('products'));

        $this->page()->call('moveFolder', $b->id, null);
        $this->assertNull($b->fresh()->parent_id);
    }

    #[Test]
    public function only_an_empty_folder_can_be_deleted(): void
    {
        $products = MediaFolder::forKey('products');
        $folder = MediaFolder::create(['parent_id' => $products->id, 'name' => 'Full']);
        $this->file('x.png', $folder->id);

        $this->page()->call('deleteFolder', $folder->id);
        $this->assertNotNull($folder->fresh());

        MediaFile::query()->delete();
        $this->page()->call('deleteFolder', $folder->id);
        $this->assertNull(MediaFolder::find($folder->id));
    }

    #[Test]
    public function files_can_be_moved_between_folders(): void
    {
        $a = $this->file('a.png');
        $b = $this->file('b.png');
        $brands = MediaFolder::forKey('brands');

        $this->page()->call('moveFiles', [$a->id, $b->id], $brands->id);

        $this->assertSame($brands->id, $a->fresh()->folder_id);
        $this->assertSame($brands->id, $b->fresh()->folder_id);
        // The URL does not change when a file changes folder.
        $this->assertSame('media/a.png', $a->fresh()->file_path);
    }

    #[Test]
    public function a_file_in_use_survives_a_bulk_delete_while_an_unused_one_goes(): void
    {
        $used = $this->file('logo.png');
        $free = $this->file('free.png');
        Manufacturer::create([
            'name' => ['en' => 'Mfr'], 'slug' => 'mfr-lib', 'country_code' => 'DE',
            'is_active' => true, 'logo_id' => $used->id,
        ]);

        $this->page()->call('deleteFiles', [$used->id, $free->id]);

        $this->assertDatabaseHas('media_files', ['id' => $used->id]);
        $this->assertDatabaseMissing('media_files', ['id' => $free->id]);
    }

    #[Test]
    public function file_details_can_be_edited(): void
    {
        $media = $this->file('d.png');

        $this->page()
            ->call('openDetail', $media->id)
            ->set('detail.alt_text', 'A brake pad')
            ->set('detail.caption', 'Front axle')
            ->set('detail.title', 'Brake pad')
            ->call('saveDetail');

        $media->refresh();
        $this->assertSame('A brake pad', $media->alt_text);
        $this->assertSame('Front axle', $media->caption);
        $this->assertSame('Brake pad', $media->title);
    }

    #[Test]
    public function an_admin_without_the_media_permissions_cannot_open_or_change_anything(): void
    {
        $nobody = Admin::factory()->create(['is_active' => true]);
        $this->actingAs($nobody, 'admin');
        $this->assertFalse(MediaLibrary::canAccess());

        // A viewer ('view media' only) may open the page but not change anything.
        $viewer = Admin::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('view media');
        $this->actingAs($viewer, 'admin');
        $this->assertTrue(MediaLibrary::canAccess());

        $media = $this->file('keep.png');
        $folder = MediaFolder::forKey('blog');

        $this->page()
            ->call('deleteFiles', [$media->id])
            ->call('moveFiles', [$media->id], $folder->id)
            ->call('createFolder', 'Nope', null);

        $this->assertDatabaseHas('media_files', ['id' => $media->id, 'folder_id' => null]);
        $this->assertNull(MediaFolder::where('name', 'Nope')->first());
    }

    // ── picker modal data ───────────────────────────────────────────────

    #[Test]
    public function the_browse_endpoint_filters_by_folder_kind_and_search(): void
    {
        $blog = MediaFolder::forKey('blog');
        $sub = MediaFolder::create(['parent_id' => $blog->id, 'name' => '2026']);
        $this->file('hero.png', $blog->id);
        $this->file('deep-hero.png', $sub->id);
        $this->file('manual.pdf', $blog->id, ['kind' => 'document', 'mime_type' => 'application/pdf']);
        $this->file('elsewhere.png', MediaFolder::forKey('pages')->id);

        $names = fn ($response) => collect($response->json('files'))->pluck('name')->sort()->values()->all();

        // Inside a folder: only its own files.
        $this->assertSame(['hero.png', 'manual.pdf'], $names($this->getJson(route('admin.media.browse', ['folder' => $blog->id]))));

        // Kind filter.
        $this->assertSame(['hero.png'], $names($this->getJson(route('admin.media.browse', ['folder' => $blog->id, 'kinds' => ['image']]))));

        // A search inside a folder looks through its subfolders.
        $this->assertSame(['deep-hero.png', 'hero.png'], $names($this->getJson(route('admin.media.browse', ['folder' => $blog->id, 'q' => 'hero']))));

        // No folder: everything; the tree is returned for the modal.
        $response = $this->getJson(route('admin.media.browse'));
        $this->assertSame(4, $response->json('total'));
        $this->assertContains('Blog', collect($response->json('folders'))->pluck('name')->all());
    }

    #[Test]
    public function the_picker_field_previews_by_id_and_by_path(): void
    {
        $media = $this->file('logo.png', MediaFolder::forKey('branding')->id, ['file_path' => 'media/2026/12/logo.png']);

        $picker = MediaPicker::class;

        $this->assertSame('logo.png', $picker::previewFor($media->id, false)['name']);
        $this->assertSame('logo.png', $picker::previewFor('media/2026/12/logo.png', true)['name']);
        $this->assertNull($picker::previewFor(null, false));
        $this->assertNull($picker::previewFor('', true));
        $this->assertNull($picker::previewFor('gone/missing.png', true));
    }

    // ── chunked upload endpoint ─────────────────────────────────────────

    private function sendChunk(string $uploadId, int $index, int $total, string $name, string $bytes, ?int $folderId = null)
    {
        return $this->post(route('admin.media.upload-chunk'), array_filter([
            'upload_id' => $uploadId,
            'index' => $index,
            'total' => $total,
            'filename' => $name,
            'folder_id' => $folderId,
            'chunk' => UploadedFile::fake()->createWithContent('part', $bytes),
        ], fn ($v) => $v !== null), ['Accept' => 'application/json']);
    }

    #[Test]
    public function a_file_sent_in_pieces_is_assembled_and_stored(): void
    {
        $pdf = "%PDF-1.4\n".str_repeat('x', 3000)."\n%%EOF";
        $pieces = str_split($pdf, 1500);
        $id = str_repeat('a', 32);
        $docs = MediaFolder::forKey('documents');

        foreach ($pieces as $i => $piece) {
            $response = $this->sendChunk($id, $i, count($pieces), 'spec.pdf', $piece, $docs->id)->assertOk();
            $this->assertSame($i === count($pieces) - 1, $response->json('complete'));
        }

        $media = MediaFile::where('file_name', 'spec.pdf')->firstOrFail();
        $this->assertSame('document', $media->kind);
        $this->assertSame($docs->id, $media->folder_id);
        $this->assertSame(strlen($pdf), (int) $media->size);
        $this->assertSame($pdf, Storage::disk('public')->get($media->file_path));
        $this->assertSame([], Storage::disk('local')->allFiles('media-chunks'), 'pieces are cleaned up');
    }

    #[Test]
    public function an_assembled_file_that_fails_validation_is_rejected_and_cleaned_up(): void
    {
        $id = str_repeat('b', 32);

        $this->sendChunk($id, 0, 1, 'evil.php', '<?php echo 1;')
            ->assertStatus(422);

        $this->assertDatabaseMissing('media_files', ['file_name' => 'evil.php']);
        $this->assertSame([], Storage::disk('local')->allFiles('media-chunks'));
    }

    #[Test]
    public function a_bad_upload_id_or_an_unauthorised_admin_is_refused(): void
    {
        $this->sendChunk('../../etc', 0, 1, 'a.pdf', "%PDF-1.4\nx")->assertStatus(422);

        $limited = Admin::factory()->create(['is_active' => true]);
        $this->actingAs($limited, 'admin');
        $this->sendChunk(str_repeat('c', 32), 0, 1, 'a.pdf', "%PDF-1.4\nx")->assertStatus(403);
    }
}
