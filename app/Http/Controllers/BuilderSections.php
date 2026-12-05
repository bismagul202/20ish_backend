<?php

namespace App\Http\Controllers;

use App\Models\HomepageLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class BuilderSections
{
    public const PRODUCT_TYPES = ['trending', 'new-arrivals', 'offers', 'featured', 'bestsellers', 'product-grid', 'product-carousel'];

    public const CATEGORY_TYPES = ['categories', 'category-grid', 'coming-soon'];

    public const URL = 'regex:~^(?:/(?!/)[^\\\\\s]*|#[a-zA-Z0-9_-]+|https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:[/?#][^\\\\\s]*)?)$~D';

    public static function decodeForm(Request $request): void
    {
        if (! $request->exists('builder_sections')) {
            return;
        }
        $payload = $request->validate(['builder_sections' => ['required', 'string', 'max:600000']])['builder_sections'];
        try {
            $sections = json_decode($payload, associative: true, depth: 8, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['sections' => 'The section form could not be read. Reload the builder and try again.']);
        }
        if (! is_array($sections) || ! array_is_list($sections)) {
            throw ValidationException::withMessages(['sections' => 'The section form could not be read.']);
        }
        $request->offsetUnset('builder_sections');
        $request->merge(['sections' => $sections]);
    }

    public static function rules(): array
    {
        $path = ['nullable', 'string', 'regex:'.CmsMediaController::PICK_PATTERN];

        $linkTypes = ['nullable', Rule::in(['legacy', 'page', 'category', 'product', 'collection', 'internal', 'external', 'none'])];
        $linkRef = ['nullable', 'string', 'max:120', 'regex:/^[a-z]+:[a-z0-9-]+$/D'];

        return [
            'sections.*.button_link_type' => $linkTypes,
            'sections.*.secondary_link_type' => $linkTypes,
            'sections.*.button_link_ref' => $linkRef,
            'sections.*.secondary_link_ref' => $linkRef,
            'sections' => ['sometimes', 'array', 'max:30'],
            'sections.*.shared_section' => ['nullable', 'ulid'],
            'sections.*' => ['array:id,type,enabled,shared_section,title,subtitle,description,button_label,button_url,button_link_type,button_link_ref,secondary_label,secondary_url,secondary_link_type,secondary_link_ref,background,background_color,text_color,alignment,image_position,alt,secondary_alt,image,library_image,remove_image,mobile_library_image,remove_mobile_image,gallery_paths,products,categories,category_labels,category_media,collection,limit,display,items,email,phone,address,hours,cards,cards_present,wording'],
            'sections.*.id' => ['required', 'distinct', 'regex:/^[a-z0-9-]{1,50}$/D'],
            'sections.*.type' => ['required', Rule::in(array_keys(HomepageLayout::TYPES))],
            'sections.*.enabled' => ['required', 'boolean'],
            'sections.*.title' => ['nullable', 'string', 'max:150'],
            'sections.*.subtitle' => ['nullable', 'string', 'max:150'],
            'sections.*.description' => ['nullable', 'string', 'max:8000'],
            'sections.*.button_label' => ['nullable', 'string', 'max:100', 'required_with:sections.*.button_url'],
            'sections.*.button_url' => ['nullable', 'string', 'max:500', self::URL],
            'sections.*.secondary_label' => ['nullable', 'string', 'max:100', 'required_with:sections.*.secondary_url'],
            'sections.*.secondary_url' => ['nullable', 'string', 'max:500', self::URL],
            'sections.*.background' => ['nullable', Rule::in(['paper', 'rose', 'wine'])],
            'sections.*.background_color' => ['nullable', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'sections.*.text_color' => ['nullable', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'sections.*.image_position' => ['nullable', Rule::in(['center', 'top', 'bottom', 'left', 'right'])],
            'sections.*.alignment' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'sections.*.secondary_alt' => ['nullable', 'string', 'max:250'],
            'sections.*.alt' => ['nullable', 'string', 'max:250'],
            'sections.*.image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
            'sections.*.library_image' => $path,
            'sections.*.mobile_library_image' => $path,
            'sections.*.remove_image' => ['sometimes', 'boolean'],
            'sections.*.remove_mobile_image' => ['sometimes', 'boolean'],
            'sections.*.gallery_paths' => ['sometimes', 'array', 'max:6'],
            'sections.*.gallery_paths.*' => $path,
            'sections.*.products' => ['sometimes', 'array', 'max:24'],
            'sections.*.products.*' => ['string', Rule::exists('products', 'slug')],
            'sections.*.categories' => ['sometimes', 'array', 'max:24'],
            'sections.*.categories.*' => ['string', Rule::exists('categories', 'slug')],
            'sections.*.category_media' => ['sometimes', 'array', 'max:6'],
            'sections.*.category_media.*' => ['array:category,path'],
            'sections.*.category_media.*.category' => ['nullable', 'required_with:sections.*.category_media.*.path', 'string', Rule::exists('categories', 'slug')],
            'sections.*.category_media.*.path' => $path,
            'sections.*.category_labels' => ['nullable', 'string', 'max:2400'],
            'sections.*.collection' => ['nullable', Rule::in(['trending', 'new', 'bestseller', 'offers'])],
            'sections.*.limit' => ['nullable', 'integer', 'between:1,24'],
            'sections.*.display' => ['nullable', Rule::in(['grid', 'carousel', 'link-strip', 'signature-groups', 'collage-cards'])],
            'sections.*.email' => ['nullable', 'email:rfc', 'max:254'],
            'sections.*.phone' => ['nullable', 'string', 'regex:/^[+0-9() .-]{6,35}$/D'],
            'sections.*.address' => ['nullable', 'string', 'max:500'],
            'sections.*.hours' => ['nullable', 'string', 'max:250'],
            'sections.*.wording' => ['sometimes', 'array', 'max:40'],
            'sections.*.wording.*' => ['nullable', 'string', 'max:3000'],
            'sections.*.cards_present' => ['sometimes', 'boolean'],
            'sections.*.cards' => ['sometimes', 'array', 'max:30'],
            'sections.*.cards.*' => ['array:id,title,description,image_path,mobile_image_path,alt,button_label,button_url,button_link_type,button_link_ref,enabled,role'],
            'sections.*.cards.*.id' => ['required', 'regex:/^[a-z0-9-]{1,50}$/D'],
            'sections.*.cards.*.role' => ['nullable', Rule::in(['studio', 'occasion', 'budget', 'story', 'collage'])],
            'sections.*.cards.*.title' => ['required', 'string', 'max:150'],
            'sections.*.cards.*.description' => ['nullable', 'string', 'max:1500'],
            'sections.*.cards.*.image_path' => $path,
            'sections.*.cards.*.mobile_image_path' => $path,
            'sections.*.cards.*.alt' => ['nullable', 'string', 'max:250'],
            'sections.*.cards.*.button_label' => ['nullable', 'string', 'max:100'],
            'sections.*.cards.*.button_url' => ['nullable', 'string', 'max:500', self::URL],
            'sections.*.cards.*.button_link_type' => $linkTypes,
            'sections.*.cards.*.button_link_ref' => $linkRef,
            'sections.*.cards.*.enabled' => ['required', 'boolean'],
            'sections.*.items' => ['nullable', 'string', 'max:8000'],
        ];
    }

    public static function populateWording(string $subject, array $sections, array $copy): array
    {
        $fields = config('builder-wording.'.$subject, []);

        return array_map(function (array $section) use ($fields, $copy): array {
            $keys = $fields[$section['type']] ?? [];
            if ($keys !== []) {
                $section['wording'] = array_replace(
                    array_intersect_key($copy, array_flip($keys)),
                    $section['wording'] ?? [],
                );
            }

            return $section;
        }, $sections);
    }

    public static function lockMedia(array $sections): void
    {
        $chosen = array_unique(array_merge(...array_map(fn (array $section): array => array_filter([
            $section['library_image'] ?? null,
            $section['mobile_library_image'] ?? null,
            ...($section['gallery_paths'] ?? []),
            ...array_column($section['category_media'] ?? [], 'path'),
            ...array_column($section['cards'] ?? [], 'image_path'),
            ...array_column($section['cards'] ?? [], 'mobile_image_path'),
        ]), $sections)));
        sort($chosen);
        foreach ($chosen as $path) {
            CmsMediaController::libraryImage($path);
        }
    }

    public static function prepare(array $sections, array $previous, array &$uploads, string $subject): array
    {
        $wording = config('builder-wording.'.$subject, []);
        $defaults = $wording === [] ? [] : StorefrontCopyController::definitions();
        $needsChoices = collect($sections)->contains(fn (array $section): bool => isset($section['button_link_ref']) || isset($section['secondary_link_ref']) || array_column($section['cards'] ?? [], 'button_link_ref') !== []);
        $choices = $needsChoices ? BuilderDestinations::choices() : [];
        $previous = array_column($previous, null, 'id');

        return array_values(array_map(function (array $section) use ($previous, $choices, $wording, $defaults, &$uploads): array {
            if (isset($section['shared_section'])) {
                $shared = ReusableSectionController::linked($section['shared_section']);

                return [
                    ...$shared, 'id' => $section['id'], 'enabled' => (bool) $section['enabled'],
                    'shared_section' => $section['shared_section'],
                ];
            }
            unset($section['shared_section']);
            $original = $previous[$section['id']] ?? [];
            $path = $section['library_image'] ?? ($original['image_path'] ?? null);
            if (isset($section['image'])) {
                $path = $section['image']->store('cms', 'public');
                if (! $path) {
                    throw ValidationException::withMessages(['sections' => 'The image upload failed. Try again.']);
                }
                $uploads[] = $path;
            } elseif ($section['remove_image'] ?? false) {
                $path = null;
            }
            $section['image_path'] = $path;
            $section['mobile_image_path'] = ($section['remove_mobile_image'] ?? false)
                ? null : ($section['mobile_library_image'] ?? ($original['mobile_image_path'] ?? null));
            $section['gallery_paths'] = array_values(array_filter($section['gallery_paths'] ?? ($original['gallery_paths'] ?? [])));
            $section['category_media'] = collect($section['category_media'] ?? ($original['category_media'] ?? []))
                ->filter(fn (array $entry): bool => isset($entry['category'], $entry['path']))
                ->unique('category')->values()->all();
            $section = self::prepareLinks($section, $choices, ['button', 'secondary']);
            if (isset($section['cards']) || ($section['cards_present'] ?? false)) {
                $cards = array_values($section['cards'] ?? []);
                if (count(array_unique(array_column($cards, 'id'))) !== count($cards)) {
                    throw ValidationException::withMessages(['sections' => 'Item IDs must be unique within a section.']);
                }
                $section['cards'] = array_map(fn (array $card): array => self::prepareLinks([
                    ...$card, 'enabled' => (bool) $card['enabled'],
                ], $choices, ['button'], requireLabel: false), $cards);
            }
            unset($section['cards_present']);
            if (isset($section['wording'])) {
                $section['wording'] = array_intersect_key($section['wording'], array_flip($wording[$section['type']] ?? []));
                foreach ($section['wording'] as $key => $value) {
                    if ($value !== null && isset($defaults[$key])) {
                        StorefrontCopyController::validatePlaceholders($key, $defaults[$key], $value);
                    }
                }
            }
            $section['enabled'] = (bool) $section['enabled'];
            unset($section['image'], $section['library_image'], $section['remove_image'], $section['mobile_library_image'], $section['remove_mobile_image']);

            return $section;
        }, $sections));
    }

    private static function prepareLinks(array $section, array $choices, array $prefixes, bool $requireLabel = true): array
    {
        foreach ($prefixes as $prefix) {
            $type = $section[$prefix.'_link_type'] ?? 'legacy';
            if (in_array($type, ['page', 'category', 'product', 'collection'], true)) {
                $ref = $section[$prefix.'_link_ref'] ?? '';
                if (! isset($choices[$type][$ref])) {
                    throw ValidationException::withMessages(['sections' => 'Select a destination from the matching records.']);
                }
                $section[$prefix.'_url'] = $choices[$type][$ref]['url'];
            }
            if ($type === 'none') {
                $section[$prefix.'_url'] = null;
            }
            $url = $section[$prefix.'_url'] ?? null;
            if (($type === 'external' && ! str_starts_with($url ?? '', 'https://'))
                || ($type === 'internal' && ! str_starts_with($url ?? '', '/') && ! str_starts_with($url ?? '', '#'))) {
                throw ValidationException::withMessages(['sections' => 'Enter a valid URL for the selected destination type.']);
            }
            if ($requireLabel && isset($section[$prefix.'_url']) && empty($section[$prefix.'_label'])) {
                throw ValidationException::withMessages(['sections' => 'Enter a button label for the selected destination.']);
            }
        }

        return $section;
    }

    public static function upgradeRepeatables(array $sections): array
    {
        return array_map(function (array $section): array {
            if (isset($section['cards'])) {
                return $section;
            }
            if ($section['type'] === 'gallery' && ! empty($section['gallery_paths'])) {
                $section['cards'] = [];
                foreach (array_values($section['gallery_paths']) as $index => $path) {
                    $section['cards'][] = [
                        'id' => 'image-'.($index + 1), 'title' => 'Gallery image '.($index + 1),
                        'image_path' => $path, 'enabled' => true,
                    ];
                }
            }
            if (in_array($section['type'], ['benefits', 'services', 'faq'], true) && ! empty($section['items'])) {
                $section['cards'] = [];
                foreach (preg_split('/\R/', $section['items']) as $index => $line) {
                    [$title, $description, $url] = array_pad(array_map(trim(...), explode('|', $line, 3)), 3, '');
                    if ($title === '' || $description === '') {
                        continue;
                    }
                    $section['cards'][] = [
                        'id' => 'item-'.($index + 1), 'title' => $title, 'description' => $description,
                        'button_url' => preg_match('~^/(?![/\\\\])[^\\\\\s]*$~D', $url) ? $url : null,
                        'enabled' => true,
                    ];
                }
            }

            return $section;
        }, $sections);
    }

    public static function discardUploads(array $uploads): void
    {
        Storage::disk('public')->delete($uploads);
    }
}
