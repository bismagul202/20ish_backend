<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_layouts', function (Blueprint $table): void {
            $table->id();
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        DB::table('homepage_layouts')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_layouts');
    }
};
