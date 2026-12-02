<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings\GeneralBrandSettings;
use App\Filament\Pages\Settings\SeoControlCenter;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\Setting;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A picture chosen on a settings page (share image, logo, favicon) is picked from the
 * media library and saved as the file's path on the public disk. These settings used to be
 * saved as "{"<id>":{}}" when they were plain uploads; the stored value must stay a plain path
 * because the storefront reads it that way.
 */
class SettingsFileUploadTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesSeeder::class, SettingsSeeder::class]);
        Storage::fake('public');

        $this->admin = Admin::factory()->create();
        $this->admin->assignRole('super_admin');
        $this->actingAs($this->admin, 'admin');
    }

    private function libraryImage(string $folderKey, string $name): MediaFile
    {
        Storage::disk('public')->put('media/2026/12/'.$name, 'x');

        return MediaFile::create([
            'uploaded_by' => $this->admin->id,
            'folder_id' => MediaFolder::forKey($folderKey)?->id,
            'file_name' => $name,
            'file_path' => 'media/2026/12/'.$name,
            'file_url' => '/storage/media/2026/12/'.$name,
            'mime_type' => 'image/png',
            'kind' => 'image',
            'size' => 1,
        ]);
    }

    #[Test]
    public function the_share_image_chosen_in_the_seo_control_center_is_saved_as_a_path(): void
    {
        $image = $this->libraryImage('seo', 'share.png');

        Livewire::test(SeoControlCenter::class)
            ->fillForm(['default_og_image' => $image->file_path])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = (string) Setting::where('key', 'default_og_image')->value('value');

        $this->assertSame('media/2026/12/share.png', $path);
        $this->assertStringNotContainsString('{', $path);
    }

    #[Test]
    public function saving_again_without_a_new_choice_keeps_the_stored_path(): void
    {
        $image = $this->libraryImage('seo', 'share.png');

        $component = Livewire::test(SeoControlCenter::class)
            ->fillForm(['default_og_image' => $image->file_path])
            ->call('save');

        $first = (string) Setting::where('key', 'default_og_image')->value('value');

        $component->fillForm(['twitter_handle' => '@oeparts'])->call('save');

        $this->assertSame($first, (string) Setting::where('key', 'default_og_image')->value('value'));
    }

    #[Test]
    public function the_logo_and_favicon_are_chosen_from_the_branding_folder_and_saved_as_paths(): void
    {
        $logo = $this->libraryImage('branding', 'logo.png');
        $favicon = $this->libraryImage('branding', 'favicon.png');

        Livewire::test(GeneralBrandSettings::class)
            ->fillForm(['logo_id' => $logo->file_path, 'favicon_id' => $favicon->file_path])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('media/2026/12/logo.png', (string) Setting::where('key', 'logo_id')->value('value'));
        $this->assertSame('media/2026/12/favicon.png', (string) Setting::where('key', 'favicon_id')->value('value'));
    }
}
