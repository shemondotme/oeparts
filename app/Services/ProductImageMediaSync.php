<?php

namespace App\Services;

use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Models\ProductImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Makes product pictures visible in the Media Library (Products folder)
 * WITHOUT touching them: the file keeps its product-images/ path, its
 * thumbnail/medium siblings and its product_images row. The library only gets a
 * media_files row pointing at the same path, matched by file_path, so there is
 * no new column and the export/import package is unchanged.
 */
class ProductImageMediaSync
{
    private const DIRECTORY = 'product-images';

    /** Registers the picture in the library; returns null when there is nothing to register. */
    public function sync(ProductImage $image): ?MediaFile
    {
        $path = (string) $image->path;
        $disk = Storage::disk((string) config('media.disk', 'public'));

        if ($path === '' || ! $disk->exists($path)) {
            return null; // fixtures and rows whose file is gone: nothing to show
        }

        $existing = MediaFile::where('file_path', $path)->first();
        if ($existing) {
            return $existing;
        }

        $mime = (string) ($disk->mimeType($path) ?: '');
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        $width = $height = null;
        $info = @getimagesize($disk->path($path));
        if (is_array($info)) {
            [$width, $height] = [(int) $info[0], (int) $info[1]];
        }

        $product = $image->product;
        $oem = (string) ($product?->oem_number ?? '');
        $alt = $image->alt_text;
        $alt = is_array($alt) ? (string) ($alt['en'] ?? collect($alt)->filter()->first() ?? '') : (string) $alt;

        return MediaFile::create([
            'uploaded_by' => null,
            'folder_id' => MediaFolder::forKey('products')?->id,
            'file_name' => basename($path),
            'title' => $oem !== '' ? $oem : null,
            'file_path' => $path,
            'file_url' => $disk->url($path),
            'mime_type' => $mime,
            'kind' => 'image',
            'size' => (int) ($disk->size($path) ?: 0),
            'width' => $width,
            'height' => $height,
            'alt_text' => $alt !== '' ? $alt : null,
        ]);
    }

    /**
     * Product pictures must live under product-images/ (the catalog export and the
     * product_pictures logical reference look only there). A library file from any
     * other folder is therefore copied in when it is attached to a product; the
     * original stays where it is. Returns the path to store on the product image.
     */
    public function adopt(?string $path): ?string
    {
        if ($path === null || $path === '' || str_starts_with($path, self::DIRECTORY.'/')) {
            return $path;
        }

        $disk = Storage::disk((string) config('media.disk', 'public'));

        if (! $disk->exists($path)) {
            return $path;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';
        $target = self::DIRECTORY.'/'.now()->format('Y/m').'/'.Str::random(40).'.'.$extension;

        return $disk->copy($path, $target) ? $target : $path;
    }
}
