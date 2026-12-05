<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Page;
use App\Models\PageMetadata;
use App\Models\Product;
use App\Models\WebsiteProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CmsMetadataController extends Controller
{
    public function edit(Request $request): View
    {
        $path = $request->string('path')->trim()->limit(200)->toString() ?: '/';
        abort_unless(self::editable($path), 404);
        $metadata = PageMetadata::query()->where('path', $path)->first();
        $inventory = PageMetadata::query()->get()->keyBy('path');
        $q = strtolower($request->string('q')->trim()->toString());
        $filter = $request->string('filter')->toString();
        $counts = [];
        foreach (['title', 'description'] as $field) {
            $counts[$field] = $inventory->pluck($field)->filter()->map(fn ($value) => strtolower(trim($value)))->countBy();
        }
        $destinations = collect(BuilderDestinations::choices(published: true))->flatMap(array_values(...))
            ->concat(Category::upcomingCategories(Category::visibleCategories())->map(fn (Category $category): array => [
                'label' => $category->name.' (Coming Soon)', 'url' => '/categories/'.$category->slug, 'thin' => ! $category->hasLaunchEditorial(),
            ]))
            ->reject(fn (array $entry): bool => ! self::editable($entry['url']))->unique('url');
        $seoDefaults = $this->fallback($path, $destinations->firstWhere('url', $path)['label'] ?? $path);
        $routes = $destinations->map(function (array $entry) use ($inventory, $counts): array {
            $record = $inventory->get($entry['url']);
            $entry['missing'] = ! $record?->title || ! $record?->description;
            $entry['duplicate'] = collect(['title', 'description'])->contains(fn ($field) => $record?->$field
                && $counts[$field]->get(strtolower(trim($record->$field)), 0) > 1);
            $entry['excluded'] = ($entry['thin'] ?? false) || ($record && (! $record->allow_index || ! $record->sitemap));

            return $entry;
        })->filter(fn (array $entry): bool => ($q === '' || str_contains(strtolower($entry['label'].' '.$entry['url']), $q))
            && ($filter === '' || ! empty($entry[$filter])))->values();
        $defaultSocialImage = SiteConfigurationController::published('global')['social_image'] ?? null;

        return view('cms.metadata', compact('path', 'metadata', 'routes', 'q', 'filter', 'defaultSocialImage', 'seoDefaults'));
    }

    private function fallback(string $path, string $label): array
    {
        $copy = array_replace(StorefrontCopyController::definitions(), DB::table('storefront_copy')->pluck('value', 'key')->all());
        if ($path === '/') {
            $profile = WebsiteProfile::query()->find(1)?->published ?? [];

            return [
                'title' => $profile['seo_title'] ?? $copy['site.seo-title'] ?? $label,
                'description' => $profile['seo_description'] ?? $copy['site.seo-description'] ?? '',
            ];
        }
        $slug = basename(parse_url($path, PHP_URL_PATH));
        $slug = $path === '/shop?sort=new' ? 'new-in' : $slug;
        $record = match (true) {
            str_starts_with($path, '/products/') => Product::query()->where('slug', $slug)->first(),
            str_starts_with($path, '/categories/') => Category::query()->where('slug', $slug)->first(),
            default => Page::query()->where('slug', $slug)->where('status', 'published')->where('published_at', '<=', now())->first(),
        };

        return [
            'title' => $record?->meta_title ?? $record?->title ?? $record?->name ?? $copy[$slug.'.seo-title'] ?? $label,
            'description' => $record?->meta_description ?? $record?->description ?? $copy[$slug.'.seo-description'] ?? '',
        ];
    }

    public static function editable(string $path): bool
    {
        if (in_array($path, ['/shop?sort=new', '/shop?sort=bestsellers', '/shop?sort=trending', '/shop?deals=1'], true)) {
            return true;
        }

        return RedirectManagerController::localPath($path) === $path
            && ! in_array($path, ['/robots', '/sitemap', '/site-announcement', '/site-footer', '/pages/checkout'], true);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:200', function (string $attribute, string $value, $fail): void {
                if (! self::editable($value)) {
                    $fail('Choose a public storefront path.');
                }
            }],
            'title' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'og_title' => ['nullable', 'string', 'max:150'],
            'og_description' => ['nullable', 'string', 'max:255'],
            'og_image_upload' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
            'og_asset' => ['nullable', 'string', Rule::exists('media_details', 'path')],
            'product_structured_data' => ['sometimes', 'boolean'],
            'remove_og_image' => ['sometimes', 'boolean'],
            'canonical' => ['nullable', 'string', 'max:500', 'regex:~^(?:/(?!/)[^\\\\\s]*|https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:[/?#][^\\\\\s]*)?)$~D'],
            'allow_index' => ['required', 'boolean'],
            'allow_follow' => ['required', 'boolean'],
            'sitemap' => ['required', 'boolean'],
        ]);

        $upload = null;
        try {
            if (isset($data['og_image_upload'])) {
                $upload = $data['og_image_upload']->store('cms', 'public');
                if (! $upload) {
                    throw ValidationException::withMessages(['og_image_upload' => 'The image upload failed. Try again.']);
                }
                $data['og_image'] = $upload;
            } elseif (isset($data['og_asset'])) {
                $data['og_image'] = $data['og_asset'];
            } elseif ($data['remove_og_image'] ?? false) {
                $data['og_image'] = null;
            }
            unset($data['og_image_upload'], $data['remove_og_image'], $data['og_asset']);

            DB::transaction(function () use ($request, $data): void {
                if ($path = $data['og_image'] ?? null) {
                    $data['og_image'] = CmsMediaController::libraryImage($path);
                }
                $entry = PageMetadata::query()->updateOrCreate(['path' => $data['path']], $data);
                ActivityLog::query()->create([
                    'user_id' => $request->user()->id,
                    'subject_type' => $entry->getMorphClass(),
                    'subject_id' => $entry->id,
                    'event' => 'published',
                    'description' => 'Published SEO for '.$entry->path,
                ]);
            });
        } catch (Throwable $error) {
            if ($upload) {
                Storage::disk('public')->delete($upload);
            }
            throw $error;
        }

        return to_route('cms.metadata.edit', ['path' => $data['path']])->with('notice', 'SEO settings published.');
    }
}
