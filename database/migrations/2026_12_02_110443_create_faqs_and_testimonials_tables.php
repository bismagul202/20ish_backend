<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table): void {
            $table->id();
            $table->text('category');
            $table->text('question');
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('testimonials', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->text('content');
            $table->string('image_path')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        $defaults = json_decode(file_get_contents(resource_path('storefront-copy.json')), true, flags: JSON_THROW_ON_ERROR);
        $copy = array_replace($defaults, DB::table('storefront_copy')->where('key', 'like', 'faq.%')->pluck('value', 'key')->all());
        $rows = [];
        foreach (['shopping' => [1, 2, 4, 7, 8], 'support' => [3, 5, 6]] as $group => $ids) {
            foreach ($ids as $id) {
                $rows[] = [
                    'category' => $copy['faq.group-'.$group],
                    'question' => $copy['faq.question-'.$id],
                    'answer' => $copy['faq.answer-'.$id],
                    'sort_order' => (count($rows) + 1) * 10,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
        DB::table('faqs')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('faqs');
    }
};
