<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_profiles', function (Blueprint $table): void {
            $table->id();
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });

        DB::table('website_profiles')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('website_profiles');
    }
};
