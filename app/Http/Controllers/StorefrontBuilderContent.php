<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\Page;
use App\Models\WebsiteProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class StorefrontBuilderContent
{
    public const MODULES = ['navigation' => 'Navigation Builder', 'header' => 'Header Builder', 'footer' => 'Footer Builder'];

    public const TYPES = [
        'navigation' => ['link' => 'Menu link', 'dropdown' => 'Dropdown', 'mega' => 'Mega menu', 'group' => 'Menu group'],
        'header' => ['native-header' => 'Header settings', 'promotion' => 'Promotional link'],
        'footer' => ['native-footer' => 'Footer settings', 'column' => 'Footer column', 'link' => 'Column link', 'policy' => 'Policy link', 'social' => 'Social link', 'payment' => 'Payment image'],
    ];

    public static function history(string $module): Builder
    {
        return BuilderRevision::query()->where('subject', 'storefront:'.$module);
    }

    public static function published(): array
    {
        $modules = [];
        foreach (array_keys(self::MODULES) as $module) {
            $snapshot = self::history($module)->where('action', 'published')->latest('id')->first();
            if ($snapshot) {
                $modules[$module] = $snapshot->content;
            }
        }
        $destinations = $modules ? BuilderDestinations::choices(published: true) : [];

        return array_map(fn (array $rows): array => self::present($rows, $destinations, published: true), $modules);
    }

    public static function present(array $rows, array $destinations, bool $published = false): array
    {
        $paths = self::mediaPaths($rows);
        $alt = $paths ? DB::table('media_details')->whereIn('path', $paths)->pluck('alt', 'path') : collect();
        $visible = array_values(array_filter($rows, fn (array $row): bool => (bool) $row['enabled']));
        $catalogue = array_fill_keys(array_merge(
            array_column($destinations['category'] ?? [], 'url'),
            array_column($destinations['product'] ?? [], 'url'),
        ), true);
        $tree = function (?string $parent, array $siblings) use (&$tree, $destinations, $alt, $catalogue, $published): array {
            $result = [];
            foreach ($siblings as $row) {
                if (($row['parent'] ?? null) !== $parent) {
                    continue;
                }
                $type = $row['button_link_type'] ?? 'none';
                $href = match ($type) {
                    'internal', 'external' => $row['button_url'] ?? null,
                    default => $destinations[$type][$row['button_link_ref'] ?? '']['url'] ?? null,
                };
                if ($published && $type === 'internal' && $href && preg_match('~^/(?:categories|products)/[^/?#]+~', $href, $match) && ! isset($catalogue[$match[0]])) {
                    $href = null;
                }
                if (! $href && in_array($row['type'], ['link', 'promotion', 'policy', 'social'], true)) {
                    continue;
                }
                $item = array_diff_key($row, array_flip(['button_link_type', 'button_url', 'button_link_ref', 'parent']));
                foreach (self::imageFields() as $field) {
                    $path = $row[$field] ?? null;
                    if (array_key_exists($field, $row)) {
                        $item[$field] = CmsController::imageUrl($path);
                    }
                }
                $item['alt'] = $row['alt'] ?? $alt->get($row['image'] ?? '');
                $item['href'] = $href;
                $item['children'] = $tree($row['id'], $siblings);
                $result[] = $item;
            }

            return $result;
        };

        return $tree(null, $visible);
    }

    public static function imageFields(): array
    {
        return ['logo', 'mobile_logo', 'favicon', 'image'];
    }

    public static function mediaPaths(array $rows): array
    {
        return array_values(array_unique(array_filter(array_merge(...array_map(
            fn (array $row): array => array_intersect_key($row, array_flip(self::imageFields())), $rows
        )))));
    }

    public static function originalMedia(Banner $banner): string
    {
        return CmsController::imageUrl(CmsMediaController::assetPath($banner->image_path) ?? $banner->image_path);
    }

    public static function defaults(string $module): array
    {
        $settings = WebsiteProfile::query()->find(1)?->published ?? [];
        $copy = array_replace(StorefrontCopyController::definitions(), DB::table('storefront_copy')->pluck('value', 'key')->all());
        $categories = Category::visibleCategories();
        if ($module === 'navigation') {
            return [
                ...self::menu('desktop', $settings, $copy, $categories),
                ...self::menu('mobile', $settings, $copy, $categories),
            ];
        }

        $banners = Banner::query()->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('placement');
        $asset = static function (string $placement) use ($banners): ?string {
            $path = $banners->get($placement)?->first()?->image_path;

            return CmsMediaController::assetPath($path) ?? $path;
        };
        $pages = Page::query()->where('status', 'published')->where('published_at', '<=', now())->orderBy('title')->get()->keyBy('slug');
        $row = self::row($module, 'native-'.$module, ucfirst($module).' settings') + array_intersect_key($settings, config('storefront-builders.'.$module.'.fields'));
        $row['wording'] = array_intersect_key($copy, array_flip(config('storefront-builders.'.$module.'.wording')));
        $row['logo'] = $asset($module === 'header' ? 'site-logo' : 'footer-logo') ?? $asset('site-logo');

        if ($module === 'header') {
            $announcement = $pages->get('site-announcement');
            $row['announcement_title'] ??= $announcement?->title ?? $copy['header.the-twentyfinds-edit'] ?? null;
            $row['announcement_text'] ??= $announcement?->content ?? $copy['header.everyday-favourites-always-under-20'] ?? null;
            $row['announcement_visible'] = (bool) ($settings['announcement_visible'] ?? true);
            $row['mobile_logo'] = $row['logo'];
            $row['favicon'] = $asset('site-icon');

            return [array_replace($row, self::destination($settings['announcement_url'] ?? null))];
        }

        $row['tagline'] ??= $pages->get('site-footer')?->title ?? $copy['footer.everyday-finds-for-a-life-well-lived'] ?? null;
        $row['note'] = $pages->get('site-footer')?->content ?? $copy['footer.a-considered-collection-of-little-things-to'] ?? null;
        $row['newsletter_visible'] = true;
        $rows = [$row];
        if ($settings['custom_footer'] ?? false) {
            $rows = [...$rows, ...self::customLinks('footer', $settings['footer_links'] ?? [], 'column', true)];
        } else {
            $columns = [
                'explore' => ['Explore', [['shop-all', 'Shop all', '/shop'], ['new-arrivals', 'New arrivals', '/shop?sort=new'], ['best-sellers', 'Best sellers', '/shop?sort=bestsellers'], ['special-offers', 'Special offers', '/shop?deals=1']]],
                'categories' => ['Shop categories', []],
                'customer-care' => ['Customer care', [['contact', 'Contact us', '/contact'], ['faq', 'FAQs', '/faq'], ['shipping', 'Delivery information', '/shipping'], ['returns', 'Returns and refunds', '/returns']]],
                'about' => ['About', [['our-story', 'About 20ISH', '/about']]],
            ];
            foreach ($columns as $id => [$label, $links]) {
                $rows[] = self::row($id, 'column', $copy['footer.heading-'.$id] ?? $label);
                foreach ($links as [$key, $title, $url]) {
                    $rows[] = self::row($id.'-'.$key, 'link', $copy['footer.link-'.$key] ?? $title, $id, $url);
                }
                if ($id === 'categories') {
                    foreach ($categories->whereNull('parent_id') as $category) {
                        $rows[] = self::category($category, $id, 'footer');
                    }
                }
            }
            foreach (['our-handmade-story' => 'handmade-story', 'personalisation' => 'personalisation', 'wedding-nikah' => 'wedding-nikah'] as $slug => $key) {
                $rows[] = self::row($key, 'link', $copy['footer.link-'.$key] ?? $pages->get($slug)?->title ?? CmsPageIndexController::BUILT_IN[$slug][0], 'about', '/pages/'.$slug);
            }
            $custom = $pages->reject(fn (Page $page): bool => isset(CmsPageIndexController::BUILT_IN[$page->slug]) || PageBuilderController::protected($page->slug));
            if ($custom->isNotEmpty()) {
                $rows[] = self::row('more-information', 'column', $copy['footer.more-information'] ?? 'More information') + ['variant' => 'published'];
                foreach ($custom as $page) {
                    $rows[] = self::row('page-'.$page->id, 'link', $page->title, 'more-information') + ['button_link_type' => 'page', 'button_link_ref' => 'page:'.$page->id];
                }
            }
        }
        foreach (['privacy' => 'Privacy Policy', 'terms' => 'Terms and Conditions'] as $key => $label) {
            $rows[] = self::row($key, 'policy', $copy['footer.link-'.$key] ?? $label, url: $copy['links.footer-'.$key] ?? '/'.$key);
        }
        foreach ($settings['social_links'] ?? [] as $index => $link) {
            $rows[] = self::row('social-'.$index, 'social', $link['label'], url: $link['href']);
        }
        foreach (range(1, 4) as $index) {
            $placement = 'footer-payment-'.$index;
            if ($banner = $banners->get($placement)?->first()) {
                $rows[] = self::row($placement, 'payment', $banner->title) + ['image' => $asset($placement)];
            }
        }

        return $rows;
    }

    private static function menu(string $menu, array $settings, array $copy, $categories): array
    {
        $setting = $menu === 'mobile' && ($settings['custom_mobile'] ?? false) ? 'mobile' : 'header';
        if ($settings['custom_'.$setting] ?? false) {
            return array_map(fn (array $row): array => $row + ['menu' => $menu],
                self::customLinks($menu, $settings[$setting.'_links'] ?? [], 'dropdown', false));
        }
        $link = fn (string $key, string $title, string $href, ?string $parent = null): array => self::row($menu.'-'.$key, 'link', $copy['header.'.$key] ?? $title, $parent, $href);
        $mega = $menu.'-categories';
        $rows = [
            $link('new-arrivals', 'New In', '/shop?sort=new'),
            self::row($mega, 'mega', $copy['header.categories'] ?? 'Shop by category'),
        ];
        foreach ($categories->whereNull('parent_id') as $category) {
            $group = self::category($category, $mega, $menu);
            $rows[] = array_replace($group, ['type' => 'group']);
            foreach ($categories->where('parent_id', $category->id) as $child) {
                $rows[] = self::category($child, $group['id'], $menu);
            }
        }
        $more = $menu.'-more';
        $rows[] = self::row($more, 'group', 'More to explore', $mega);
        $rows = [...$rows, $link('best-sellers', 'Best Sellers', '/shop?sort=bestsellers', $more), $link('offers', 'Offers', '/shop?deals=1', $more),
            $link('products', 'Shop All', '/shop'), $link('about', 'About', '/about'), $link('contact', 'Contact', '/contact')];

        return array_map(fn (array $row): array => $row + ['menu' => $menu], $rows);
    }

    private static function customLinks(string $prefix, array $links, string $groupType, bool $groupUnlabelled): array
    {
        $rows = [];
        $groups = [];
        foreach ($links as $index => $link) {
            $heading = $link['group'] ?? '';
            $parent = null;
            if ($heading !== '' || $groupUnlabelled) {
                if (! isset($groups[$heading])) {
                    $groups[$heading] = $prefix.'-group-'.$index;
                    $rows[] = self::row($groups[$heading], $groupType, $heading);
                }
                $parent = $groups[$heading];
            }
            $rows[] = self::row($prefix.'-link-'.$index, 'link', $link['label'], $parent, $link['href']);
        }

        return $rows;
    }

    private static function category(Category $category, string $parent, string $prefix): array
    {
        return self::row($prefix.'-category-'.$category->id, 'link', $category->name, $parent)
            + ['button_link_type' => 'category', 'button_link_ref' => 'category:'.$category->id];
    }

    private static function row(string $id, string $type, string $label, ?string $parent = null, ?string $url = null): array
    {
        return compact('id', 'type', 'label', 'parent') + ['enabled' => true] + ($url ? self::destination($url) : []);
    }

    private static function destination(?string $url): array
    {
        if ($url && str_starts_with($url, '/')) {
            $choices = once(fn (): array => BuilderDestinations::choices(published: true));
            foreach ($choices as $type => $group) {
                foreach ($group as $ref => $destination) {
                    if ($destination['url'] === $url) {
                        return ['button_link_type' => $type, 'button_link_ref' => $ref];
                    }
                }
            }
        }

        return ['button_link_type' => $url ? (str_starts_with($url, 'https://') ? 'external' : 'internal') : 'none', 'button_url' => $url];
    }
}
