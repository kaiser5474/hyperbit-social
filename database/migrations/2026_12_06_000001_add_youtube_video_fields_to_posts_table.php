<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('video_path')->nullable()->after('media_url');
            $table->string('video_type')->nullable()->after('video_path');
            $table->string('video_url')->nullable()->after('video_type');
            $table->string('youtube_title', 100)->nullable()->after('video_url');
            $table->string('youtube_privacy')->default('public')->after('youtube_title');
            $table->json('youtube_tags')->nullable()->after('youtube_privacy');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn([
                'video_path',
                'video_type',
                'video_url',
                'youtube_title',
                'youtube_privacy',
                'youtube_tags',
            ]);
        });
    }
};
