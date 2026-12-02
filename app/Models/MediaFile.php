<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MediaFile extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = [
        'uploaded_by', 'folder_id', 'file_name', 'title', 'file_path',
        'file_url', 'mime_type', 'kind', 'size', 'width', 'height',
        'alt_text', 'caption',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'uploaded_by');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'folder_id');
    }

    /** image | video | audio | document | archive, from the detected MIME type. */
    public static function kindForMime(?string $mime): string
    {
        $mime = (string) $mime;

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            in_array($mime, ['application/zip', 'application/x-zip-compressed'], true) => 'archive',
            default => 'document',
        };
    }

    public function isImage(): bool
    {
        return $this->kind === 'image' || str_starts_with((string) $this->mime_type, 'image/');
    }

    /**
     * file_url is stored as a full absolute URL at upload time
     * (MediaPickerController: Storage::url($path)), which bakes in whatever
     * host/scheme was live THEN. It never gets recomputed, so it silently
     * goes stale on every environment move — confirmed live: this app's
     * media rows still carried http://oeparts.test/... (a pre-Docker
     * hostname) after moving to http://localhost, breaking every
     * manufacturer logo <img src>. Overriding the accessor to always
     * recompute from file_path (which IS portable — just a relative disk
     * path) fixes every existing row immediately, with no data migration,
     * and makes the next environment/domain move (production) immune to
     * this same bug. The stored file_url column is now write-only legacy
     * data; a later migration can drop it (expand/migrate/contract)
     * once nothing else reads it directly.
     */
    public function getFileUrlAttribute(): ?string
    {
        return $this->file_path ? Storage::disk('public')->url($this->file_path) : null;
    }
}
