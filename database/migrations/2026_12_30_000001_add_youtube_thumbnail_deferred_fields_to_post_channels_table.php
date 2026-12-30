<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_channels', function (Blueprint $table) {
            // Deferred custom-thumbnail application: thumbnails.set must wait
            // until YouTube finishes processing the video (Shorts silently
            // ignore it otherwise). null = no thumbnail, pending, applied, failed.
            $table->string('youtube_thumbnail_status')->nullable()->after('warning_message');
            $table->unsignedInteger('youtube_thumbnail_attempts')->default(0)->after('youtube_thumbnail_status');
            $table->timestamp('youtube_thumbnail_pending_since')->nullable()->after('youtube_thumbnail_attempts');
            $table->timestamp('youtube_thumbnail_applied_at')->nullable()->after('youtube_thumbnail_pending_since');
            $table->index('youtube_thumbnail_status');
        });
    }

    public function down(): void
    {
        Schema::table('post_channels', function (Blueprint $table) {
            $table->dropIndex(['youtube_thumbnail_status']);
            $table->dropColumn([
                'youtube_thumbnail_status',
                'youtube_thumbnail_attempts',
                'youtube_thumbnail_pending_since',
                'youtube_thumbnail_applied_at',
            ]);
        });
    }
};
