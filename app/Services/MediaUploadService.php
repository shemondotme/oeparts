<?php

namespace App\Services;

use App\Models\MediaFile;
use App\Models\MediaFolder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The single entry point for putting a file into the media library: the
 * Media Library page, the chunked upload endpoint, the Media Picker and the
 * rich-editor all end up here, so the type allowlist, size limits and safety
 * checks exist in exactly one place.
 *
 * Images keep the existing pipeline (raw-byte check -> GD re-encode ->
 * optimise/WebP, see UploadedImageSanitizer and ImageOptimizationService).
 * Documents, archives and video are checked by extension allowlist, detected
 * MIME type and a magic-byte check, and are never executed or re-encoded.
 */
class MediaUploadService
{
    public function __construct(
        private readonly UploadedImageSanitizer $sanitizer,
        private readonly ImageOptimizationService $optimizer,
    ) {}

    /**
     * @param  array<int, string>|null  $allowedKinds  restrict to e.g. ['image'] (null = every kind)
     *
     * @throws InvalidArgumentException with a message that is safe to show an admin
     */
    public function store(
        UploadedFile $file,
        ?int $folderId = null,
        ?string $altText = null,
        ?int $adminId = null,
        ?array $allowedKinds = null,
    ): MediaFile {
        $kind = $this->validate($file, $allowedKinds);

        $disk = (string) config('media.disk', 'public');
        $extension = $this->extensionFor($file);
        $resolvedFolderId = $this->resolveFolderId($folderId, $kind);
        $base = ($resolvedFolderId ? MediaFolder::find($resolvedFolderId)?->storageDirectory() : null)
            ?? trim((string) config('media.directory', 'media'), '/');
        $directory = $base.'/'.now()->format('Y/m');
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        $path = $file->storeAs($directory, Str::random(40).'.'.$extension, $disk);

        if (! is_string($path) || $path === '') {
            throw new InvalidArgumentException('The file could not be saved.');
        }

        $size = null;
        $width = null;
        $height = null;

        if ($kind === 'image') {
            $this->sanitizer->sanitize($disk, $path, $mime);
            $optimized = $this->optimizer->optimize($disk, $path, $mime);
            $path = $optimized['path'];
            $mime = $optimized['mime'];
            $size = $optimized['size'] ?? null;

            $info = @getimagesize(Storage::disk($disk)->path($path));
            if (is_array($info)) {
                [$width, $height] = [(int) $info[0], (int) $info[1]];
            }
        }

        $store = Storage::disk($disk);

        return MediaFile::create([
            'uploaded_by' => $adminId,
            'folder_id' => $resolvedFolderId,
            'file_name' => $this->displayName($file),
            'file_path' => $path,
            'file_url' => $store->url($path),
            'mime_type' => $mime,
            'kind' => $kind,
            'size' => $size ?? ($store->size($path) ?: 0),
            'width' => $width,
            'height' => $height,
            'alt_text' => $altText,
        ]);
    }

    /**
     * Returns the kind (image/document/archive/video) the file qualifies as.
     *
     * @param  array<int, string>|null  $allowedKinds
     *
     * @throws InvalidArgumentException
     */
    public function validate(UploadedFile $file, ?array $allowedKinds = null): string
    {
        if (! $file->isValid()) {
            throw new InvalidArgumentException('The upload did not complete. Please try again.');
        }

        $extension = $this->extensionFor($file);

        if ($extension === '' || in_array($extension, (array) config('media.blocked_extensions', []), true)) {
            throw new InvalidArgumentException('This file type is not allowed.');
        }

        $mime = (string) $file->getMimeType();
        $kind = $this->kindFor($extension, $mime);

        if ($kind === null || ($allowedKinds !== null && ! in_array($kind, $allowedKinds, true))) {
            throw new InvalidArgumentException($allowedKinds === ['image']
                ? 'Only JPEG, PNG, GIF or WebP images are allowed here.'
                : 'This file type is not allowed.');
        }

        $maxKb = (int) config("media.kinds.{$kind}.max_kb", 0);
        if ($maxKb > 0 && $file->getSize() > $maxKb * 1024) {
            throw new InvalidArgumentException(sprintf(
                'This file is too large. A %s can be at most %s.',
                $kind,
                $this->humanKb($maxKb),
            ));
        }

        $this->assertContentMatches($file, $extension, $kind);

        return $kind;
    }

    /** Human limits for the UI, e.g. ['image' => '5 MB', 'document' => '50 MB', ...]. */
    public function limits(): array
    {
        $out = [];
        foreach ((array) config('media.kinds', []) as $kind => $rules) {
            $out[$kind] = $this->humanKb((int) $rules['max_kb']);
        }

        return $out;
    }

    /**
     * What the browser uploader (public/admin-media/media-upload.js) needs:
     * endpoint, CSRF token, piece size, and the per-extension kind and
     * per-kind byte limits for a quick pre-check before anything is sent.
     * The server re-validates everything.
     *
     * @return array<string, mixed>
     */
    public function clientConfig(): array
    {
        $extKinds = [];
        $limitsBytes = [];

        foreach ((array) config('media.kinds', []) as $kind => $rules) {
            $limitsBytes[$kind] = (int) $rules['max_kb'] * 1024;
            foreach ($rules['extensions'] as $extension) {
                $extKinds[$extension] = $kind;
            }
        }
        $extKinds['jpeg'] = 'image';

        return [
            'url' => route('admin.media.upload-chunk'),
            'csrf' => csrf_token(),
            'chunkSize' => (int) config('media.chunk.size_kb', 8192) * 1024,
            'extKinds' => $extKinds,
            'limitsBytes' => $limitsBytes,
            'limitsText' => $this->limits(),
        ];
    }

    /** Extensions the library accepts, for an <input accept> and for hints. */
    public function acceptedExtensions(): array
    {
        return collect((array) config('media.kinds', []))->pluck('extensions')->flatten()->unique()->values()->all();
    }

    private function kindFor(string $extension, string $mime): ?string
    {
        foreach ((array) config('media.kinds', []) as $kind => $rules) {
            if (in_array($extension, $rules['extensions'], true) && in_array($mime, $rules['mimes'], true)) {
                return $kind;
            }
        }

        return null;
    }

    private function assertContentMatches(UploadedFile $file, string $extension, string $kind): void
    {
        $path = $file->getRealPath();
        $head = $path ? (string) @file_get_contents($path, false, null, 0, 16) : '';

        if ($kind === 'image') {
            $this->sanitizer->assertSafe($file);

            // A real, decodable image (the GD re-encode that follows is what removes hidden payloads).
            if (! $path || @getimagesize($path) === false) {
                throw new InvalidArgumentException('This file is not a valid image.');
            }

            return;
        }

        $ok = match ($extension) {
            'pdf' => str_starts_with($head, '%PDF-'),
            'zip', 'docx', 'xlsx' => str_starts_with($head, "PK\x03\x04"),
            'doc', 'xls' => str_starts_with($head, "\xD0\xCF\x11\xE0"),
            'mp4' => substr($head, 4, 4) === 'ftyp',
            default => true, // csv, txt: plain text, nothing to check
        };

        if (! $ok) {
            throw new InvalidArgumentException('The file content does not match its type.');
        }
    }

    private function extensionFor(UploadedFile $file): string
    {
        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        // A name like "photo.php.jpg" would pass an extension check on the last
        // segment alone; refuse any blocked segment anywhere in the name.
        $segments = array_slice(explode('.', strtolower($file->getClientOriginalName())), 1);
        foreach ($segments as $segment) {
            if (in_array($segment, (array) config('media.blocked_extensions', []), true)) {
                return '';
            }
        }

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private function displayName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;

        return Str::limit($name !== '' ? $name : 'file', 250, '');
    }

    private function resolveFolderId(?int $folderId, string $kind): ?int
    {
        if ($folderId !== null && MediaFolder::whereKey($folderId)->exists()) {
            return $folderId;
        }

        $key = match ($kind) {
            'document', 'archive' => 'documents',
            'video' => 'videos',
            default => 'unsorted',
        };

        return MediaFolder::forKey($key)?->id;
    }

    private function humanKb(int $kb): string
    {
        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB' : $kb.' KB';
    }
}
