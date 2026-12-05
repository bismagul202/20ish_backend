<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->string('mobile_image_path')->nullable();
            $table->text('description')->nullable();
            $table->string('button_label', 100)->nullable();
        });
        Schema::table('categories', function (Blueprint $table): void {
            $table->string('banner_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('banners', fn (Blueprint $table) => $table->dropColumn(['mobile_image_path', 'description', 'button_label']));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('banner_path'));
    }
};
