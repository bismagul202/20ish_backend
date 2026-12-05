<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_details', function (Blueprint $table): void {
            $table->char('sha256', 64)->nullable()->unique();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
        });

        Schema::create('media_sources', function (Blueprint $table): void {
            $table->char('source_key', 64)->primary();
            $table->text('source');
            $table->string('asset_path', 150);
            $table->foreign('asset_path')->references('path')->on('media_details')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_sources');
        Schema::table('media_details', function (Blueprint $table): void {
            $table->dropUnique(['sha256']);
            $table->dropColumn(['sha256', 'mime_type', 'bytes', 'width', 'height']);
        });
    }
};
