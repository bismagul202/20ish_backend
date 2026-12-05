<?php

namespace App\Models;

use App\Http\Controllers\BuilderDestinations;
use App\Http\Controllers\CmsController;
use App\Http\Controllers\SiteConfigurationController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class HomepageLayout extends Model
{
    public const TYPES = [
        'hero' => 'Hero banner',
        'services' => 'Shopping help links',
        'categories' => 'Featured categories',
        'coming-soon' => 'Upcoming categories',
        'trending' => 'Trending products',
        'new-arrivals' => 'New arrivals',
        'signature' => 'Signature collections',
        'offers' => 'Special offers',
        'featured' => 'Featured products',
        'bestsellers' => 'Best sellers',
        'promotion' => 'Promotional banner',
        'handmade' => 'Handmade collection',
        'occasions' => 'Wedding and special occasions',
        'story' => 'Brand story',
        'testimonials' => 'Testimonials',
        'newsletter' => 'Newsletter',
        'cards' => 'Content cards',
        'content' => 'Custom content block',
        'legacy' => 'Existing content block',
        'native-hero' => 'Page hero',
        'native-story' => 'Brand story',
        'native-collections' => 'Shop collections',
        'native-guides' => 'Collection guides',
        'native-about-note' => 'Shopping and checkout note',
        'native-policy-note' => 'Policy notice',
        'native-support' => 'Support links',
        'native-policy-cta' => 'Shopping call to action',
        'native-policy-1' => 'Policy topic 1',
        'native-policy-2' => 'Policy topic 2',
        'native-policy-3' => 'Policy topic 3',
        'native-policy-4' => 'Policy topic 4',
        'native-body' => 'Page content',
        'native-checkout-content' => 'Checkout wording',
        'native-catalogue' => 'Catalogue listing',
        'native-contact-form' => 'Contact form',
        'native-contact-help' => 'Contact information and support',
        'native-contact' => 'Contact form and help',
        'native-related' => 'Related links',
        'category-grid' => 'Category grid',
        'product-grid' => 'Product grid',
        'product-carousel' => 'Product carousel',
        'image-text' => 'Image with text',
        'rich-text' => 'Rich text',
        'gallery' => 'Image gallery',
        'benefits' => 'Trust benefits',
        'faq' => 'FAQ accordion',
        'cta' => 'Call to action',
    ];

    public const DEFAULT_TYPES = ['hero', 'services', 'categories', 'trending', 'new-arrivals', 'signature', 'offers', 'coming-soon'];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
            'scheduled' => 'array',
            'scheduled_at' => 'datetime',
        ];
    }

    public function liveSections(): ?array
    {
        return $this->scheduled_at?->lte(now()) ? $this->scheduled : $this->published;
    }

    public function draftSections(): array
    {
        return $this->draft ?? $this->liveSections() ?? self::defaults();
    }

    public static function defaults(): array
    {
        return array_map(fn (string $type): array => [
            'id' => $type,
            'type' => $type,
            'enabled' => true,
        ], self::DEFAULT_TYPES);
    }

    public static function present(?array $sections): ?array
    {
        if ($sections === null) {
            return null;
        }
        $sections = array_map(self::resolveShared(...), $sections);
        $paths = array_merge(...array_map(self::mediaPaths(...), $sections));
        $alt = DB::table('media_details')->whereIn('path', $paths)->pluck('alt', 'path');

        $hasReferences = collect($sections)->contains(fn (array $section): bool => isset($section['button_link_ref']) || isset($section['secondary_link_ref']) || array_column($section['cards'] ?? [], 'button_link_ref') !== []);
        $destinations = $hasReferences ? BuilderDestinations::choices(published: true) : [];

        return array_map(function (array $section) use ($alt, $destinations): array {
            foreach (['button', 'secondary'] as $prefix) {
                if (isset($section[$prefix.'_link_ref'])) {
                    $section[$prefix.'_url'] = $destinations[$section[$prefix.'_link_type'] ?? ''][$section[$prefix.'_link_ref']]['url'] ?? null;
                    if ($section[$prefix.'_url'] === null) {
                        $section[$prefix.'_link_type'] = 'none';
                    }
                }
            }
            $path = $section['image_path'] ?? null;
            $section['image'] = CmsController::imageUrl($path);
            $section['alt'] = ($section['alt'] ?? null) ?? $alt->get($path ?? '');

            $section['mobileImage'] = CmsController::imageUrl($section['mobile_image_path'] ?? null);
            $section['gallery'] = array_map(fn (string $item): array => [
                'image' => CmsController::imageUrl($item),
                'alt' => $alt->get($item),
            ], array_values(array_filter($section['gallery_paths'] ?? [])));

            $section['categoryImages'] = (object) collect($section['category_media'] ?? [])->mapWithKeys(
                fn (array $entry): array => [$entry['category'] => CmsController::imageUrl($entry['path'])],
            )->all();

            if (isset($section['cards'])) {
                $section['cards'] = array_map(function (array $card) use ($alt, $destinations): array {
                    $path = $card['image_path'] ?? null;
                    $card['image'] = CmsController::imageUrl($path);
                    if (isset($card['mobile_image_path'])) {
                        $card['mobileImage'] = CmsController::imageUrl($card['mobile_image_path']);
                    }
                    $card['alt'] ??= $alt->get($path ?? '');
                    if (isset($card['button_link_ref'])) {
                        $card['button_url'] = $destinations[$card['button_link_type'] ?? ''][$card['button_link_ref']]['url'] ?? null;
                    }

                    return array_diff_key($card, ['image_path' => true, 'mobile_image_path' => true, 'button_link_ref' => true]);
                }, $section['cards']);
            }

            return array_diff_key($section, array_flip(['image_path', 'mobile_image_path', 'gallery_paths', 'category_media', 'shared_section']));
        }, $sections);
    }

    public static function resolveShared(array $section): array
    {
        if (! isset($section['shared_section'])) {
            return $section;
        }
        $shared = SiteConfigurationController::published('section-'.$section['shared_section'])['blocks'][0] ?? [];

        return array_replace($section, $shared, array_intersect_key($section, ['id' => true, 'enabled' => true]));
    }

    public static function mediaPaths(array $section): array
    {
        return array_values(array_filter([
            $section['image_path'] ?? null,
            $section['mobile_image_path'] ?? null,
            ...($section['gallery_paths'] ?? []),
            ...array_column($section['category_media'] ?? [], 'path'),
            ...array_column($section['cards'] ?? [], 'image_path'),
            ...array_column($section['cards'] ?? [], 'mobile_image_path'),
        ]));
    }
}
