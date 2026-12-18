<?php

namespace App\Filament\Pages\Content;

use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaUploadService;
use App\Services\MediaUsageService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * The Media Library: one place for every file of every module, organised in
 * nested folders (virtual — a file's URL never changes when it is moved),
 * with search, type filter, bulk move/delete, a detail drawer showing where a
 * file is used, and drag-and-drop (chunked) upload.
 *
 * Uploads go straight from the browser to MediaChunkUploadController (so a
 * 500 MB video never passes through Livewire); everything else is a Livewire
 * action on this page.
 */
class MediaLibrary extends Page
{
    protected static ?string $slug = 'content/media-library';

    protected static ?string $title = 'Media Library';

    protected string $view = 'filament.pages.content.media-library';

    public const PER_PAGE = 48;

    /** null = every file, whatever its folder. */
    #[Url(as: 'folder')]
    public ?int $folderId = null;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'type')]
    public string $kind = '';

    #[Url(as: 'sort')]
    public string $sort = 'newest';

    public string $viewMode = 'grid';

    public int $pageNumber = 1;

    /** @var array<int, int> */
    public array $selected = [];

    public ?int $detailId = null;

    /** @var array{file_name: string, title: string, alt_text: string, caption: string} */
    public array $detail = ['file_name' => '', 'title' => '', 'alt_text' => '', 'caption' => ''];

    // ── navigation ──────────────────────────────────────────────────────

    public static function getNavigationGroup(): ?string
    {
        return 'Content';
    }

    public static function getNavigationSort(): ?int
    {
        return 60;
    }

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-photo';
    }

    public static function getNavigationLabel(): string
    {
        return 'Media Library';
    }

    public function getSubheading(): ?string
    {
        return 'Images, documents and videos for every module, in folders.';
    }

    public static function canAccess(): bool
    {
        return self::may('view media');
    }

    private static function may(string $permission): bool
    {
        /** @var Admin|null $admin */
        $admin = auth('admin')->user();

        return $admin !== null && ($admin->hasRole('super_admin') || $admin->can($permission));
    }

    public function canUpload(): bool
    {
        return self::may('upload media');
    }

    public function canDelete(): bool
    {
        return self::may('delete media');
    }

    // ── state changes from the UI ───────────────────────────────────────

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'kind', 'sort', 'folderId'], true)) {
            $this->pageNumber = 1;
            $this->selected = [];
        }
    }

    public function openFolder(?int $id): void
    {
        $this->folderId = ($id !== null && MediaFolder::whereKey($id)->exists()) ? $id : null;
        $this->pageNumber = 1;
        $this->selected = [];
        $this->closeDetail();
    }

    public function goToPage(int $page): void
    {
        $this->pageNumber = max(1, $page);
    }

    public function toggleSelect(int $id): void
    {
        $this->selected = in_array($id, $this->selected, true)
            ? array_values(array_diff($this->selected, [$id]))
            : [...$this->selected, $id];
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function openDetail(int $id): void
    {
        $media = MediaFile::find($id);
        if (! $media) {
            return;
        }

        $this->detailId = $media->id;
        $this->detail = [
            'file_name' => (string) $media->file_name,
            'title' => (string) $media->title,
            'alt_text' => (string) $media->alt_text,
            'caption' => (string) $media->caption,
        ];
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function saveDetail(): void
    {
        if (! $this->guard('upload media') || ! $this->detailId) {
            return;
        }

        $this->validate([
            'detail.file_name' => ['required', 'string', 'max:250'],
            'detail.title' => ['nullable', 'string', 'max:255'],
            'detail.alt_text' => ['nullable', 'string', 'max:255'],
            'detail.caption' => ['nullable', 'string', 'max:255'],
        ]);

        MediaFile::whereKey($this->detailId)->update([
            'file_name' => $this->detail['file_name'],
            'title' => $this->detail['title'] ?: null,
            'alt_text' => $this->detail['alt_text'] ?: null,
            'caption' => $this->detail['caption'] ?: null,
        ]);

        $this->ok('Saved');
    }

    // ── files ───────────────────────────────────────────────────────────

    /** @param  array<int, int|string>  $ids */
    public function moveFiles(array $ids, ?int $folderId): void
    {
        if (! $this->guard('upload media')) {
            return;
        }

        if ($folderId !== null && ! MediaFolder::whereKey($folderId)->exists()) {
            $this->fail('That folder no longer exists.');

            return;
        }

        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return;
        }

        $moved = MediaFile::whereIn('id', $ids)->update(['folder_id' => $folderId]);
        $this->selected = [];

        $this->ok($moved === 1 ? '1 file moved' : "{$moved} files moved");
    }

    /** @param  array<int, int|string>  $ids */
    public function deleteFiles(array $ids): void
    {
        if (! $this->guard('delete media')) {
            return;
        }

        $usage = app(MediaUsageService::class);
        $deleted = 0;
        $blocked = [];

        foreach (MediaFile::whereIn('id', array_map('intval', $ids))->get() as $media) {
            try {
                $usage->delete($media);
                $deleted++;
            } catch (\RuntimeException $e) {
                $blocked[] = $media->file_name.' ('.$usage->summary($media).')';
            }
        }

        $this->selected = [];
        if ($this->detailId && ! MediaFile::whereKey($this->detailId)->exists()) {
            $this->closeDetail();
        }

        if ($deleted > 0) {
            $this->ok($deleted === 1 ? '1 file deleted' : "{$deleted} files deleted");
        }
        if ($blocked !== []) {
            $this->fail('Still in use, not deleted: '.implode('; ', array_slice($blocked, 0, 5)));
        }
    }

    // ── folders ─────────────────────────────────────────────────────────

    public function createFolder(string $name, ?int $parentId = null): void
    {
        if (! $this->guard('upload media')) {
            return;
        }

        $name = $this->cleanName($name);
        if ($name === null) {
            return;
        }

        if ($parentId !== null) {
            $parent = MediaFolder::find($parentId);
            if (! $parent) {
                $this->fail('The parent folder no longer exists.');

                return;
            }
            if ($parent->depth() >= (int) config('media.max_folder_depth', 6)) {
                $this->fail('Folders can be nested at most '.config('media.max_folder_depth', 6).' levels deep.');

                return;
            }
        }

        if ($this->siblingExists($parentId, $name)) {
            $this->fail('A folder with that name already exists here.');

            return;
        }

        $folder = MediaFolder::create([
            'parent_id' => $parentId,
            'name' => $name,
            'sort_order' => ((int) MediaFolder::where('parent_id', $parentId)->max('sort_order')) + 10,
            'created_by' => auth('admin')->id(),
        ]);

        $this->openFolder($folder->id);
        $this->ok('Folder created');
    }

    public function renameFolder(int $id, string $name): void
    {
        if (! $this->guard('upload media')) {
            return;
        }

        $folder = MediaFolder::find($id);
        $name = $this->cleanName($name);
        if (! $folder || $name === null) {
            return;
        }

        if ($this->siblingExists($folder->parent_id, $name, $folder->id)) {
            $this->fail('A folder with that name already exists here.');

            return;
        }

        $folder->update(['name' => $name]);
        $this->ok('Folder renamed');
    }

    public function moveFolder(int $id, ?int $parentId): void
    {
        if (! $this->guard('upload media')) {
            return;
        }

        $folder = MediaFolder::find($id);
        if (! $folder) {
            return;
        }

        if ($folder->isSystem()) {
            $this->fail('Built-in folders cannot be moved.');

            return;
        }

        if ($parentId !== null) {
            $target = MediaFolder::find($parentId);
            if (! $target) {
                $this->fail('The target folder no longer exists.');

                return;
            }
            if (in_array($parentId, $folder->descendantIds(), true)) {
                $this->fail('A folder cannot be moved into itself or one of its own subfolders.');

                return;
            }
            // Depth of the deepest descendant below $folder, plus the target's own depth.
            $subtreeDepth = $this->subtreeDepth($folder);
            if ($target->depth() + $subtreeDepth > (int) config('media.max_folder_depth', 6)) {
                $this->fail('That would nest folders deeper than '.config('media.max_folder_depth', 6).' levels.');

                return;
            }
        }

        if ($this->siblingExists($parentId, $folder->name, $folder->id)) {
            $this->fail('The target already has a folder with that name.');

            return;
        }

        $folder->update(['parent_id' => $parentId]);
        $this->ok('Folder moved');
    }

    public function deleteFolder(int $id): void
    {
        if (! $this->guard('delete media')) {
            return;
        }

        $folder = MediaFolder::find($id);
        if (! $folder) {
            return;
        }

        if ($folder->isSystem()) {
            $this->fail('Built-in folders cannot be deleted.');

            return;
        }

        if ($folder->children()->exists() || $folder->files()->exists()) {
            $this->fail('Only an empty folder can be deleted. Move or delete its contents first.');

            return;
        }

        $parent = $folder->parent_id;
        $folder->delete();

        if ($this->folderId === $id) {
            $this->openFolder($parent);
        }
        $this->ok('Folder deleted');
    }

    // ── data for the view ───────────────────────────────────────────────

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $index = MediaFolder::childrenIndex();
        $counts = MediaFile::query()
            ->select('folder_id', DB::raw('count(*) as c'))
            ->groupBy('folder_id')
            ->pluck('c', 'folder_id');

        $tree = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$tree, $index, $counts): int {
            $sum = 0;
            foreach ($index->get($parent, []) as $folder) {
                $position = count($tree);
                $tree[] = ['id' => $folder->id, 'name' => $folder->name, 'depth' => $depth, 'system' => $folder->isSystem(), 'parent_id' => $folder->parent_id, 'count' => 0];
                $own = (int) ($counts[$folder->id] ?? 0);
                $below = $walk($folder->id, $depth + 1);
                $tree[$position]['count'] = $own + $below;
                $sum += $own + $below;
            }

            return $sum;
        };
        $walk(0, 0);

        $current = $this->folderId ? MediaFolder::find($this->folderId) : null;
        $perPage = self::PER_PAGE;
        $query = $this->filesQuery($current);
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $this->pageNumber), $lastPage);

        $files = $query->forPage($page, $perPage)->get();
        $usedIds = app(MediaUsageService::class)->usedIds($files->pluck('id')->all());

        $detailMedia = $this->detailId ? MediaFile::with('folder')->find($this->detailId) : null;

        return [
            'tree' => $tree,
            'allCount' => (int) $counts->sum(),
            'current' => $current,
            'breadcrumb' => $current ? $current->ancestry() : [],
            'subfolders' => $current ? $index->get($current->id, collect()) : collect(),
            'files' => $files,
            'usedIds' => $usedIds,
            'total' => $total,
            'page' => $page,
            'lastPage' => $lastPage,
            'detailMedia' => $detailMedia,
            'detailUsage' => $detailMedia ? app(MediaUsageService::class)->usages($detailMedia) : [],
            'limits' => app(MediaUploadService::class)->limits(),
            'accept' => '.'.implode(',.', app(MediaUploadService::class)->acceptedExtensions()),
            'chunkSize' => (int) config('media.chunk.size_kb', 8192) * 1024,
            'canUpload' => $this->canUpload(),
            'canDelete' => $this->canDelete(),
        ];
    }

    private function filesQuery(?MediaFolder $current)
    {
        $query = MediaFile::query()->with('folder');
        $term = trim($this->search);

        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($term, 0, 100)).'%';
            $query->where(fn ($q) => $q
                ->where('file_name', 'like', $like)
                ->orWhere('title', 'like', $like)
                ->orWhere('alt_text', 'like', $like));

            // A search inside a folder looks through its subfolders too.
            if ($current) {
                $query->whereIn('folder_id', $current->descendantIds());
            }
        } elseif ($current) {
            $query->where('folder_id', $current->id);
        }

        if (in_array($this->kind, ['image', 'video', 'document', 'archive'], true)) {
            $query->where('kind', $this->kind);
        }

        return match ($this->sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'name' => $query->orderBy('file_name')->orderBy('id'),
            'size' => $query->orderByDesc('size')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    // ── helpers ─────────────────────────────────────────────────────────

    private function subtreeDepth(MediaFolder $folder): int
    {
        $index = MediaFolder::childrenIndex();
        $deepest = 1;
        $stack = [[$folder->id, 1]];

        while ($stack !== []) {
            [$id, $depth] = array_pop($stack);
            $deepest = max($deepest, $depth);
            foreach ($index->get($id, []) as $child) {
                $stack[] = [$child->id, $depth + 1];
            }
        }

        return $deepest;
    }

    private function siblingExists(?int $parentId, string $name, ?int $ignoreId = null): bool
    {
        return MediaFolder::query()
            ->where('parent_id', $parentId)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get(['name'])
            ->contains(fn ($f) => mb_strtolower($f->name) === mb_strtolower($name));
    }

    private function cleanName(string $name): ?string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $name) ?? '');
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        if ($name === '' || mb_strlen($name) > 120) {
            $this->fail('Give the folder a name of 1 to 120 characters.');

            return null;
        }

        return $name;
    }

    private function guard(string $permission): bool
    {
        if (self::may($permission)) {
            return true;
        }

        $this->fail('You do not have permission to do that.');

        return false;
    }

    private function ok(string $title): void
    {
        Notification::make()->title($title)->success()->send();
    }

    private function fail(string $message): void
    {
        Notification::make()->title($message)->danger()->send();
    }
}
