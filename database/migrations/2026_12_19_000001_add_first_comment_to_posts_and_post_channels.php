<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->text('first_comment')->nullable()->after('content');
        });

        Schema::table('post_channels', function (Blueprint $table) {
            $table->string('first_comment_id')->nullable()->after('warning_message');
            $table->text('first_comment_error')->nullable()->after('first_comment_id');
        });
    }

    public function down(): void
    {
        Schema::table('post_channels', function (Blueprint $table) {
            $table->dropColumn(['first_comment_id', 'first_comment_error']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('first_comment');
        });
    }
};
