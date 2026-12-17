<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * media_files.uploaded_by was NOT NULL with ON DELETE CASCADE, so
 *  - files registered by the system (product pictures shown in the library)
 *    had no admin to point at, and
 *  - deleting an admin account silently deleted every media row it uploaded
 *    (the files stayed on disk, but pages/brands lost their image link).
 * It is now nullable with ON DELETE SET NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('media_files', 'uploaded_by')) {
            return;
        }

        Schema::table('media_files', function (Blueprint $table) {
            $table->dropForeign(['uploaded_by']);
        });

        Schema::table('media_files', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->nullable()->change();
            $table->foreign('uploaded_by')->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Not reverted: rows without an uploader would violate the old NOT NULL rule.
    }
};
