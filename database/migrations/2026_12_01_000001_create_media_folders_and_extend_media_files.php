<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Media library folders.
 *
 * - media_folders: nested (parent_id) virtual folders. Files are NOT moved on
 *   disk, so URLs never change when a file changes folder.
 * - media_files: gains folder_id, kind, title, width, height, and `caption`
 *   (the model and edit form already used `caption`, but no migration ever
 *   created the column).
 * - Creates the default module folders and sorts existing files into them by
 *   where they are used (brand logo, blog/page featured image, SEO image).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_folders')) {
            Schema::create('media_folders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('name', 120);
                $table->string('system_key', 40)->nullable()->unique();
                $table->unsignedInteger('sort_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->foreign('parent_id')->references('id')->on('media_folders')->restrictOnDelete();
            });
        }

        Schema::table('media_files', function (Blueprint $table) {
            if (! Schema::hasColumn('media_files', 'folder_id')) {
                $table->unsignedBigInteger('folder_id')->nullable()->after('uploaded_by')->index();
                $table->foreign('folder_id')->references('id')->on('media_folders')->nullOnDelete();
            }
            if (! Schema::hasColumn('media_files', 'kind')) {
                $table->string('kind', 20)->nullable()->after('mime_type')->index();
            }
            if (! Schema::hasColumn('media_files', 'title')) {
                $table->string('title', 255)->nullable()->after('file_name');
            }
            if (! Schema::hasColumn('media_files', 'caption')) {
                $table->string('caption', 255)->nullable()->after('alt_text');
            }
            if (! Schema::hasColumn('media_files', 'width')) {
                $table->unsignedInteger('width')->nullable()->after('size');
            }
            if (! Schema::hasColumn('media_files', 'height')) {
                $table->unsignedInteger('height')->nullable()->after('width');
            }
        });

        $this->seedFolders();
        $this->backfillKinds();
        $this->sortExistingFiles();
    }

    public function down(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            if (Schema::hasColumn('media_files', 'folder_id')) {
                $table->dropForeign(['folder_id']);
                $table->dropColumn('folder_id');
            }
            foreach (['kind', 'title', 'width', 'height'] as $column) {
                if (Schema::hasColumn('media_files', $column)) {
                    $table->dropColumn($column);
                }
            }
            // `caption` is deliberately kept: the model and edit form depend on it.
        });

        Schema::dropIfExists('media_folders');
    }

    private function seedFolders(): void
    {
        $now = now();
        $order = 0;

        foreach ((array) config('media.system_folders', []) as $folder) {
            $order += 10;

            if (DB::table('media_folders')->where('system_key', $folder['key'])->exists()) {
                continue;
            }

            DB::table('media_folders')->insert([
                'parent_id' => null,
                'name' => $folder['name'],
                'system_key' => $folder['key'],
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function backfillKinds(): void
    {
        DB::table('media_files')->whereNull('kind')->where('mime_type', 'like', 'image/%')->update(['kind' => 'image']);
        DB::table('media_files')->whereNull('kind')->where('mime_type', 'like', 'video/%')->update(['kind' => 'video']);
        DB::table('media_files')->whereNull('kind')->where('mime_type', 'like', 'audio/%')->update(['kind' => 'audio']);
        DB::table('media_files')->whereNull('kind')->where('mime_type', 'application/zip')->update(['kind' => 'archive']);
        DB::table('media_files')->whereNull('kind')->update(['kind' => 'document']);
    }

    private function sortExistingFiles(): void
    {
        $folderId = fn (string $key): ?int => DB::table('media_folders')->where('system_key', $key)->value('id');

        // [table, column, folder key] — where a media file is referenced from.
        $usages = [
            ['manufacturers', 'logo_id', 'brands'],
            ['blog_posts', 'featured_image_id', 'blog'],
            ['pages', 'featured_image_id', 'pages'],
            ['seo_meta', 'og_image_id', 'seo'],
        ];

        foreach ($usages as [$table, $column, $key]) {
            $target = $folderId($key);

            if ($target === null || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table('media_files')
                ->whereNull('folder_id')
                ->whereIn('id', DB::table($table)->whereNotNull($column)->select($column))
                ->update(['folder_id' => $target]);
        }

        if ($unsorted = $folderId('unsorted')) {
            DB::table('media_files')->whereNull('folder_id')->update(['folder_id' => $unsorted]);
        }
    }
};
