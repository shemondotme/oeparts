<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A virtual (database-only) folder in the media library. Files keep their
 * physical media/YYYY/MM path, so moving a file between folders never changes
 * its public URL.
 */
class MediaFolder extends Model
{
    protected $fillable = ['parent_id', 'name', 'system_key', 'sort_order', 'created_by'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function files(): HasMany
    {
        return $this->hasMany(MediaFile::class, 'folder_id');
    }

    /** Folder a module should open/upload into by default (survives renames). */
    public static function forKey(string $key): ?self
    {
        return static::where('system_key', $key)->first();
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /**
     * Every folder as parent_id => [folders], loaded once. Folder counts are
     * small (tens to a few hundred), so one query beats a recursive CTE and
     * works on SQLite, MySQL and MariaDB alike.
     *
     * @return Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, self>>
     */
    public static function childrenIndex(): Collection
    {
        return self::query()
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->groupBy(fn (self $folder) => $folder->parent_id ?? 0);
    }

    /**
     * Every folder in tree order (parents before their children), each with
     * its depth — for folder pickers and "move to" lists.
     *
     * @return array<int, array{id: int, name: string, depth: int, parent_id: int|null, system: bool}>
     */
    public static function flatTree(): array
    {
        $index = static::childrenIndex();
        $out = [];

        $walk = function (int $parent, int $depth) use (&$walk, &$out, $index): void {
            foreach ($index->get($parent, []) as $folder) {
                $out[] = [
                    'id' => $folder->id,
                    'name' => $folder->name,
                    'depth' => $depth,
                    'parent_id' => $folder->parent_id,
                    'system' => $folder->isSystem(),
                ];
                $walk($folder->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /**
     * Ids of this folder and every folder below it.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $index = static::childrenIndex();
        $ids = [];
        $stack = [$this->id];

        while ($stack !== []) {
            $id = array_pop($stack);
            $ids[] = $id;

            foreach ($index->get($id, []) as $child) {
                $stack[] = $child->id;
            }
        }

        return $ids;
    }

    /**
     * Root-to-self chain, for breadcrumbs.
     *
     * @return array<int, self>
     */
    public function ancestry(): array
    {
        $byId = static::query()->get()->keyBy('id');
        $chain = [];
        $current = $this;
        $guard = 0;

        while ($current !== null && $guard++ < 50) {
            array_unshift($chain, $current);
            $current = $current->parent_id ? $byId->get($current->parent_id) : null;
        }

        return $chain;
    }

    /**
     * Disk directory for files uploaded into this folder when a system folder
     * above it (or it) pins one in config/media.php, else null (= media/YYYY/MM).
     */
    public function storageDirectory(): ?string
    {
        $configured = collect((array) config('media.system_folders', []))
            ->filter(fn (array $folder) => ! empty($folder['directory']))
            ->pluck('directory', 'key');

        if ($configured->isEmpty()) {
            return null;
        }

        foreach (array_reverse($this->ancestry()) as $folder) {
            if ($folder->system_key !== null && $configured->has($folder->system_key)) {
                return trim((string) $configured->get($folder->system_key), '/');
            }
        }

        return null;
    }

    /** 1 for a top-level folder. */
    public function depth(): int
    {
        return count($this->ancestry());
    }
}
