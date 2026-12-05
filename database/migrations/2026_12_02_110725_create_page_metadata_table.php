<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_metadata', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 200)->unique();
            $table->string('title', 150)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('keywords', 255)->nullable();
            $table->string('og_title', 150)->nullable();
            $table->string('og_description', 255)->nullable();
            $table->string('og_image')->nullable();
            $table->string('canonical', 500)->nullable();
            $table->boolean('allow_index')->default(true);
            $table->boolean('allow_follow')->default(true);
            $table->boolean('sitemap')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_metadata');
    }
};
