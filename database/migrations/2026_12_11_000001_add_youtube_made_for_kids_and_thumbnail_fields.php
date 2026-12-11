<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->boolean('youtube_made_for_kids')->default(false)->after('last_error');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('youtube_made_for_kids')->nullable()->after('youtube_tags');
            $table->string('youtube_thumbnail_path')->nullable()->after('youtube_made_for_kids');
            $table->string('youtube_thumbnail_url')->nullable()->after('youtube_thumbnail_path');
        });

        Schema::table('post_channels', function (Blueprint $table) {
            $table->text('warning_message')->nullable()->after('error_code');
        });
    }

    public function down(): void
    {
        Schema::table('post_channels', function (Blueprint $table) {
            $table->dropColumn('warning_message');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn([
                'youtube_made_for_kids',
                'youtube_thumbnail_path',
                'youtube_thumbnail_url',
            ]);
        });

        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropColumn('youtube_made_for_kids');
        });
    }
};
