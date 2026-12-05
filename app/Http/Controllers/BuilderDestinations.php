<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;

class BuilderDestinations
{
    public static function choices(bool $published = false): array
    {
        $choices = ['page' => [], 'category' => [], 'product' => [], 'collection' => []];
        foreach (CmsPageIndexController::BUILT_IN as $slug => [$label, $url]) {
            $group = str_starts_with($url, '/pages/') ? 'collection' : 'page';
            $choices[$group]['system:'.$slug] = compact('label', 'url');
        }
        $choices['collection'] += [
            'system:coming-soon' => ['label' => 'Coming soon', 'url' => '/coming-soon'],
            'system:new-in' => ['label' => 'New In', 'url' => '/shop?sort=new'],
            'system:trending' => ['label' => 'Trending Finds', 'url' => '/shop?sort=trending'],
            'system:best-sellers' => ['label' => 'Best Sellers', 'url' => '/shop?sort=bestsellers'],
            'system:offers' => ['label' => 'Offers', 'url' => '/shop?deals=1'],
        ];
        $pages = Page::query()->orderBy('title');
        if ($published) {
            $pages->where('status', 'published')->where('published_at', '<=', now());
        }
        foreach ($pages->get(['id', 'title', 'slug']) as $page) {
            if (! PageBuilderController::protected($page->slug)) {
                $choices['page']['page:'.$page->id] = ['label' => $page->title, 'url' => '/pages/'.$page->slug];
            }
        }
        $categories = $published ? Category::visibleCategories() : Category::query()->orderBy('name')->get(['id', 'name', 'slug']);
        foreach ($categories as $category) {
            $choices['category']['category:'.$category->id] = ['label' => $category->name, 'url' => '/categories/'.$category->slug];
        }
        $products = Product::query()->orderBy('name');
        if ($published) {
            $products->where('status', 'active')->whereIn('category_id', $categories->modelKeys());
        }
        foreach ($products->get(['id', 'name', 'slug']) as $product) {
            $choices['product']['product:'.$product->id] = ['label' => $product->name, 'url' => '/products/'.$product->slug];
        }

        return $choices;
    }
}
