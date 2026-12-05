<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['path', 'title', 'description', 'keywords', 'og_title', 'og_description', 'og_image', 'canonical', 'allow_index', 'allow_follow', 'sitemap', 'product_structured_data'])]
class PageMetadata extends Model
{
    protected $table = 'page_metadata';

    protected function casts(): array
    {
        return ['allow_index' => 'boolean', 'allow_follow' => 'boolean', 'sitemap' => 'boolean', 'product_structured_data' => 'boolean'];
    }
}
