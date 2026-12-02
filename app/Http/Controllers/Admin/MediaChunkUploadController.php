<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\MediaUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Chunked upload for the Media Library: a big file (a 500 MB video) is sent as
 * 8 MB pieces, one request each, so no single request hits the PHP/nginx
 * execution or Livewire upload limits and a dropped connection only costs one
 * piece. Pieces are kept on the private disk under the admin's own folder and
 * assembled on the last piece, then handed to MediaUploadService — the same
 * checks as every other upload.
 */
class MediaChunkUploadController extends Controller
{
    public function store(Request $request, MediaUploadService $uploads): JsonResponse
    {
        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        if (! $admin || ! ($admin->hasRole('super_admin') || $admin->can('upload media'))) {
            return response()->json(['success' => false, 'errors' => ['file' => ['You may not upload media.']]], 403);
        }

        $chunkKb = (int) config('media.chunk.size_kb', 8192);
        $maxKb = max(array_map(fn ($k) => (int) $k['max_kb'], (array) config('media.kinds')));
        $maxChunks = (int) ceil($maxKb / $chunkKb) + 1;

        $validator = Validator::make($request->all(), [
            'upload_id' => ['required', 'regex:/^[a-f0-9\-]{20,64}$/'],
            'index' => 'required|integer|min:0|max:'.$maxChunks,
            'total' => 'required|integer|min:1|max:'.$maxChunks,
            'filename' => 'required|string|max:255',
            'folder_id' => 'nullable|integer|exists:media_folders,id',
            'chunk' => 'required|file|max:'.($chunkKb + 512),
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $index = (int) $request->input('index');
        $total = (int) $request->input('total');

        if ($index >= $total) {
            return response()->json(['success' => false, 'errors' => ['file' => ['Invalid upload piece.']]], 422);
        }

        // Directory name is scoped to the admin, so one admin can never read or
        // finish another's upload by guessing an id.
        $private = Storage::disk('local');
        $dir = trim((string) config('media.chunk.directory', 'media-chunks'), '/').'/'.$admin->id.'/'.$request->input('upload_id');

        $this->purgeStale($private);

        $private->putFileAs($dir, $request->file('chunk'), sprintf('%05d.part', $index));

        $received = count($private->files($dir));
        if ($received < $total) {
            return response()->json(['success' => true, 'complete' => false, 'received' => $received, 'total' => $total]);
        }

        return $this->finish($private, $dir, $total, $request, $uploads, $admin, $maxKb);
    }

    private function finish(
        $private,
        string $dir,
        int $total,
        Request $request,
        MediaUploadService $uploads,
        Admin $admin,
        int $maxKb,
    ): JsonResponse {
        $assembled = tempnam(sys_get_temp_dir(), 'media-asm-');
        $out = fopen($assembled, 'wb');
        $bytes = 0;

        try {
            for ($i = 0; $i < $total; $i++) {
                $part = $dir.'/'.sprintf('%05d.part', $i);

                if (! $private->exists($part)) {
                    return response()->json(['success' => false, 'errors' => ['file' => ["Piece {$i} is missing, please retry."]]], 422);
                }

                $in = fopen($private->path($part), 'rb');
                $bytes += (int) stream_copy_to_stream($in, $out);
                fclose($in);

                // Stop early instead of assembling an enormous file.
                if ($bytes > $maxKb * 1024) {
                    return response()->json(['success' => false, 'errors' => ['file' => ['This file is too large.']]], 422);
                }
            }
            fclose($out);
            $out = null;

            // test=true: the file was not uploaded in this request, so PHP's own
            // is_uploaded_file() check would reject it; MediaUploadService still
            // validates type, size and content.
            $file = new UploadedFile($assembled, (string) $request->input('filename'), null, null, true);

            try {
                $media = $uploads->store(
                    $file,
                    $request->filled('folder_id') ? (int) $request->input('folder_id') : null,
                    null,
                    $admin->id,
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json(['success' => false, 'errors' => ['file' => [$e->getMessage()]]], 422);
            }

            return response()->json(['success' => true, 'complete' => true, 'file' => $media->toArray()]);
        } finally {
            if (is_resource($out)) {
                fclose($out);
            }
            @unlink($assembled);
            $private->deleteDirectory($dir);
        }
    }

    /** Remove abandoned uploads (older than the TTL) so pieces never pile up. */
    private function purgeStale($private): void
    {
        $root = trim((string) config('media.chunk.directory', 'media-chunks'), '/');
        $cutoff = now()->subHours((int) config('media.chunk.ttl_hours', 24))->getTimestamp();

        foreach ($private->directories($root) as $adminDir) {
            foreach ($private->directories($adminDir) as $uploadDir) {
                $files = $private->files($uploadDir);
                $newest = $files === [] ? 0 : max(array_map(fn ($f) => $private->lastModified($f), $files));

                if ($newest < $cutoff) {
                    $private->deleteDirectory($uploadDir);
                }
            }
        }
    }
}
