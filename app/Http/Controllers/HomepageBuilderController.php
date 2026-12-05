<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Banner;
use App\Models\BuilderRevision;
use App\Models\Category;
use App\Models\HomepageLayout;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class HomepageBuilderController extends Controller
{
    public function edit(): View
    {
        $layout = HomepageLayout::query()->findOrFail(1);
        $sections = $layout->draftSections();
        $types = HomepageLayout::TYPES;
        $products = Product::query()->orderBy('name')->pluck('name', 'slug');
        $categories = Category::query()->orderBy('name')->pluck('name', 'slug');

        $history = BuilderRevision::query()->where('subject', 'homepage')->with('editor')->latest('id')->paginate(15);
        $liveSections = $layout->liveSections();
        $publishedRevision = $liveSections === null ? null : BuilderRevision::query()
            ->where('subject', 'homepage')->whereIn('action', ['publish', 'schedule'])
            ->latest('id')->lazy()->first(fn (BuilderRevision $entry): bool => $entry->content === $liveSections)?->id;

        $fallbacks = $this->fallbacks();
        $sections = $this->populateEditorial($sections, $fallbacks);

        return view('cms.homepage', compact('layout', 'sections', 'types', 'products', 'categories', 'history', 'publishedRevision', 'fallbacks'));
    }

    public function importBaseline(): bool
    {
        return DB::transaction(function (): bool {
            $layout = HomepageLayout::query()->lockForUpdate()->findOrFail(1);
            $fallbacks = $this->fallbacks();
            $sections = $layout->draftSections();
            $lastRevision = BuilderRevision::query()->where('subject', 'homepage')->latest('id')->first();
            if ($lastRevision?->action === 'import') {
                $defaultStudios = array_column($fallbacks['signature']['cards'], null, 'id');
                foreach ($sections as &$section) {
                    if ($section['type'] !== 'signature' || ! isset($section['cards'])) {
                        continue;
                    }
                    foreach ($section['cards'] as &$card) {
                        $default = $defaultStudios[$card['id']] ?? null;
                        if ($default && $card['title'] === ucfirst($card['id']) && empty($card['description']) && empty($card['button_label'])) {
                            $card = array_replace($card, array_intersect_key($default, array_flip(['title', 'description', 'button_label'])));
                        }
                    }
                    unset($card);
                }
                unset($section);
            }
            $sections = $this->populateEditorial($sections, $fallbacks);
            if ($sections == $layout->draft) {
                return false;
            }
            $layout->draft = $sections;
            $layout->revision++;
            $layout->save();
            BuilderRevision::query()->create(['subject' => 'homepage', 'action' => 'import', 'content' => $sections]);

            return true;
        });
    }

    public function previewState(Request $request): JsonResponse
    {
        abort_if($request->allFiles() !== [], 422);
        BuilderSections::decodeForm($request);
        $data = $request->validate(BuilderSections::rules());
        $sections = $data['sections'] ?? [];
        abort_if(collect($sections)->contains(fn (array $section): bool => str_starts_with($section['type'], 'native-')), 422);
        $uploads = [];
        $snapshot = BuilderSections::prepare($sections, HomepageLayout::query()->findOrFail(1)->draftSections(), $uploads, 'homepage');

        return BuilderPreviewState::store($request, 'homepage', $snapshot);
    }

    public function preview(Request $request): JsonResponse
    {
        $layout = HomepageLayout::query()->findOrFail(1);

        return response()->json(HomepageLayout::present(BuilderPreviewState::read($request, 'homepage') ?? $layout->draftSections()))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function update(Request $request): RedirectResponse
    {
        BuilderSections::decodeForm($request);
        $data = $request->validate([
            'intent' => ['required', Rule::in(['draft', 'preview', 'publish', 'schedule', 'unpublish', 'cancel-schedule'])],
            'scheduled_at' => ['nullable', 'required_if:intent,schedule', 'exclude_unless:intent,schedule', 'date_format:Y-m-d\TH:i', 'after:now'],
            'revision' => ['required', 'integer', 'min:0'],
            ...BuilderSections::rules(),
        ]);

        if (collect($data['sections'] ?? [])->contains(fn (array $section): bool => str_starts_with($section['type'], 'native-'))) {
            throw ValidationException::withMessages(['sections' => 'Choose a section supported by the homepage.']);
        }

        $uploads = [];
        try {
            DB::transaction(function () use ($request, $data, &$uploads): void {
                BuilderSections::lockMedia($data['sections'] ?? []);
                $layout = HomepageLayout::query()->lockForUpdate()->findOrFail(1);
                if ($layout->revision !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => 'Someone saved a newer version. Reload the builder before saving.']);
                }

                if (in_array($data['intent'], ['unpublish', 'cancel-schedule'], true)) {
                    $unpublish = $data['intent'] === 'unpublish';
                    if ($unpublish) {
                        $layout->published = null;
                        $layout->published_at = null;
                    } elseif ($layout->scheduled_at?->lte(now())) {
                        $layout->published = $layout->scheduled;
                        $layout->published_at = $layout->scheduled_at;
                    }
                    $layout->scheduled = null;
                    $layout->scheduled_at = null;
                    $layout->revision++;
                    $layout->save();
                    $this->log($request, $layout, $data['intent']);

                    return;
                }

                if (! BuilderRevision::query()->where('subject', 'homepage')->exists()) {
                    BuilderRevision::query()->create([
                        'subject' => 'homepage', 'action' => 'baseline',
                        'content' => $layout->liveSections() ?? HomepageLayout::defaults(),
                    ]);
                }
                $sections = BuilderSections::prepare($data['sections'] ?? [], $layout->draftSections(), $uploads, 'homepage');

                $layout->draft = $sections;
                $layout->revision++;
                if ($data['intent'] === 'publish') {
                    $layout->published = $sections;
                    $layout->published_at = now();
                    $layout->scheduled = null;
                    $layout->scheduled_at = null;
                } elseif ($data['intent'] === 'schedule') {
                    if ($layout->scheduled_at?->lte(now())) {
                        $layout->published = $layout->scheduled;
                        $layout->published_at = $layout->scheduled_at;
                    }
                    $layout->scheduled = $sections;
                    $layout->scheduled_at = Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], 'UTC');
                }
                $layout->save();
                BuilderRevision::query()->create([
                    'subject' => 'homepage', 'action' => $data['intent'],
                    'user_id' => $request->user()->id, 'content' => $sections,
                ]);
                $this->log($request, $layout, $data['intent']);
            });
        } catch (Throwable $error) {
            BuilderSections::discardUploads($uploads);

            throw $error;
        }

        if ($data['intent'] === 'preview') {
            return redirect()->away('/?preview=homepage');
        }

        return to_route('cms.homepage.edit')->with('notice', match ($data['intent']) {
            'publish' => 'Homepage published.',
            'schedule' => 'Homepage publication scheduled.',
            'unpublish' => 'Custom homepage unpublished. The original layout is live.',
            'cancel-schedule' => 'Homepage schedule cleared.',
            default => 'Homepage draft saved.',
        });
    }

    public function restore(Request $request, int $revision): RedirectResponse
    {
        $version = $request->validate(['revision' => ['required', 'integer']])['revision'];
        DB::transaction(function () use ($request, $revision, $version): void {
            $layout = HomepageLayout::query()->lockForUpdate()->findOrFail(1);
            if ($layout->revision !== (int) $version) {
                throw ValidationException::withMessages(['revision' => 'Reload the builder before restoring a revision.']);
            }
            $entry = BuilderRevision::query()->where('subject', 'homepage')->findOrFail($revision);
            $layout->draft = $entry->content;
            $layout->revision++;
            $layout->save();
            BuilderRevision::query()->create([
                'subject' => 'homepage', 'action' => 'restore',
                'user_id' => $request->user()->id, 'content' => $entry->content,
            ]);
            $this->log($request, $layout, 'restore');
        });

        return to_route('cms.homepage.edit')->with('notice', 'Revision restored to the draft.');
    }

    private function populateEditorial(array $sections, array $fallbacks): array
    {
        $owned = array_flip(['title', 'subtitle', 'description', 'button_label', 'button_url', 'secondary_label', 'secondary_url', 'cards', 'image_path', 'mobile_image_path', 'alt']);
        $sections = array_map(function (array $section) use ($fallbacks, $owned): array {
            $defaults = $fallbacks[$section['type']] ?? [];
            if ($section['type'] === 'services' && ! isset($section['cards']) && empty($section['items'])) {
                $section['display'] = 'link-strip';
            } elseif ($section['type'] === 'services') {
                unset($defaults['cards']);
            }
            if ($section['type'] === 'signature' && ($section['display'] ?? null) !== 'signature-groups') {
                $section['cards'] = [...($section['cards'] ?? $defaults['cards']), ...$defaults['feature_cards']];
                $section['display'] = 'signature-groups';
            }

            return array_replace(array_intersect_key($defaults, $owned), $section);
        }, $sections);
        $copy = array_replace(StorefrontCopyController::definitions(), DB::table('storefront_copy')->pluck('value', 'key')->all());

        return BuilderSections::upgradeRepeatables(BuilderSections::populateWording('homepage', $sections, $copy));
    }

    private function fallbacks(): array
    {
        $overrides = DB::table('storefront_copy')->pluck('value', 'key')->all();
        $copy = array_replace(StorefrontCopyController::definitions(), $overrides);
        $hero = Banner::query()->whereIn('placement', ['homepage', 'hero'])->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id')->first();
        $page = Page::query()->where('slug', 'homepage')->where('status', 'published')->where('published_at', '<=', now())->first();

        $studios = [];
        $visibleCategories = Category::visibleCategories()->keyBy('slug');
        foreach ([
            'handmade' => [['handmade-crochet', 'handmade'], '/shop?q=handmade', 'Handmade Studio', 'Crochet bags, flowers, bracelets, keychains and pipe cleaner crafts.', 'Explore handmade'],
            'personalise' => [['personalise', 'personalised-gifts'], '/shop?q=personalised', 'Personalisation Studio', 'Customised gifts, name-based keepsakes and accessories with a personal touch.', 'Explore personalisation'],
            'wedding-nikah' => [['wedding-nikah', 'wedding-and-nikah'], '/shop?q=wedding', 'Wedding & Nikah', 'Cards, certificates, favours and wedding crafts for the day you celebrate together.', 'Explore Wedding & Nikah'],
        ] as $id => [$slugs, $url, $title, $description, $label]) {
            $campaign = Banner::query()->where('placement', 'studio-'.$id)->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderBy('sort_order')->orderBy('id')->first();
            $category = collect($slugs)->map(fn (string $slug) => $visibleCategories->get($slug))->first(fn ($item) => $item !== null);
            $studios[] = [
                'id' => $id, 'title' => $copy['homepage.signature-'.$id.'-title'] ?? $title,
                'description' => $copy['homepage.signature-'.$id.'-description'] ?? $description,
                'button_label' => $copy['homepage.signature-'.$id.'-link'] ?? $label,
                'button_url' => $category ? '/categories/'.$category->slug : $url,
                'image_path' => $campaign?->image_path, 'enabled' => true,
                ...($category ? ['button_link_type' => 'category', 'button_link_ref' => 'category:'.$category->id] : []),
            ];
        }

        $services = [];
        foreach (['delivery' => '/shipping', 'returns' => '/returns', 'support' => '/contact'] as $id => $url) {
            $services[] = [
                'id' => $id, 'title' => $copy['homepage.'.$id.'-label'],
                'button_url' => $copy['links.home-'.$id] ?? $url, 'enabled' => true,
            ];
        }

        $features = [];
        foreach (['birthdays' => 'birthday', 'weddings' => 'wedding', 'eid' => 'eid', 'christmas' => 'christmas', 'graduation' => 'graduation', 'other-occasions' => 'gift'] as $id => $query) {
            $candidates = match ($id) {
                'weddings' => [$id, 'wedding-nikah', 'wedding-and-nikah'],
                'other-occasions' => [$id, 'gifts-occasions', 'gifts-and-occasions', 'gifts'],
                default => [$id],
            };
            $category = collect($candidates)->map(fn (string $slug) => $visibleCategories->get($slug))->first(fn ($item) => $item !== null);
            $features[] = [
                'id' => 'occasion-'.$id, 'role' => 'occasion', 'title' => $copy['homepage.occasion-'.$id] ?? ($id === 'eid' ? 'Eid' : ($id === 'christmas' ? 'Christmas' : ucfirst(str_replace('-', ' ', $id)))),
                'button_url' => $category ? '/categories/'.$category->slug : '/shop?q='.$query, 'enabled' => true,
                ...($category ? ['button_link_type' => 'category', 'button_link_ref' => 'category:'.$category->id] : []),
            ];
        }
        $budget = Banner::query()->where('placement', 'budget-10')->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id')->first();
        $features[] = [
            'id' => 'budget-feature', 'role' => 'budget', 'title' => $copy['homepage.gifts-under-10'],
            'button_label' => $copy['homepage.shop-gifts-under-10'], 'button_url' => $copy['links.under-ten'],
            'image_path' => $budget?->image_path, 'enabled' => true,
        ];
        $features[] = [
            'id' => 'family-story', 'role' => 'story', 'title' => $copy['homepage.family-made-title'],
            'description' => $copy['homepage.family-made-description'], 'button_label' => $copy['homepage.family-made-link'],
            'button_url' => $copy['links.brand-story'], 'enabled' => true,
        ];
        $promotion = Banner::query()->where('placement', 'promotion')->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id')->first();
        $legacySecondary = ! isset($overrides['homepage.explore-personalised']) && isset($overrides['homepage.browse-categories']);
        $personalised = $visibleCategories->get('personalise') ?? $visibleCategories->get('personalised-gifts');

        return [
            'hero' => [
                'title' => $page?->title ?? $overrides['homepage.good-taste'] ?? $hero?->title ?? $copy['homepage.good-taste'],
                'subtitle' => $copy['homepage.the-twentyfinds-edit'],
                'description' => $page?->content ?? $hero?->description ?? $copy['homepage.discover-fashion-homeware-and-everyday-essentials-worth'],
                'button_label' => $hero?->button_label ?? $copy['homepage.shop-all-finds'],
                'button_url' => $hero?->target_url ?? '/shop',
                'secondary_label' => $copy[$legacySecondary ? 'homepage.browse-categories' : 'homepage.explore-personalised'],
                'secondary_url' => $legacySecondary ? '#shop-by-category' : ($personalised ? '/categories/'.$personalised->slug : '/shop?q=personalised'),
                'image' => CmsController::imageUrl($hero?->image_path),
                ...array_filter([
                    'image_path' => CmsMediaController::assetPath($hero?->image_path),
                    'mobile_image_path' => CmsMediaController::assetPath($hero?->mobile_image_path),
                ]),
                'mobile_image' => CmsController::imageUrl($hero?->mobile_image_path),
            ],
            'services' => ['cards' => $services],
            'categories' => ['title' => $copy['homepage.shop-by-category']],
            'trending' => [
                'title' => $copy['homepage.trending-finds'],
                'subtitle' => $copy['homepage.in-the-spotlight'],
                'description' => $copy['homepage.trending-description'],
                'button_label' => $copy['homepage.browse-all-finds'],
                'button_url' => '/shop',
            ],
            'new-arrivals' => [
                'title' => $copy['homepage.new-arrivals'],
                'subtitle' => $copy['homepage.just-arrived'],
                'description' => $copy['homepage.fresh-finds-for-your-home-your-plans'],
                'button_label' => $copy['homepage.shop-new-arrivals'],
                'button_url' => '/shop?sort=new',
            ],
            'signature' => ['title' => $copy['homepage.signature-collections'], 'cards' => $studios, 'feature_cards' => $features],
            'offers' => [
                'title' => $promotion?->title ?? $copy['homepage.special-offers'],
                'subtitle' => $copy[$promotion ? 'homepage.a-little-more-for-a-little-less' : 'homepage.a-little-something-for-less'],
                'description' => $promotion?->description ?? $copy[$promotion ? 'homepage.explore-everyday-favourites-without-stretching-your-budget' : 'homepage.selected-finds-with-an-even-lovelier-price'],
                'button_label' => $promotion?->button_label ?? $copy[$promotion ? 'homepage.explore-deals' : 'homepage.view-all-offers'],
                'button_url' => $promotion?->target_url ?? '/shop?deals=1',
                'image' => CmsController::imageUrl($promotion?->image_path),
                ...array_filter([
                    'image_path' => CmsMediaController::assetPath($promotion?->image_path),
                    'mobile_image_path' => CmsMediaController::assetPath($promotion?->mobile_image_path),
                ]),
                'mobile_image' => CmsController::imageUrl($promotion?->mobile_image_path),
            ],
        ];
    }

    private function log(Request $request, HomepageLayout $layout, string $intent): void
    {
        [$event, $description] = match ($intent) {
            'publish' => ['published', 'Published homepage layout'],
            'schedule' => ['scheduled', 'Scheduled homepage publication'],
            'unpublish' => ['unpublished', 'Unpublished custom homepage layout'],
            'cancel-schedule' => ['cancelled', 'Cleared homepage publishing schedule'],
            'restore' => ['restored', 'Restored a homepage revision to draft'],
            default => ['saved', 'Saved homepage draft'],
        };

        ActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'subject_type' => $layout->getMorphClass(),
            'subject_id' => $layout->id,
            'event' => $event,
            'description' => $description,
        ]);
    }
}
