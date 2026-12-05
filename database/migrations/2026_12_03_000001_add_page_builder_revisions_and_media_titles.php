<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('builder_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('subject', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->json('content');
            $table->timestamps();
            $table->index(['subject', 'id']);
        });

        Schema::table('media_details', function (Blueprint $table): void {
            $table->string('title', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_details', fn (Blueprint $table) => $table->dropColumn('title'));
        Schema::dropIfExists('builder_revisions');
    }
};
