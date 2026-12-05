<?php

namespace App\Http\Controllers;

use App\Models\BuilderRevision;
use App\Models\HomepageLayout;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReusableSectionController extends Controller
{
    public const TYPES = ['promotion', 'cta', 'content', 'rich-text', 'image-text'];

    public static function entries(bool $published = false)
    {
        $latest = BuilderRevision::query()->where('subject', 'like', 'site:section-%')
            ->when($published, fn ($query) => $query->where('action', 'published'))
            ->groupBy('subject')->selectRaw('MAX(id)');

        return BuilderRevision::query()->whereIn('id', $latest)->latest('id')->get()
            ->keyBy(fn (BuilderRevision $revision) => Str::after($revision->subject, 'site:section-'));
    }

    public function index()
    {
        $entries = self::entries();
        $published = self::entries(true);
        $usage = [];
        foreach (Page::query()->get() as $page) {
            $draft = BuilderRevision::query()->where('subject', 'page:'.$page->id)->latest('id')->first();
            foreach ([['Published', $page->status === 'published' ? $page->blocks : null], ['Draft', $draft && $draft->action !== 'publish' ? ($draft->content['blocks'] ?? []) : null]] as [$state, $blocks]) {
                self::addUsage($usage, $blocks ?? [], $page->title, $state);
            }
        }
        $home = HomepageLayout::query()->find(1);
        self::addUsage($usage, $home?->liveSections() ?? [], 'Homepage', 'Published');
        if ($home?->draft !== $home?->liveSections()) {
            self::addUsage($usage, $home?->draft ?? [], 'Homepage', 'Draft');
        }
        if ($home?->scheduled_at?->isFuture()) {
            self::addUsage($usage, $home->scheduled ?? [], 'Homepage', 'Scheduled');
        }

        return view('cms.reusable-sections', compact('entries', 'published', 'usage'));
    }

    private static function addUsage(array &$usage, array $blocks, string $title, string $state): void
    {
        foreach (array_unique(array_column($blocks, 'shared_section')) as $id) {
            if ($id) {
                $usage[$id][] = "$title ($state)";
            }
        }
    }

    public function edit(Request $request, ?string $id = null)
    {
        $types = array_intersect_key(HomepageLayout::TYPES, array_flip(self::TYPES));
        $moduleKey = $id ? 'section-'.$id : null;
        $history = $moduleKey ? SiteConfigurationController::history($moduleKey)->with('editor')->latest('id')->paginate(12) : null;
        $latest = $moduleKey ? SiteConfigurationController::history($moduleKey)->latest('id')->first() : null;
        abort_if($id && ! $latest, 404);
        $type = $request->query('type', 'content');
        abort_unless(is_string($type) && isset($types[$type]), 404);
        $sections = [$latest?->content['blocks'][0] ?? ['id' => 'reusable-section', 'type' => $type, 'enabled' => true]];
        $types = array_intersect_key($types, [$sections[0]['type'] => true]);
        $published = $moduleKey ? SiteConfigurationController::history($moduleKey)->where('action', 'published')->latest('id')->value('id') : null;

        return view('cms.reusable-section', compact('id', 'types', 'sections', 'history', 'latest', 'published') + [
            'products' => collect(), 'categories' => collect(), 'fallbacks' => [],
        ]);
    }

    public function save(Request $request, ?string $id = null)
    {
        BuilderSections::decodeForm($request);
        if ($request->filled('capture')) {
            $request->merge(['sections' => array_values(array_filter((array) $request->input('sections', []),
                fn ($section) => is_array($section) && ($section['id'] ?? null) === $request->input('capture')))]);
        }
        $data = $request->validate(array_replace(BuilderSections::rules(), [
            'sections' => ['required', 'array', 'size:1'],
            'sections.*.type' => ['required', Rule::in(self::TYPES)],
            'sections.*.shared_section' => ['prohibited'],
            'intent' => ['required', Rule::in(['draft', 'publish'])],
            'revision' => ['required', 'integer', 'min:0'],
        ]));
        $new = $id === null;
        $id ??= (string) Str::ulid();
        $uploads = [];
        try {
            DB::transaction(function () use ($request, $id, $new, $data, &$uploads): void {
                $module = 'section-'.$id;
                SiteConfigurationController::assertVersion($module, (int) $data['revision']);
                $previous = SiteConfigurationController::history($module)->latest('id')->first();
                abort_if(! $new && ! $previous, 404);
                BuilderSections::lockMedia($data['sections']);
                $blocks = BuilderSections::prepare($data['sections'], $previous?->content['blocks'] ?? [], $uploads, $module);
                SiteConfigurationController::record($module, $data['intent'] === 'publish' ? 'published' : 'saved', ['blocks' => $blocks], $request);
            });
        } catch (\Throwable $error) {
            BuilderSections::discardUploads($uploads);
            throw $error;
        }

        if ($request->expectsJson()) {
            return response()->json(['url' => route('cms.reusable.edit', $id)]);
        }

        return to_route('cms.reusable.edit', $id)->with('notice', $data['intent'] === 'publish' ? 'Shared section published.' : 'Section draft saved.');
    }

    public function duplicate(Request $request, string $id)
    {
        $original = SiteConfigurationController::history('section-'.$id)->latest('id')->firstOrFail();
        $copy = (string) Str::ulid();
        DB::transaction(function () use ($request, $original, $copy): void {
            $snapshot = $original->content;
            $section = &$snapshot['blocks'][0];
            $section['title'] = Str::limit(($section['title'] ?? null) ?: HomepageLayout::TYPES[$section['type']], 143, '').' (copy)';
            SiteConfigurationController::record('section-'.$copy, 'saved', $snapshot, $request);
        });

        return to_route('cms.reusable.edit', $copy)->with('notice', 'Section duplicated as a draft.');
    }

    public function restore(Request $request, string $id, int $revision)
    {
        $version = $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];
        DB::transaction(function () use ($request, $id, $revision, $version): void {
            $module = 'section-'.$id;
            SiteConfigurationController::assertVersion($module, (int) $version);
            $entry = SiteConfigurationController::history($module)->findOrFail($revision);
            SiteConfigurationController::record($module, 'restored', $entry->content, $request);
        });

        return to_route('cms.reusable.edit', $id)->with('notice', 'Revision restored as a draft.');
    }

    public static function linked(string $id): array
    {
        $block = SiteConfigurationController::published('section-'.$id)['blocks'][0] ?? null;
        if ($block === null) {
            throw ValidationException::withMessages(['sections' => 'Select a published reusable section.']);
        }

        return $block;
    }
}
