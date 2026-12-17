<?php

namespace Tests\Feature;

use App\Filament\Resources\BlogPostResource\Pages\CreateBlogPost;
use App\Filament\Resources\ManufacturerResource\Pages\CreateManufacturer;
use App\Filament\Resources\PageResource\Pages\CreatePage;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Page;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The forms that used to ask for a media file with a plain select now use the
 * library picker. They must still render, and saving must still store the media id.
 */
class MediaPickerFormsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([SettingsSeeder::class, RolesSeeder::class, AdminSeeder::class]);
        $this->admin = Admin::where('email', 'superadmin@oeparts.test')->firstOrFail();
        $this->actingAs($this->admin, 'admin');
    }

    #[Test]
    public function the_content_and_brand_forms_render_the_library_picker(): void
    {
        foreach ([CreatePage::class, CreateBlogPost::class, CreateManufacturer::class] as $component) {
            Livewire::test($component)
                ->assertOk()
                ->assertSee('Choose from library');
        }
    }

    #[Test]
    public function a_page_form_saves_the_chosen_media_id_as_the_featured_image(): void
    {
        $media = MediaFile::create([
            'uploaded_by' => $this->admin->id,
            'folder_id' => MediaFolder::forKey('pages')->id,
            'file_name' => 'hero.png', 'file_path' => 'media/hero.png', 'file_url' => '/storage/media/hero.png',
            'mime_type' => 'image/png', 'kind' => 'image', 'size' => 1,
        ]);

        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => ['en' => 'About us'],
                'slug' => 'about-us-media',
                'featured_image_id' => $media->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($media->id, Page::where('slug', 'about-us-media')->value('featured_image_id'));
    }
}
