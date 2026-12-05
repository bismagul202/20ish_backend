<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->boolean('storefront_visible')->default(true);
            $table->string('coming_soon_heading', 150)->nullable();
            $table->text('coming_soon_description')->nullable();
            $table->string('coming_soon_banner_path')->nullable();
            $table->date('expected_launch_date')->nullable();
            $table->boolean('notify_enabled')->default(true);
        });

        Schema::create('category_launch_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->string('token', 64)->unique();
            $table->timestamp('consented_at');
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->unique(['category_id', 'email']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_launch_subscriptions');
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn(['storefront_visible', 'coming_soon_heading', 'coming_soon_description', 'coming_soon_banner_path', 'expected_launch_date', 'notify_enabled']);
        });
    }
};
