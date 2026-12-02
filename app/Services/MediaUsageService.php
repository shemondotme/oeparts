<?php

namespace App\Services;

use App\Models\MediaFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Where a media file is used, and whether it may be deleted.
 *
 * Every FK to media_files is nullOnDelete(), so deleting a file that is still
 * in use silently blanks a page's featured image, a brand's logo and so on.
 * This lists every reference from one place; add a row to USAGES when a new
 * module starts pointing at media_files.
 */
class MediaUsageService
{
    /** @var array<int, array{0: string, 1: string, 2: string}> [table, column, label] */
    public const USAGES = [
        ['pages', 'featured_image_id', 'page featured image'],
        ['blog_posts', 'featured_image_id', 'blog post featured image'],
        ['manufacturers', 'logo_id', 'manufacturer logo'],
        ['seo_meta', 'og_image_id', 'SEO share image'],
    ];

    /**
     * References that store the file PATH instead of the media id (the
     * product gallery keeps its own path so storefront and export are unchanged).
     *
     * @var array<int, array{0: string, 1: string, 2: string}> [table, column, label]
     */
    public const PATH_USAGES = [
        ['product_images', 'path', 'product image'],
    ];

    /** @return array<string, int> label => count, only where used */
    public function usages(MediaFile $media): array
    {
        $found = [];

        foreach (self::PATH_USAGES as [$table, $column, $label]) {
            if ($media->file_path && Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $count = DB::table($table)->where($column, $media->file_path)->count();
                if ($count > 0) {
                    $found[$label] = $count;
                }
            }
        }

        foreach (self::USAGES as [$table, $column, $label]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $count = DB::table($table)->where($column, $media->id)->count();
            if ($count > 0) {
                $found[$label] = $count;
            }
        }

        return $found;
    }

    /** Ids (from the given ones) that are used somewhere — for list badges, one query per source. */
    public function usedIds(array $ids): array
    {
        $used = [];

        $paths = MediaFile::whereIn('id', $ids)->whereNotNull('file_path')->pluck('file_path', 'id');
        foreach (self::PATH_USAGES as [$table, $column]) {
            if ($paths->isEmpty() || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $inUse = DB::table($table)->whereIn($column, $paths->values())->pluck($column)->flip();
            foreach ($paths as $id => $path) {
                if ($inUse->has($path)) {
                    $used[(int) $id] = true;
                }
            }
        }

        foreach (self::USAGES as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (DB::table($table)->whereIn($column, $ids)->pluck($column) as $id) {
                $used[(int) $id] = true;
            }
        }

        return array_keys($used);
    }

    /** "2 page featured image(s), 1 manufacturer logo(s)" or null when unused. */
    public function summary(MediaFile $media): ?string
    {
        $usages = $this->usages($media);

        if ($usages === []) {
            return null;
        }

        return collect($usages)->map(fn (int $count, string $label) => "{$count} {$label}(s)")->implode(', ');
    }

    /**
     * Deletes the row and the physical file. Refuses while the file is in use.
     *
     * @throws \RuntimeException with an admin-safe message
     */
    public function delete(MediaFile $media): void
    {
        if ($summary = $this->summary($media)) {
            throw new \RuntimeException("This file is still in use: {$summary}. Remove it from those places first.");
        }

        if ($media->file_path) {
            $disk = Storage::disk((string) config('media.disk', 'public'));
            $disk->delete($media->file_path);

            // Product pictures have generated -thumb / -medium siblings (ProcessProductImage).
            if (str_starts_with($media->file_path, 'product-images/')) {
                $dir = pathinfo($media->file_path, PATHINFO_DIRNAME);
                $name = pathinfo($media->file_path, PATHINFO_FILENAME);
                $ext = pathinfo($media->file_path, PATHINFO_EXTENSION);
                $disk->delete(["{$dir}/{$name}-thumb.{$ext}", "{$dir}/{$name}-medium.{$ext}"]);
            }
        }

        $media->delete();
    }
}
