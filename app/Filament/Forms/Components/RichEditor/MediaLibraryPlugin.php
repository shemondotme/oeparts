<?php

namespace App\Filament\Forms\Components\RichEditor;

use App\Filament\Forms\Components\MediaPicker;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaUploadService;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\HasToolbarButtons;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Media Library integration for Filament's RichEditor:
 *
 *  - a toolbar button "Insert from media library" that opens the library
 *    picker and inserts the chosen image;
 *  - images attached with the editor's own upload button (and pasted or
 *    dropped ones) are stored through MediaUploadService, so they get the
 *    same safety checks and image optimisation as every other upload and show
 *    up in the library, in this editor's module folder.
 *
 * Inserted images use the site-relative path (/storage/media/...), so content
 * keeps working when the domain changes.
 */
class MediaLibraryPlugin implements HasToolbarButtons, RichContentPlugin
{
    public function __construct(private readonly ?string $folderKey = null) {}

    public static function make(?string $folderKey = null): self
    {
        return new self($folderKey);
    }

    /** Route the editor's own attachments through the media library. */
    public function configure(RichEditor $editor): RichEditor
    {
        return $editor
            ->plugins([$this])
            ->saveUploadedFileAttachmentUsing(function (TemporaryUploadedFile $file): string {
                $upload = new UploadedFile(
                    $file->getRealPath(),
                    $file->getClientOriginalName(),
                    $file->getMimeType(),
                    null,
                    true,
                );

                try {
                    $media = app(MediaUploadService::class)->store(
                        $upload,
                        $this->folderId(),
                        null,
                        auth('admin')->id(),
                        ['image'],
                    );
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
                }

                return $media->file_path;
            });
    }

    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEnabledToolbarButtons(): array
    {
        return ['attachFromLibrary'];
    }

    public function getDisabledToolbarButtons(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('attachFromLibrary')
                ->label('Insert from media library')
                ->action(arguments: '{}')
                ->icon(Heroicon::Photo),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make('attachFromLibrary')
                ->label('Insert from media library')
                ->modalHeading('Insert image from the media library')
                ->modalWidth(Width::Large)
                ->schema([
                    MediaPicker::make('media_id')
                        ->label('Image')
                        ->folder($this->folderKey)
                        ->required(),
                    TextInput::make('alt')
                        ->label('Alt text')
                        ->maxLength(1000)
                        ->helperText('Leave empty to use the alt text saved with the image.'),
                ])
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $media = MediaFile::find($data['media_id'] ?? null);

                    if (! $media || ! $media->isImage()) {
                        return;
                    }

                    $component->runCommands(
                        [
                            EditorCommand::make('insertContent', arguments: [[
                                'type' => 'image',
                                'attrs' => [
                                    'alt' => ($data['alt'] ?? null) ?: $media->alt_text,
                                    'src' => $this->relativeUrl($media),
                                ],
                            ]]),
                        ],
                        editorSelection: $arguments['editorSelection'] ?? null,
                    );
                }),
        ];
    }

    private function folderId(): ?int
    {
        return $this->folderKey ? MediaFolder::forKey($this->folderKey)?->id : null;
    }

    /** /storage/media/2026/12/x.webp — no host, so a domain move cannot break it. */
    private function relativeUrl(MediaFile $media): string
    {
        $path = parse_url((string) $media->file_url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : (string) $media->file_url;
    }
}
