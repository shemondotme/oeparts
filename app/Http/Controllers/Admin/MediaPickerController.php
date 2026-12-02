<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Models\MediaFolder;
use App\Services\MediaUploadService;
use App\Services\MediaUsageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MediaPickerController extends Controller
{
    /**
     * Upload into the media library. Defaults to images only (the CMS section
     * builder and featured-image pickers expect an image); a caller that can
     * take other files passes kinds[]=document etc. All checks live in
     * MediaUploadService, shared with the Media Library page.
     */
    public function upload(Request $request, MediaUploadService $uploads): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|file',
            'alt_text' => 'nullable|string|max:255',
            'folder_id' => 'nullable|integer|exists:media_folders,id',
            'kinds' => 'nullable|array',
            'kinds.*' => 'string|in:'.implode(',', array_keys((array) config('media.kinds'))),
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        try {
            $media = $uploads->store(
                $request->file('file'),
                $request->filled('folder_id') ? (int) $request->input('folder_id') : null,
                $request->input('alt_text'),
                Auth::guard('admin')->id(),
                $request->input('kinds', ['image']),
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'errors' => ['file' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'success' => true,
            'file' => $media->toArray(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = MediaFile::query();

        if ($request->filled('folder_id')) {
            $query->where('folder_id', (int) $request->input('folder_id'));
        }

        if ($request->filled('kind')) {
            $query->where('kind', (string) $request->input('kind'));
        }

        if ($search = $request->input('search')) {
            $search = Str::limit($search, 100);
            $search = str_replace(['%', '_'], ['\%', '\_'], $search);
            $query->where(function ($q) use ($search) {
                $q->where('file_name', 'like', "%{$search}%")
                    ->orWhere('alt_text', 'like', "%{$search}%");
            });
        }

        $files = $query->orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $files->toArray(),
            'total' => $files->count(),
        ]);
    }

    /**
     * Data for the Media Picker modal (form fields): the folder tree, the
     * breadcrumb of the open folder and one page of files. Inside a folder it
     * lists that folder's own files; a search looks through it and its
     * subfolders; with no folder open it lists everything.
     */
    public function browse(Request $request): JsonResponse
    {
        $kinds = array_values(array_intersect((array) $request->input('kinds', []), array_keys((array) config('media.kinds'))));
        $current = $request->filled('folder') ? MediaFolder::find((int) $request->input('folder')) : null;
        $term = trim((string) $request->input('q', ''));
        $perPage = 36;

        $query = MediaFile::query()->orderByDesc('created_at')->orderByDesc('id');

        if ($kinds !== []) {
            $query->whereIn('kind', $kinds);
        }

        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], Str::limit($term, 100, '')).'%';
            $query->where(fn ($q) => $q->where('file_name', 'like', $like)
                ->orWhere('title', 'like', $like)
                ->orWhere('alt_text', 'like', $like));

            if ($current) {
                $query->whereIn('folder_id', $current->descendantIds());
            }
        } elseif ($current) {
            $query->where('folder_id', $current->id);
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        return response()->json([
            'success' => true,
            'folders' => MediaFolder::flatTree(),
            'folder' => $current ? ['id' => $current->id, 'name' => $current->name] : null,
            'crumbs' => $current ? array_map(fn ($f) => ['id' => $f->id, 'name' => $f->name], $current->ancestry()) : [],
            'files' => $query->forPage($page, $perPage)->get()->map(fn (MediaFile $m) => [
                'id' => $m->id,
                'name' => $m->title ?: $m->file_name,
                'url' => $m->file_url,
                'path' => $m->file_path,
                'kind' => $m->kind,
                'mime' => $m->mime_type,
                'size' => (int) $m->size,
                'alt' => $m->alt_text,
                'width' => $m->width,
                'height' => $m->height,
            ])->values(),
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
        ]);
    }

    public function destroy(MediaFile $media): JsonResponse
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin || $admin->cannot('delete media files')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        // Every FK referencing media_files.id is nullOnDelete(), so deleting a
        // file that is still used blanks a featured image / logo / OG image
        // without warning. MediaUsageService lists every place that uses it.
        try {
            app(MediaUsageService::class)->delete($media);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }
}
