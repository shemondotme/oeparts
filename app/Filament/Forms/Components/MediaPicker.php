<?php

namespace App\Filament\Forms\Components;

use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaUploadService;
use Filament\Forms\Components\Field;
use Illuminate\Support\Facades\Storage;

/**
 * Choose (or upload) a file from the Media Library inside any form.
 *
 *   MediaPicker::make('featured_image_id')->folder('blog')            // stores the media id
 *   MediaPicker::make('logo_id')->folder('branding')->storesPath()    // stores media_files.file_path
 *
 * `folder()` is the system-folder key (see config/media.php) the picker opens
 * in and uploads into, so each module's files end up in their own folder.
 * `kinds()` limits what can be chosen or uploaded (default: images only).
 *
 * `storesPath()` exists for the settings that already hold a path on the
 * public disk (site logo, favicon, default OG image): consumers keep reading
 * the same value, and an old path with no library row still previews.
 */
class MediaPicker extends Field
{
    protected string $view = 'filament.forms.components.media-picker';

    /** @var array<int, string> */
    protected array $kinds = ['image'];

    protected ?string $folderKey = null;

    protected bool $storesPath = false;

    /** @param  array<int, string>  $kinds image|document|archive|video */
    public function kinds(array $kinds): static
    {
        $this->kinds = array_values($kinds);

        return $this;
    }

    public function folder(?string $systemKey): static
    {
        $this->folderKey = $systemKey;

        return $this;
    }

    public function storesPath(bool $condition = true): static
    {
        $this->storesPath = $condition;

        return $this;
    }

    /** @return array<int, string> */
    public function getKinds(): array
    {
        return $this->kinds;
    }

    public function getStoresPath(): bool
    {
        return $this->storesPath;
    }

    public function getDefaultFolderId(): ?int
    {
        return $this->folderKey ? MediaFolder::forKey($this->folderKey)?->id : null;
    }

    /** What the picker's browser-side uploader needs, limited to this field's kinds. */
    public function getUploadConfig(): array
    {
        return array_merge(app(MediaUploadService::class)->clientConfig(), ['allowedKinds' => $this->kinds]);
    }

    /** @return array{url: string, name: string, kind: string|null}|null */
    public function getPreview(): ?array
    {
        // getRawState(), not getState(): this runs while the form renders, and
        // getState() validates and dehydrates the component (and re-enters the
        // render on a settings page), which exhausted memory there.
        return static::previewFor($this->getRawState(), $this->storesPath);
    }

    /**
     * @param  mixed  $state  a media id, or (when $storesPath) a path on the public disk
     * @return array{url: string, name: string, kind: string|null}|null
     */
    public static function previewFor(mixed $state, bool $storesPath): ?array
    {
        if (blank($state)) {
            return null;
        }

        $media = $storesPath
            ? MediaFile::where('file_path', (string) $state)->first()
            : MediaFile::find($state);

        if ($media) {
            return ['url' => (string) $media->file_url, 'name' => (string) ($media->title ?: $media->file_name), 'kind' => $media->kind];
        }

        // A path saved before the library existed (or with its row deleted).
        if ($storesPath && Storage::disk('public')->exists((string) $state)) {
            return ['url' => Storage::disk('public')->url((string) $state), 'name' => basename((string) $state), 'kind' => 'image'];
        }

        return null;
    }
}
