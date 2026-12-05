<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Banner;
use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\Faq;
use App\Models\HomepageLayout;
use App\Models\Page;
use App\Models\Product;
use App\Models\WebsiteProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PageBuilderController extends Controller
{
    private const NATIVE_SECTIONS = [
        'shop' => ['hero', 'catalogue'],
        'checkout' => ['checkout-content'],
        'new-in' => ['hero', 'catalogue'],
        'about' => ['hero', 'story', 'collections', 'guides', 'about-note'],
        'contact' => ['hero', 'contact-form', 'contact-help'],
        'partner-with-us' => ['hero', 'contact-form'],
        'faq' => ['hero', 'body', 'support'],
        'shipping' => ['hero', 'policy-note', 'body', 'policy-1', 'policy-2', 'policy-3', 'policy-4', 'support'],
        'returns' => ['hero', 'policy-note', 'body', 'policy-1', 'policy-2', 'policy-3', 'policy-4', 'support'],
        'privacy' => ['hero', 'policy-note', 'body', 'policy-1', 'policy-2', 'policy-3', 'policy-4', 'policy-cta'],
        'terms' => ['hero', 'policy-note', 'body', 'policy-1', 'policy-2', 'policy-3', 'policy-4', 'policy-cta'],
        'our-handmade-story' => ['hero', 'catalogue', 'body', 'policy-1', 'policy-2', 'related'],
        'personalisation' => ['hero', 'catalogue', 'body', 'policy-1', 'policy-2', 'related'],
        'wedding-nikah' => ['hero', 'catalogue', 'body', 'policy-1', 'policy-2', 'related'],
    ];

    public static function path(string $slug): string
    {
        return CmsPageIndexController::BUILT_IN[$slug][1] ?? '/pages/'.$slug;
    }

    public static function previewPath(string $slug): string
    {
        $path = self::path($slug);

        return $path.(str_contains($path, '?') ? '&' : '?').'preview=builder';
    }

    public static function protected(string $slug): bool
    {
        return isset(CmsPageIndexController::BUILT_IN[$slug]) || in_array($slug, ['site-announcement', 'site-footer'], true);
    }

    public function edit(HomepageBuilderController $homepage, ?string $slug = null): View
    {
        if ($slug === 'homepage') {
            return $homepage->edit();
        }

        $page = $slug === null ? null : $this->page($slug);
        $latest = $page?->exists ? $this->history($page)->latest('id')->first() : null;
        $draft = $latest?->content ?? $this->snapshot($page);
        $history = $page?->exists ? $this->history($page)->with('editor')->latest('id')->paginate(15) : null;
        $publishedRevision = $page?->exists ? $this->history($page)->where('action', 'publish')->latest('id')->value('id') : null;
        $products = Product::query()->orderBy('name')->pluck('name', 'slug');
        $categories = Category::query()->orderBy('name')->pluck('name', 'slug');
        $sections = $this->editableSections($draft['blocks'] ?? [], $page?->slug);
        $fallbacks = [];
        if ($page) {
            $sections = $this->populateNative($page->slug, $sections, $draft);
            $placements = ['native-hero' => $page->slug];
            if ($page->slug === 'about') {
                $placements['native-collections'] = 'about-fashion';
            }
            foreach ($placements as $type => $placement) {
                $banner = Banner::query()->where('placement', $placement)->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->orderBy('sort_order')->orderBy('id')->first();
                $fallbacks[$type] = [
                    'image' => CmsController::imageUrl($banner?->image_path),
                    'mobile_image' => CmsController::imageUrl($banner?->mobile_image_path),
                ];
            }
        }
        $sections = BuilderSections::upgradeRepeatables($this->populateCollage($page?->slug, $sections));
        $types = array_diff_key(HomepageLayout::TYPES, array_flip(['services', 'signature', 'offers', 'categories', 'trending', 'new-arrivals']));

        if ($page?->slug === 'faq') {
            $types['native-body'] = 'FAQ questions and answers';
        }

        return view('cms.page-builder', compact('page', 'draft', 'latest', 'history', 'publishedRevision', 'sections', 'types', 'products', 'categories', 'fallbacks'));
    }

    public function update(Request $request, ?string $slug = null): RedirectResponse
    {
        BuilderSections::decodeForm($request);
        $data = $request->validate([
            'intent' => ['required', Rule::in(['draft', 'preview', 'publish'])],
            'revision' => ['required', 'integer', 'min:0'],
            'slug' => $slug === null ? ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', 'max:120', Rule::unique('pages')] : ['exclude'],
            'title' => ['required', 'string', 'max:180'],
            'content' => ['nullable', 'string', 'max:30000'],
            'layout' => ['nullable', Rule::in(['standard', 'wide'])],
            ...BuilderSections::rules(),
        ]);
        if ($slug === null && self::protected($data['slug'])) {
            throw ValidationException::withMessages(['slug' => 'This slug is reserved for a system page.']);
        }

        $uploads = [];
        try {
            $page = DB::transaction(function () use ($request, $data, $slug, &$uploads): Page {
                BuilderSections::lockMedia($data['sections'] ?? []);
                $page = $slug === null
                    ? new Page(['slug' => $data['slug'], 'title' => $data['title'], 'status' => 'draft'])
                    : $this->page($slug, lock: true);
                $existing = $page->exists;
                if (! $existing) {
                    $page->save();
                }
                $previous = $this->history($page)->latest('id')->first();
                if ((int) ($previous?->id ?? 0) !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => 'Someone saved a newer version. Reload the builder before saving.']);
                }
                if ($existing && $previous === null) {
                    $this->record($page, $this->snapshot($page), 'baseline');
                }

                $this->validateNative($page->slug, $data['sections'] ?? []);

                $snapshot = [
                    'title' => $data['title'],
                    'content' => $data['content'] ?? null,
                    'layout' => $data['layout'] ?? null,
                    'blocks' => BuilderSections::prepare($data['sections'] ?? [], $previous?->content['blocks'] ?? $page->blocks ?? [], $uploads, $page->slug),
                ];
                $this->record($page, $snapshot, $data['intent'], $request->user()->id);
                if ($data['intent'] === 'publish') {
                    $page->update([...$snapshot, 'status' => 'published', 'published_at' => now()]);
                }

                return $page;
            });
        } catch (Throwable $error) {
            BuilderSections::discardUploads($uploads);
            throw $error;
        }

        if ($data['intent'] === 'preview') {
            return redirect()->away(self::previewPath($page->slug));
        }

        return to_route('cms.builder.edit', $page->slug)->with('notice', $data['intent'] === 'publish' ? 'Page published.' : 'Page draft saved.');
    }

    public function previewState(Request $request, string $slug): JsonResponse
    {
        $page = $this->page($slug);
        abort_if($request->allFiles() !== [], 422);
        BuilderSections::decodeForm($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'content' => ['nullable', 'string', 'max:30000'],
            'layout' => ['nullable', Rule::in(['standard', 'wide'])],
            ...BuilderSections::rules(),
        ]);
        $this->validateNative($slug, $data['sections'] ?? []);
        $previous = $page->exists ? $this->history($page)->latest('id')->first()?->content['blocks'] ?? $page->blocks ?? [] : [];
        $uploads = [];
        $snapshot = [
            'title' => $data['title'], 'content' => $data['content'] ?? null, 'layout' => $data['layout'] ?? null,
            'blocks' => BuilderSections::prepare($data['sections'] ?? [], $previous, $uploads, $slug),
        ];

        return BuilderPreviewState::store($request, $slug, $snapshot);
    }

    public function preview(Request $request, string $slug): JsonResponse
    {
        $page = $this->page($slug);
        if (($snapshot = BuilderPreviewState::read($request, $slug)) !== null) {
            $page->fill($snapshot);
        } elseif ($page->exists && ($revision = $this->history($page)->latest('id')->first())) {
            $page->fill($revision->content);
        } elseif (! $page->exists || $page->status === 'published') {
            return response()->json(null)->header('Cache-Control', 'private, no-store');
        }

        return response()->json(StorefrontController::pageData($page))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function restore(Request $request, string $slug, int $revision): RedirectResponse
    {
        $version = $request->validate(['revision' => ['required', 'integer']])['revision'];
        DB::transaction(function () use ($request, $slug, $revision, $version): void {
            $page = $this->page($slug, lock: true);
            abort_unless($page->exists, 404);
            $history = $this->history($page);
            if ((int) (clone $history)->latest('id')->value('id') !== (int) $version) {
                throw ValidationException::withMessages(['revision' => 'Reload the builder before restoring a revision.']);
            }
            $entry = $history->findOrFail($revision);
            $this->record($page, $entry->content, 'restore', $request->user()->id);
        });

        return to_route('cms.builder.edit', $slug)->with('notice', 'Revision restored to the draft.');
    }

    public function duplicate(Request $request, string $slug): RedirectResponse
    {
        $copy = DB::transaction(function () use ($request, $slug): Page {
            $source = $this->page($slug, lock: true);
            abort_unless($source->exists && ! self::protected($slug), 404);
            $draft = $this->history($source)->latest('id')->first()?->content ?? $this->snapshot($source);
            $draft['title'] = Str::limit($draft['title'], 172, '').' (copy)';
            $copy = $source->replicate();
            $copy->fill([
                ...$draft, 'slug' => Str::limit($slug, 103, '').'-copy-'.Str::lower(Str::random(8)),
                'status' => 'draft', 'published_at' => null,
            ])->save();
            $this->record($copy, $draft, 'duplicate', $request->user()->id);

            return $copy;
        });

        return to_route('cms.builder.edit', $copy->slug)->with('notice', 'Draft copy created.');
    }

    private function page(string $slug, bool $lock = false): Page
    {
        abort_if(in_array($slug, ['homepage', 'site-announcement', 'site-footer'], true), 404);
        $page = Page::query()->where('slug', $slug)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        if ($page) {
            return $page;
        }
        abort_unless(isset(CmsPageIndexController::BUILT_IN[$slug]), 404);

        return new Page(['slug' => $slug, 'title' => CmsPageIndexController::BUILT_IN[$slug][0], 'status' => 'draft']);
    }

    private function history(Page $page): Builder
    {
        return BuilderRevision::query()->where('subject', 'page:'.$page->id);
    }

    private function snapshot(?Page $page): array
    {
        return [
            'title' => $page?->title ?? '',
            'content' => $page?->content,
            'layout' => $page?->layout,
            'blocks' => $page?->blocks ?? [],
        ];
    }

    public function importBaseline(string $slug): bool
    {
        return DB::transaction(function () use ($slug): bool {
            if (Page::onlyTrashed()->where('slug', $slug)->exists()) {
                return false;
            }
            $page = $this->page($slug, lock: true);
            $latest = $page->exists ? $this->history($page)->latest('id')->first() : null;
            if ($page->exists && $latest === null) {
                $this->record($page, $this->snapshot($page), 'baseline');
            }
            $snapshot = $latest?->content ?? $this->snapshot($page);
            $sections = $this->populateNative($slug, $this->editableSections($snapshot['blocks'] ?? [], $slug), $snapshot);
            $placements = ['native-hero' => $slug, ...($slug === 'about' ? ['native-collections' => 'about-fashion'] : [])];
            foreach ($sections as &$section) {
                $placement = $placements[$section['type']] ?? null;
                if ($placement === null) {
                    continue;
                }
                $banner = Banner::query()->where('placement', $placement)->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->orderBy('sort_order')->orderBy('id')->first();
                foreach (['image_path', 'mobile_image_path'] as $key) {
                    $path = $banner?->$key;
                    if (! array_key_exists($key, $section) && $path && preg_match(CmsMediaController::PICK_PATTERN, $path)) {
                        $section[$key] = $path;
                    }
                }
            }
            unset($section);
            $sections = BuilderSections::upgradeRepeatables($this->populateCollage($slug, $sections));
            if ($latest && $sections == ($snapshot['blocks'] ?? [])) {
                return false;
            }
            if (! $page->exists) {
                $page->save();
            }
            $this->record($page, [...$snapshot, 'blocks' => $sections], 'import');

            return true;
        });
    }

    private function editableSections(array $blocks, ?string $slug): array
    {
        $sections = array_map(fn (array $block): array => [
            ...$block,
            'type' => $block['type'] ?? 'legacy',
            'enabled' => $block['enabled'] ?? true,
            ...(! array_key_exists('description', $block) && isset($block['body']) ? ['description' => $block['body']] : []),
        ], $blocks);
        $known = $this->nativeTypes($slug);
        if ($slug === 'about') {
            $sections = array_map(fn (array $section): array => $section['type'] === 'native-body'
                ? [...$section, 'id' => 'native-story', 'type' => 'native-story'] : $section, $sections);
        }
        if ($slug === 'contact') {
            $sections = array_map(fn (array $section): array => $section['type'] === 'native-contact'
                ? [...$section, 'id' => 'native-contact-form', 'type' => 'native-contact-form'] : $section, $sections);
        }
        $missing = array_diff($known, array_column($sections, 'type'));
        $defaults = array_map(fn (string $type): array => [
            'id' => $type, 'type' => $type, 'enabled' => true,
        ], $missing);

        return count($missing) === count($known) ? [...$defaults, ...$sections] : [...$sections, ...$defaults];
    }

    private function populateNative(string $slug, array $sections, array $draft): array
    {
        $copy = array_replace(StorefrontCopyController::definitions(),
            DB::table('storefront_copy')->pluck('value', 'key')->all());
        $fields = config('builder-content.'.$slug, []);
        $defaults = [];
        foreach ($fields as $type => $settings) {
            foreach ($settings as $field => $keys) {
                $parts = array_map(fn (string $key): string => $copy[$key] ?? '', (array) $keys);
                $defaults[$type][$field] = trim(implode($field === 'description' ? "\n\n" : ' ', $parts));
            }
        }
        if ($slug === 'contact') {
            $profile = WebsiteProfile::query()->find(1)?->published ?? [];
            $defaults['native-contact-help'] = array_intersect_key($profile, array_flip(['email', 'phone', 'address', 'hours']))
                + ($defaults['native-contact-help'] ?? []);
        }
        if ($slug === 'contact') {
            $defaults['native-contact-help']['button_label'] = $copy['contact.whatsapp'];
            $defaults['native-contact-help']['cards'] = [];
            foreach (['browse-faqs' => 'faq', 'delivery-information' => 'shipping', 'returns-information' => 'returns'] as $id => $target) {
                $defaults['native-contact-help']['cards'][] = [
                    'id' => $id, 'title' => $copy['contact.'.$id] ?? CmsPageIndexController::BUILT_IN[$target][0],
                    'button_url' => $copy['links.contact-'.$id] ?? self::path($target), 'enabled' => true,
                ];
            }
        }
        $guideSlugs = ['our-handmade-story', 'personalisation', 'wedding-nikah'];
        if (in_array($slug, $guideSlugs, true)) {
            $defaults['native-related']['title'] = $copy['content.explore-more-collections'];
            $defaults['native-related']['cards'] = [];
            $defaults['native-hero']['secondary_label'] = $copy[$slug.'.ask'] ?? 'Ask about this collection';
            $defaults['native-hero']['secondary_url'] = '/contact?collection='.$slug.'#contact-message-title';
            $defaults['native-catalogue']['title'] = $copy[$slug.'.shop-title'] ?? 'Shop the collection';
            $options = config('builder-guide-links.'.$slug);
            $category = Category::visibleCategories()->first(fn (Category $item): bool => in_array($item->slug, $options['categories']));
            $defaults['native-catalogue']['cards'] = [];
            foreach ($options['items'] as $query => [$title, $fallback]) {
                $id = Str::slug($query);
                $params = ['q' => $category ? $query : $fallback];
                if ($category) {
                    $params['category'] = $category->slug;
                }
                $defaults['native-catalogue']['cards'][] = [
                    'id' => $id, 'title' => $copy[$slug.'.browse-'.$id] ?? $title,
                    'button_url' => '/shop?'.http_build_query($params), 'enabled' => true,
                ];
            }
            foreach (array_diff($guideSlugs, [$slug]) as $guide) {
                $defaults['native-related']['cards'][] = [
                    'id' => $guide, 'title' => $copy['about.guide-'.$guide] ?? CmsPageIndexController::BUILT_IN[$guide][0],
                    'button_link_type' => 'collection', 'button_link_ref' => 'system:'.$guide, 'enabled' => true,
                ];
            }
        }
        $support = [
            'faq' => [
                'contact' => ['faq.drop-us-a-note', 'faq-contact'],
                'shipping' => ['footer.link-shipping', 'faq-shipping'],
                'returns' => ['footer.link-returns', 'faq-returns'],
            ],
            'shipping' => [
                'contact' => ['content.contact-us', 'shipping-contact'],
                'returns' => ['shipping.returns-link', 'shipping-returns'],
            ],
            'returns' => [
                'faq' => ['returns.faq-link', 'returns-faq'],
                'contact' => ['content.contact-us', 'returns-contact'],
            ],
        ];
        if (isset($support[$slug])) {
            $defaults['native-support']['cards'] = [];
            foreach ($support[$slug] as $target => [$label, $link]) {
                $defaults['native-support']['cards'][] = [
                    'id' => $target, 'title' => $copy[$label] ?? CmsPageIndexController::BUILT_IN[$target][0],
                    'button_url' => $copy['links.'.$link] ?? self::path($target), 'enabled' => true,
                ];
            }
            $defaults['native-support']['title'] = $copy[$slug === 'faq' ? 'faq.still-curious' : 'content.more-help'];
        }
        $notices = [
            'shipping' => 'shipping.draft-information-for-the-storefront-preview-no',
            'returns' => 'returns.draft-information-for-the-storefront-preview-no',
            'privacy' => 'privacy.this-is-placeholder-content-not-a-final',
            'terms' => 'terms.placeholder-content-only-final-terms-require-review',
        ];
        if (isset($notices[$slug])) {
            $defaults['native-policy-note']['description'] = $copy[$notices[$slug]] ?? '';
        }
        if (in_array($slug, ['privacy', 'terms'], true)) {
            $defaults['native-policy-cta'] = [
                'title' => $copy['content.find-the-good-stuff'], 'subtitle' => $copy['content.fancy-a-little-browse'],
                'button_label' => $copy['content.shop-all'], 'button_url' => $copy['links.content-shop'] ?? '/shop',
            ];
        }
        if ($slug === 'about') {
            $stationery = Banner::query()->where('placement', 'about-stationery')->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->orderBy('sort_order')->orderBy('id')->value('image_path');
            if ($stationery && preg_match(CmsMediaController::PICK_PATTERN, $stationery)) {
                $defaults['native-collections']['gallery_paths'] = [$stationery];
                $defaults['native-collections']['secondary_alt'] = DB::table('media_details')->where('path', $stationery)->value('alt');
            }
            $defaults['native-collections']['cards'] = [];
            foreach (['fashion', 'jewellery', 'stationery', 'personalised'] as $id) {
                $defaults['native-collections']['cards'][] = [
                    'id' => $id, 'title' => $copy['about.shop-'.$id] ?? ucfirst($id),
                    'button_url' => '/shop?q='.$id, 'enabled' => true,
                ];
            }
            $defaults['native-guides']['cards'] = array_map(fn (string $guide): array => [
                'id' => $guide, 'title' => $copy['about.guide-'.$guide] ?? CmsPageIndexController::BUILT_IN[$guide][0],
                'enabled' => true, 'button_link_type' => 'collection', 'button_link_ref' => 'system:'.$guide,
            ], ['our-handmade-story', 'personalisation', 'wedding-nikah']);
            $defaults['native-hero']['button_url'] = $copy['links.about-shop'] ?? '/shop';
        }
        if ($draft['content'] !== null && isset($defaults['native-hero'])) {
            $defaults['native-hero']['title'] = $draft['title'];
            $defaults['native-hero']['description'] = $draft['content'];
        }

        // Earlier imports copied shared FAQs into a text field. Remove that snapshot
        // only if it still matches the shared records.
        if ($slug === 'faq') {
            $sharedItems = Faq::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Faq $faq): string => trim(preg_replace('/[|\r\n]+/', ' ', $faq->question)).' | '.trim(preg_replace('/[|\r\n]+/', ' ', $faq->answer)))
                ->implode("\n");
            foreach ($sections as &$section) {
                if ($section['type'] === 'native-body' && ! isset($section['cards']) && ($section['items'] ?? null) === $sharedItems) {
                    unset($section['items']);
                }
            }
            unset($section);
        }

        $sections = array_map(function (array $section) use ($defaults): array {
            $fallback = $defaults[$section['type']] ?? [];
            if ($section['type'] === 'native-collections' && ($section['display'] ?? null) !== 'collage-cards' && empty($section['gallery_paths']) && isset($fallback['gallery_paths'])) {
                // An empty secondary image traditionally meant to use the active campaign image.
                $section['gallery_paths'] = $fallback['gallery_paths'];
            }

            if (($section['display'] ?? null) === 'collage-cards') {
                unset($fallback['gallery_paths'], $fallback['secondary_alt']);
            }

            return array_replace($fallback, $section);
        }, $sections);

        return BuilderSections::populateWording($slug, $sections, $copy);
    }

    private function populateCollage(?string $slug, array $sections): array
    {
        if ($slug !== 'about') {
            return $sections;
        }

        foreach ($sections as &$section) {
            if ($section['type'] !== 'native-collections' || ($section['display'] ?? null) === 'collage-cards') {
                continue;
            }

            $campaign = Banner::query()->where('placement', 'about-fashion')->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderBy('sort_order')->orderBy('id')->first();
            $paths = [
                'collage-fashion' => [
                    'Fashion collage', $section['image_path'] ?? $campaign?->image_path,
                    $section['mobile_image_path'] ?? $campaign?->mobile_image_path, $section['alt'] ?? null,
                ],
                'collage-stationery' => [
                    'Stationery collage', $section['gallery_paths'][0] ?? null,
                    null, $section['secondary_alt'] ?? null,
                ],
            ];
            $section['cards'] ??= [];
            foreach ($paths as $id => [$title, $path, $mobile, $alt]) {
                if ($path && preg_match(CmsMediaController::PICK_PATTERN, $path)) {
                    $section['cards'][] = [
                        'id' => $id, 'role' => 'collage', 'title' => $title,
                        'image_path' => $path, 'mobile_image_path' => $mobile && preg_match(CmsMediaController::PICK_PATTERN, $mobile) ? $mobile : null,
                        'alt' => $alt, 'enabled' => true,
                    ];
                }
            }
            $section['display'] = 'collage-cards';
        }
        unset($section);

        return $sections;
    }

    private function validateNative(string $slug, array $sections): void
    {
        $native = $this->nativeTypes($slug);
        foreach ($sections as $section) {
            if (str_starts_with($section['type'], 'native-')
                && (! in_array($section['type'], $native, true) || $section['id'] !== $section['type'])) {
                throw ValidationException::withMessages(['sections' => 'This template does not support that built-in section.']);
            }
        }
    }

    private function nativeTypes(?string $slug): array
    {
        return array_map(fn (string $key): string => 'native-'.$key, self::NATIVE_SECTIONS[$slug] ?? []);
    }

    private function record(Page $page, array $content, string $action, ?int $userId = null): void
    {
        BuilderRevision::query()->create([
            'subject' => 'page:'.$page->id, 'content' => $content, 'action' => $action, 'user_id' => $userId,
        ]);
        if ($userId !== null) {
            ActivityLog::query()->create([
                'user_id' => $userId, 'subject_type' => $page->getMorphClass(), 'subject_id' => $page->id,
                'event' => $action, 'description' => ucfirst($action).' page '.$page->slug,
            ]);
        }
    }
}
