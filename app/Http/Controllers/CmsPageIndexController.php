<?php

namespace App\Http\Controllers;

use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\HomepageLayout;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CmsPageIndexController extends Controller
{
    public const BUILT_IN = [
        'homepage' => ['Home', '/'],
        'shop' => ['Shop', '/shop'],
        'new-in' => ['New In', '/shop?sort=new'],
        'checkout' => ['Checkout', '/checkout'],
        'about' => ['About', '/about'],
        'contact' => ['Contact', '/contact'],
        'partner-with-us' => ['Partner with Us', '/partner-with-us'],
        'faq' => ['FAQs', '/faq'],
        'shipping' => ['Shipping', '/shipping'],
        'returns' => ['Returns', '/returns'],
        'privacy' => ['Privacy Policy', '/privacy'],
        'terms' => ['Terms and Conditions', '/terms'],
        'our-handmade-story' => ['Our Handmade Story', '/pages/our-handmade-story'],
        'personalisation' => ['Personalisation', '/pages/personalisation'],
        'wedding-nikah' => ['Wedding & Nikah', '/pages/wedding-nikah'],
    ];

    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->limit(120)->toString();
        $type = $request->string('type')->toString();
        $status = $request->string('status')->toString();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $pages = Page::query()->orderBy('title')->get()->keyBy('slug');
        $catalogueAccess = $request->user()->can('manage-cms-products');
        $categories = $catalogueAccess ? Category::query()->orderBy('name')->get(['id', 'name', 'parent_id', 'slug', 'status', 'updated_at']) : collect();
        $activeCategories = Category::visibleCategories();
        $visibleCategories = $activeCategories->keyBy('id');
        $upcomingCategories = Category::upcomingCategories($activeCategories)->keyBy('id');
        $products = $catalogueAccess ? Product::query()->orderBy('name')->get(['id', 'name', 'slug', 'category_id', 'status', 'updated_at']) : collect();

        $homepage = HomepageLayout::query()->find(1);
        $lastEdits = BuilderRevision::query()
            ->whereIn('subject', $pages->map(fn (Page $page): string => 'page:'.$page->id)->values())
            ->selectRaw('subject, MAX(created_at) as edited_at')->groupBy('subject')->pluck('edited_at', 'subject');
        $builderEdit = fn (Page $page) => isset($lastEdits['page:'.$page->id])
            ? Carbon::parse($lastEdits['page:'.$page->id]) : $page->updated_at;
        $builtIn = collect(self::BUILT_IN)->map(function (array $route, string $slug) use ($pages, $homepage, $builderEdit): array {
            $page = $pages->get($slug);
            $hasLiveContent = $this->isPublished($page);

            return [
                'title' => $hasLiveContent ? $page->title : $route[0],
                'path' => $route[1], 'type' => 'Built-in', 'status' => 'Published',
                'template' => match ($slug) {
                    'homepage' => 'Homepage', 'shop', 'new-in' => 'Catalogue', 'checkout' => 'Checkout',
                    'faq', 'shipping', 'returns' => 'Help page',
                    'our-handmade-story', 'personalisation', 'wedding-nikah' => 'Collection guide',
                    default => 'Content page',
                },
                'updated' => $slug === 'homepage' ? $homepage?->updated_at : ($page ? $builderEdit($page) : null),
                'edit' => match ($slug) {
                    'homepage' => route('cms.builder.edit', 'homepage'),
                    default => route('cms.builder.edit', $slug),
                },
                'preview' => match ($slug) {
                    'homepage' => '/?preview=homepage',
                    default => PageBuilderController::previewPath($slug),
                },
                'wording' => route('cms.copy', ['group' => $slug]),
            ];
        })->values();

        $custom = $pages->except(array_merge(
            array_keys(self::BUILT_IN),
            ['site-announcement', 'site-footer'],
        ))->map(fn (Page $item): array => [
            'title' => $item->title, 'path' => '/pages/'.$item->slug, 'type' => 'Custom page',
            'status' => $this->isPublished($item) ? 'Published' : ucfirst($item->status === 'published' ? 'unpublished' : $item->status),
            'updated' => $builderEdit($item), 'edit' => route('cms.builder.edit', $item->slug),
            'template' => $item->layout === 'wide' ? 'Wide' : 'Standard',
            'preview' => '/pages/'.$item->slug.'?preview=builder', 'record' => $item,
        ]);

        $categoryRows = $categories->map(fn (Category $item): array => [
            'title' => $item->name, 'path' => '/categories/'.$item->slug, 'type' => 'Category',
            'status' => match (true) {
                $visibleCategories->has($item->id) => 'Published',
                $upcomingCategories->has($item->id) => 'Coming Soon',
                $item->status === 'draft' => 'Draft',
                default => 'Hidden',
            },
            'updated' => $item->updated_at, 'edit' => route('cms.edit', ['categories', $item->id]),
        ]);
        $productRows = $products->map(fn (Product $item): array => [
            'title' => $item->name, 'path' => '/products/'.$item->slug, 'type' => 'Product',
            'status' => $item->status === 'active' && $visibleCategories->has($item->category_id) ? 'Published' : ($item->status === 'draft' ? 'Draft' : 'Hidden'),
            'updated' => $item->updated_at, 'edit' => route('cms.edit', ['products', $item->id]),
        ]);
        $rows = $builtIn->concat($custom)->concat($categoryRows)->concat($productRows)
            ->filter(fn (array $row): bool => ($type === '' || $row['type'] === $type)
                && ($status === '' || $row['status'] === $status)
                && ($search === '' || Str::contains($row['title'].' '.$row['path'], $search, ignoreCase: true)))
            ->values();

        $items = new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->only(['q', 'type', 'status']),
        ]);

        return view('cms.pages', compact('items', 'search', 'type', 'status'));
    }

    public function preview(Page $page): JsonResponse
    {
        return response()->json(StorefrontController::pageData($page))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function isPublished(?Page $page): bool
    {
        return $page?->status === 'published' && $page->published_at?->lte(now());
    }
}
