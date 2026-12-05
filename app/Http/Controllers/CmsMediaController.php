<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\BuilderRevision;
use App\Models\HomepageLayout;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CmsMediaController extends Controller
{
    public const PATH_PATTERN = '~^cms/[A-Za-z0-9]{40}\.(?:jpe?g|png|webp|ico)$~D';

    public const PICK_PATTERN = '~^(?:cms/[A-Za-z0-9]{40}\.(?:jpe?g|png|webp|ico)|storefront/[a-z0-9-]+\.webp)$~D';

    public const IMAGE_COLUMNS = [
        ['banners', 'image_path'], ['banners', 'mobile_image_path'],
        ['categories', 'image_path'], ['categories', 'banner_path'], ['categories', 'coming_soon_banner_path'],
        ['product_images', 'image_path'], ['testimonials', 'image_path'], ['page_metadata', 'og_image'],
    ];

    public function index(Request $request): View|JsonResponse
    {
        $search = $request->string('q')->trim()->limit(100)->toString();
        $extension = $request->string('type')->toString();
        $disk = Storage::disk('public');
        $details = DB::table('media_details')->get()->keyBy('path');
        $viewMode = $request->query('view') === 'list' ? 'list' : 'grid';
        $catalogue = $this->catalogueReferences();
        $sources = DB::table('media_sources')->get()->groupBy('asset_path');
        $importedSources = $sources->flatten(1)->pluck('source')->flip();
        $references = $this->references($catalogue);
        $paths = collect($disk->files('cms'))->filter(fn (string $path): bool => preg_match(self::PATH_PATTERN, $path) === 1)
            ->merge(array_filter(array_keys($catalogue), fn (string $path): bool => self::isStorefrontImage($path)
                && ! $importedSources->has(self::sourceName($path))))
            ->unique()
            ->filter(function (string $path) use ($extension, $search, $details, $sources): bool {
                if ($extension !== '' && $this->type($path) !== $extension) {
                    return false;
                }
                $meta = $details->get($path);
                $origin = $sources->get($path)?->pluck('source')->implode(' ') ?? '';
                $searchable = implode(' ', [$path, $meta->title ?? '', $meta->alt ?? '', $origin]);

                return $search === '' || str_contains(strtolower($searchable), strtolower($search));
            })
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $paths->forPage($page, 24)->values()->map(function (string $path) use ($disk, $details, $references, $sources): array {
            $uploaded = ! self::isStorefrontImage($path);
            $meta = $details->get($path);
            $dimensions = isset($meta->width, $meta->height) ? [$meta->width, $meta->height]
                : ($uploaded ? @getimagesizefromstring($disk->get($path)) : null);

            return [
                'id' => $path, 'path' => $path, 'url' => CmsController::imageUrl($path),
                'alt' => $meta->alt ?? null, 'title' => $meta->title ?? null,
                'sources' => $sources->get($path)?->pluck('source')->all() ?? [],
                'sha256' => $meta->sha256 ?? null,
                'placements' => array_values(array_unique($references[$path] ?? [])),
                'type' => $this->type($path), 'size' => $uploaded ? $disk->size($path) : null, 'dimensions' => $dimensions ?: null,
                'used' => isset($references[$path]), 'uploaded' => $uploaded,
                'canDelete' => $uploaded && ! isset($references[$path]) && $disk->lastModified($path) < now()->subHour()->timestamp,
            ];
        });
        $media = new LengthAwarePaginator($items, $paths->count(), 24, $page, [
            'path' => route('cms.media.index', [], false), 'query' => $request->only(['q', 'type', 'view']),
        ]);

        if ($request->expectsJson()) {
            return response()->json($media)->header('Cache-Control', 'private, no-store');
        }

        return view('cms.media', compact('media', 'search', 'extension', 'viewMode'));
    }

    public function upload(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'images' => ['required', 'array', 'max:8'],
            'images.*' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);
        if (collect($data['images'])->sum(fn (UploadedFile $file): int => (int) $file->getSize()) > 7 * 1024 * 1024) {
            throw ValidationException::withMessages(['images' => 'Upload up to 7 MB at a time.']);
        }
        $uploaded = [];
        try {
            foreach ($data['images'] as $image) {
                $uploaded[] = $this->store($image);
            }
        } catch (Throwable $error) {
            Storage::disk('public')->delete($uploaded);
            throw $error;
        }

        if ($request->expectsJson()) {
            return response()->json(array_map(fn (string $path): array => [
                'path' => $path, 'url' => CmsController::imageUrl($path),
            ], $uploaded), 201);
        }

        return to_route('cms.media.index')->with('notice', count($uploaded).' images uploaded.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'regex:'.self::PATH_PATTERN],
            'alt' => ['nullable', 'string', 'max:250'],
            'title' => ['nullable', 'string', 'max:150'],
            'replacement' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);
        $path = $data['path'];
        abort_unless(Storage::disk('public')->exists($path), 404);
        $replacement = isset($data['replacement']) ? $this->store($data['replacement']) : null;
        try {
            DB::transaction(function () use ($request, $path, $replacement, $data): void {
                self::libraryImage($path);
                if ($replacement !== null) {
                    foreach (self::IMAGE_COLUMNS as [$table, $column]) {
                        DB::table($table)->where($column, $path)->update([$column => $replacement]);
                    }
                    $layout = HomepageLayout::query()->lockForUpdate()->findOrFail(1);
                    foreach (['draft', 'published', 'scheduled'] as $column) {
                        if ($layout->$column !== null) {
                            $layout->$column = $this->replace($layout->$column, $path, $replacement);
                        }
                    }
                    if ($layout->isDirty()) {
                        $layout->revision++;
                        $layout->save();
                    }
                    Page::withTrashed()->whereNotNull('blocks')->whereRaw("JSON_SEARCH(blocks, 'one', ?) IS NOT NULL", [$path])
                        ->lockForUpdate()->get()->each(function (Page $page) use ($path, $replacement): void {
                            $page->blocks = $this->replace($page->blocks, $path, $replacement);
                            $page->save();
                        });
                    // Historical snapshots retain their original media. Refresh only the latest working snapshot.
                    $latestRevisions = BuilderRevision::query()->where('subject', 'like', 'page:%')
                        ->selectRaw('MAX(id)')->groupBy('subject');
                    BuilderRevision::query()->whereIn('id', $latestRevisions)->lockForUpdate()
                        ->each(function (BuilderRevision $revision) use ($path, $replacement): void {
                            $content = $revision->content;
                            $blocks = $this->replace($content['blocks'] ?? [], $path, $replacement);
                            if ($blocks !== ($content['blocks'] ?? [])) {
                                BuilderRevision::query()->create([
                                    'subject' => $revision->subject, 'user_id' => $revision->user_id,
                                    'action' => 'media', 'content' => [...$content, 'blocks' => $blocks],
                                ]);
                            }
                        });
                }
                $previousTitle = DB::table('media_details')->where('path', $path)->value('title');
                DB::table('media_details')->upsert([[
                    'path' => $replacement ?? $path, 'alt' => $data['alt'] ?? null,
                    'title' => array_key_exists('title', $data) ? $data['title'] : $previousTitle,
                ]], ['path'], ['alt', 'title']);
                ActivityLog::query()->create([
                    'user_id' => $request->user()->id,
                    'event' => $replacement ? 'replaced' : 'saved',
                    'description' => $replacement ? 'Replaced a media library image' : 'Updated image alt text',
                ]);
            });
        } catch (Throwable $error) {
            if ($replacement) {
                Storage::disk('public')->delete($replacement);
            }
            throw $error;
        }

        return to_route('cms.media.index')->with('notice', $replacement ? 'Image replaced in its existing placements.' : 'Image details saved.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $path = $request->validate(['path' => ['required', 'string', 'regex:'.self::PATH_PATTERN]])['path'];
        $disk = Storage::disk('public');
        DB::transaction(function () use ($disk, $path): void {
            self::libraryImage($path);
            if (isset($this->references()[$path]) || $disk->lastModified($path) >= now()->subHour()->timestamp) {
                throw ValidationException::withMessages(['path' => 'Only unused images uploaded more than one hour ago can be deleted.']);
            }
            if (! $disk->delete($path)) {
                throw ValidationException::withMessages(['path' => 'This image could not be deleted.']);
            }
            DB::table('media_details')->where('path', $path)->delete();
        });

        return to_route('cms.media.index')->with('notice', 'Unused image deleted.');
    }

    public static function sourceName(string $path): string
    {
        if (str_starts_with($path, 'storefront/')) {
            return substr($path, strlen('storefront'));
        }
        if (preg_match('~^(?:https?://[^/]+)?/(?:api/media|storage/cms)/([A-Za-z0-9]{40}\.(?:jpe?g|png|webp|ico))$~D', $path, $match)) {
            return 'cms/'.$match[1];
        }

        return $path;
    }

    public static function assetPath(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $sources = once(fn () => DB::table('media_sources')->pluck('asset_path', 'source'));

        return $sources->get(self::sourceName($path));
    }

    public static function libraryImage(string $path): string
    {
        $path = self::assetPath($path) ?? $path;
        if (self::isStorefrontImage($path)) {
            foreach (self::IMAGE_COLUMNS as [$table, $column]) {
                if (DB::table($table)->where($column, $path)->exists()) {
                    return $path;
                }
            }
        }
        if (! preg_match(self::PATH_PATTERN, $path)) {
            throw ValidationException::withMessages(['library_image' => 'Pick an existing media library image.']);
        }
        DB::table('media_details')->insertOrIgnore(['path' => $path]);
        DB::table('media_details')->where('path', $path)->lockForUpdate()->first();
        if (! Storage::disk('public')->exists($path)) {
            throw ValidationException::withMessages(['library_image' => 'Pick an existing media library image.']);
        }

        return $path;
    }

    private static function isStorefrontImage(string $path): bool
    {
        return preg_match('~^storefront/[a-z0-9-]+\.webp$~D', $path) === 1;
    }

    private function type(string $path): string
    {
        return pathinfo($path, PATHINFO_EXTENSION) === 'jpeg' ? 'jpg' : pathinfo($path, PATHINFO_EXTENSION);
    }

    private function store(UploadedFile $image): string
    {
        $path = $image->store('cms', 'public');
        if (! $path) {
            throw ValidationException::withMessages(['images' => 'The image upload failed. Try again.']);
        }

        return $path;
    }

    private function catalogueReferences(): array
    {
        $paths = [];
        foreach (self::IMAGE_COLUMNS as [$table, $column]) {
            foreach (DB::table($table)->whereNotNull($column)->distinct()->pluck($column) as $path) {
                $paths[$path][] = str($table)->replace('_', ' ')->headline()->toString();
            }
        }

        return $paths;
    }

    private function references(?array $catalogue = null): array
    {
        $paths = $catalogue ?? $this->catalogueReferences();
        $layout = HomepageLayout::query()->findOrFail(1);
        foreach (['draft', 'published', 'scheduled'] as $state) {
            foreach ($layout->$state ?? [] as $section) {
                foreach (HomepageLayout::mediaPaths($section) as $path) {
                    $paths[$path][] = 'Homepage '.$state;
                }
            }
        }
        foreach (Page::withTrashed()->whereNotNull('blocks')->lazyById() as $page) {
            foreach ($page->blocks as $section) {
                foreach (HomepageLayout::mediaPaths($section) as $path) {
                    $paths[$path][] = 'Page: '.$page->slug;
                }
            }
        }
        foreach (BuilderRevision::query()->lazyById() as $revision) {
            if (str_starts_with($revision->subject, 'storefront:')) {
                foreach (StorefrontBuilderContent::mediaPaths($revision->content) as $path) {
                    $paths[$path][] = 'Storefront builder revisions';
                }

                continue;
            }
            if (str_starts_with($revision->subject, 'site:email-tpl-') && ! empty($revision->content['logo'])) {
                $paths[$revision->content['logo']][] = 'Email template revisions';
            }
            foreach (['background_image', 'social_image'] as $field) {
                if (isset($revision->content[$field]) && str_starts_with($revision->subject, 'site:')) {
                    $paths[$revision->content[$field]][] = 'Website settings revisions';
                }
            }
            $sections = $revision->subject === 'homepage' ? $revision->content : ($revision->content['blocks'] ?? []);
            foreach ($sections as $section) {
                foreach (HomepageLayout::mediaPaths($section) as $path) {
                    $paths[$path][] = 'Saved revisions';
                }
            }
        }

        foreach (DB::table('media_sources')->cursor() as $source) {
            $legacy = str_starts_with($source->source, '/') ? 'storefront'.$source->source : $source->source;
            foreach ($paths[$legacy] ?? [] as $placement) {
                $paths[$source->asset_path][] = $placement;
            }
            $paths[$source->asset_path][] = 'Registered storefront image';
        }

        return $paths;
    }

    private function replace(array $blocks, string $path, string $replacement): array
    {
        return array_map(function (array $block) use ($path, $replacement): array {
            foreach (['image_path', 'mobile_image_path'] as $field) {
                if (($block[$field] ?? null) === $path) {
                    $block[$field] = $replacement;
                }
            }
            if (isset($block['gallery_paths'])) {
                $block['gallery_paths'] = array_map(fn (string $image): string => $image === $path ? $replacement : $image, $block['gallery_paths']);
            }

            foreach ($block['category_media'] ?? [] as $index => $entry) {
                if ($entry['path'] === $path) {
                    $block['category_media'][$index]['path'] = $replacement;
                }
            }

            foreach ($block['cards'] ?? [] as $index => $card) {
                foreach (['image_path', 'mobile_image_path'] as $field) {
                    if (($card[$field] ?? null) === $path) {
                        $block['cards'][$index][$field] = $replacement;
                    }
                }
            }

            return $block;
        }, $blocks);
    }
}
