<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Faq;
use App\Models\HomepageLayout;
use App\Models\Page;
use App\Models\PageMetadata;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Testimonial;
use App\Models\WebsiteProfile;
use App\Services\BusinessEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorefrontController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $visibleCategories = Category::visibleCategories();
        $categoryIndex = $visibleCategories->keyBy('id');
        $upcomingCategories = Category::upcomingCategories($visibleCategories);

        $products = Product::query()->where('status', 'active')
            ->whereIn('category_id', $categoryIndex->keys())
            ->with([
                'images' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id'),
                'variants' => fn ($query) => $query->where('is_active', true)->with('inventory')->orderByDesc('is_default')->orderBy('id'),
            ])
            ->withCount(['reviews as approved_reviews_count' => fn ($query) => $query->where('status', 'approved')])
            ->withAvg(['reviews as approved_rating' => fn ($query) => $query->where('status', 'approved')], 'rating')
            ->orderByDesc('is_featured')->latest()->orderByDesc('id')->get();

        $banners = Banner::query()->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id')->get();

        $pages = Page::query()->where('status', 'published')
            ->where('published_at', '<=', now())->orderBy('title')->get();

        $imageAlt = DB::table('media_details')->whereNotNull('alt')->pluck('alt', 'path');
        $copyOverrides = DB::table('storefront_copy')->pluck('value', 'key')->all();

        $businessEmails = BusinessEmailService::publicAddresses();
        $profile = WebsiteProfile::query()->find(1)?->published;
        $builders = StorefrontBuilderContent::published();
        if (isset($builders['footer'])) {
            foreach ($builders['footer'] as &$item) {
                if ($item['type'] === 'native-footer') {
                    $item['email'] = $businessEmails['hello'];
                }
            }
            unset($item);
        }

        return response()->json([
            'copy' => (object) array_replace(StorefrontCopyController::definitions(), $copyOverrides),
            'copyOverrides' => array_keys($copyOverrides),
            'faqs' => Faq::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'category', 'question', 'answer']),
            'testimonials' => Testimonial::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')
                ->get()->map(fn (Testimonial $item): array => [
                    'id' => $item->id, 'name' => $item->name, 'content' => $item->content,
                    'rating' => $item->rating, 'image' => CmsController::imageUrl($item->image_path),
                ]),
            'storefrontUrl' => config('app.storefront_url'),
            'pageMetadata' => (object) PageMetadata::query()->get()->mapWithKeys(fn (PageMetadata $metadata): array => [
                $metadata->path => [
                    'title' => $metadata->title, 'description' => $metadata->description, 'keywords' => $metadata->keywords,
                    'ogTitle' => $metadata->og_title, 'ogDescription' => $metadata->og_description,
                    'ogImage' => CmsController::imageUrl(CmsMediaController::assetPath($metadata->og_image) ?? $metadata->og_image), 'canonical' => $metadata->canonical,
                    'index' => $metadata->allow_index, 'follow' => $metadata->allow_follow, 'sitemap' => $metadata->sitemap, 'productStructuredData' => $metadata->product_structured_data,
                ],
            ])->all(),
            'storefrontBuilders' => (object) $builders,
            'appearance' => SiteConfigurationController::theme(SiteConfigurationController::published('appearance')),
            'globalSettings' => (object) array_diff_key(SiteConfigurationController::globalSettings(), array_fill_keys(['hello_email', 'support_email', 'orders_email', 'partnerships_email'], true)),
            'websiteSettings' => $profile === null ? null : [...$profile, 'email' => $businessEmails['hello']],
            'businessEmails' => $businessEmails,
            'homepageSections' => HomepageLayout::present(HomepageLayout::query()->find(1)?->liveSections()),
            'categories' => $visibleCategories->map(fn (Category $category): array => [
                'slug' => $category->slug,
                'name' => $category->name,
                'description' => $category->description ?? '',
                'metaTitle' => $category->meta_title,
                'metaDescription' => $category->meta_description,
                'image' => CmsController::imageUrl($category->image_path),
                'banner' => CmsController::imageUrl($category->banner_path),
                'tint' => 'peach',
                'mark' => (string) $category->id,
                'parentSlug' => $categoryIndex->get($category->parent_id)?->slug,
            ]),
            'upcomingCategories' => $upcomingCategories->map(fn (Category $category): array => [
                'slug' => $category->slug, 'name' => $category->name,
                'description' => $category->description ?? '',
                'image' => CmsController::imageUrl($category->image_path),
                'banner' => CmsController::imageUrl($category->coming_soon_banner_path ?? $category->banner_path),
                'heading' => $category->coming_soon_heading,
                'comingSoonDescription' => $category->coming_soon_description,
                'metaTitle' => $category->meta_title, 'metaDescription' => $category->meta_description,
                'expectedLaunchDate' => $category->expected_launch_date?->gte(today()) ? $category->expected_launch_date->toDateString() : null,
                'indexable' => $category->hasLaunchEditorial(),
                'notifyEnabled' => $category->notify_enabled,
                'parentSlug' => $categoryIndex->get($category->parent_id)?->slug,
            ]),
            'products' => $products->map(function (Product $product) use ($categoryIndex, $imageAlt): array {
                $category = $categoryIndex->get($product->category_id);
                $images = $product->images->map(fn (ProductImage $image): array => [
                    'src' => CmsController::imageUrl($image->image_path),
                    'alt' => $image->alt_text ?: ($imageAlt->get($image->image_path) ?? $product->name),
                ]);
                $collections = array_values(array_filter([
                    $product->is_featured ? 'trending' : null,
                    $product->is_bestseller ? 'bestseller' : null,
                    $product->is_new_arrival ? 'new' : null,
                ]));

                return [
                    'slug' => $product->slug, 'name' => $product->name,
                    'categorySlug' => $category->slug, 'categoryName' => $category->name,
                    'description' => $product->description ?: ($product->short_description ?? ''),
                    'shortDescription' => $product->short_description,
                    'details' => (object) ($product->details ?? []),
                    'optionStyle' => $product->option_style,
                    'metaTitle' => $product->meta_title,
                    'metaDescription' => $product->meta_description,
                    'price' => (float) $product->selling_price,
                    'tags' => $product->tags ?? [],
                    ...($product->compare_at_price > $product->selling_price ? ['compareAt' => (float) $product->compare_at_price] : []),
                    'rating' => round((float) $product->approved_rating, 1),
                    'reviewCount' => $product->approved_reviews_count,
                    'image' => $images->first()['src'] ?? '',
                    'images' => $images,
                    'inStock' => $product->variants->isEmpty() ? ! $product->requiresOptions()
                        : $product->variants->contains(fn (ProductVariant $variant): bool => ($variant->inventory->available_quantity ?? 1) > 0),
                    'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'name' => $variant->name ?: $variant->sku,
                        'price' => (float) ($variant->selling_price ?? $product->selling_price),
                        'options' => (object) array_filter(array_intersect_key($variant->options ?? [], array_flip(['design', 'color', 'color_hex', 'size'])), is_string(...)),
                        'inStock' => ($variant->inventory->available_quantity ?? 1) > 0,
                    ]),
                    'collections' => $collections,
                ];
            }),
            'banners' => $banners->map(fn (Banner $banner): array => [
                'title' => $banner->title, 'placement' => $banner->placement,
                'image' => preg_match('/^(site-logo|site-icon|footer-logo|footer-payment-[1-4])$/D', $banner->placement)
                    ? StorefrontBuilderContent::originalMedia($banner)
                    : CmsController::imageUrl($banner->image_path),
                'alt' => $imageAlt->get($banner->image_path),
                'mobileImage' => CmsController::imageUrl($banner->mobile_image_path),
                'description' => $banner->description,
                'buttonLabel' => $banner->button_label,
                'href' => preg_match('~^/(?![/\\\\])[^\\\\\s]*$~', $banner->target_url ?? '') ? $banner->target_url : null,
            ]),
            'pages' => $pages->map(self::pageData(...)),
        ])->header('Cache-Control', 'no-store');
    }

    public static function pageData(Page $page): array
    {
        return [
            'slug' => $page->slug, 'title' => $page->title, 'content' => $page->content,
            'metaTitle' => $page->meta_title, 'metaDescription' => $page->meta_description,
            'layout' => $page->layout,
            'blocks' => HomepageLayout::present($page->blocks ?? []),
        ];
    }

    public function media(string $file): StreamedResponse
    {
        $disk = Storage::disk('public');
        $path = 'cms/'.$file;
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
