<?php

namespace App\Console\Commands;

use App\Models\MediaFile;
use App\Models\ProductImage;
use App\Services\ProductImageMediaSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One-off (and safe to repeat) backfill: shows every existing product picture in
 * Media Library > Products. Only adds media_files rows; no file is moved, copied
 * or changed and product_images is not touched.
 */
class SyncProductImagesToMedia extends Command
{
    protected $signature = 'media:sync-product-images {--dry-run : Count what would be added, change nothing}';

    protected $description = 'Show existing product pictures in the Media Library (Products folder) without moving any file';

    public function handle(ProductImageMediaSync $sync): int
    {
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk((string) config('media.disk', 'public'));
        $known = MediaFile::query()->pluck('file_path')->flip();

        $added = $already = $missing = 0;

        ProductImage::query()->with('product:id,oem_number')->chunkById(200, function ($images) use ($sync, $dry, $disk, $known, &$added, &$already, &$missing): void {
            foreach ($images as $image) {
                if ($known->has($image->path)) {
                    $already++;

                    continue;
                }

                if (! $disk->exists((string) $image->path)) {
                    $missing++;

                    continue;
                }

                if (! $dry) {
                    $sync->sync($image);
                }
                $added++;
            }
        });

        $this->info(($dry ? '[dry run] ' : '')."Added: {$added}, already in library: {$already}, file missing on disk: {$missing}.");

        return self::SUCCESS;
    }
}
