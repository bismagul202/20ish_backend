<?php

namespace App\Http\Controllers;

use App\Models\BuilderRevision;
use App\Models\WebsiteProfile;
use App\Services\BusinessEmailService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteConfigurationController extends Controller
{
    public static function history(string $module): Builder
    {
        return BuilderRevision::query()->where('subject', 'site:'.$module);
    }

    public static function published(string $module): array
    {
        return self::history($module)->where('action', 'published')->latest('id')->first()?->content ?? [];
    }

    public function edit(string $module): View
    {
        $latest = self::history($module)->latest('id')->first();
        $settings = $latest?->content ?? self::defaults($module);
        $version = $latest?->id ?? 0;
        $publishedRevision = self::history($module)->where('action', 'published')->latest('id')->value('id');
        $history = self::history($module)->with('editor')->latest('id')->paginate(12);
        $restoreUrl = fn (int $id): string => route('cms.website.configuration.restore', [$module, $id]);
        $fields = config('site-appearance');
        $builderTitle = $module === 'appearance' ? 'Appearance' : 'Global website settings';
        $publicationStatus = $version ? ($publishedRevision === $version ? 'Published' : 'Draft') : 'Storefront defaults';

        return view('cms.site-configuration', compact('settings', 'module', 'version', 'publishedRevision', 'history', 'restoreUrl', 'fields', 'builderTitle', 'publicationStatus'));
    }

    private static function defaults(string $module): array
    {
        if ($module === 'appearance') {
            $legacy = WebsiteProfile::query()->find(1)?->published ?? [];

            return array_filter([
                'primary' => $legacy['primary_color'] ?? null,
                'secondary' => $legacy['secondary_color'] ?? null,
                'body_font' => $legacy['font'] ?? null,
            ]);
        }

        return [];
    }

    public function save(Request $request, string $module): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'intent' => ['required', Rule::in(['draft', 'publish'])],
        ]);
        $settings = self::validateSettings($request, $module);
        DB::transaction(function () use ($request, $module, $data, $settings): void {
            self::assertVersion($module, (int) $data['revision']);
            if ($module === 'global' && ! $request->user()->can('manage-cms-staff')) {
                $settings = self::preserveEmailAddresses($settings);
            }
            foreach (array_intersect_key($settings, array_flip(['background_image', 'social_image'])) as $field => $asset) {
                $settings[$field] = CmsMediaController::libraryImage($asset);
            }
            self::record($module, $data['intent'] === 'publish' ? 'published' : 'saved', $settings, $request);
        });

        return to_route('cms.website.configuration.edit', $module)->with('notice', $data['intent'] === 'publish' ? 'Website changes published.' : 'Draft saved.');
    }

    public function restore(Request $request, string $module, int $revision): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        DB::transaction(function () use ($request, $module, $revision, $data): void {
            self::assertVersion($module, (int) $data['revision']);
            $snapshot = self::history($module)->findOrFail($revision);
            $settings = $snapshot->content;
            if ($module === 'global' && ! $request->user()->can('manage-cms-staff')) {
                $settings = self::preserveEmailAddresses($settings);
            }
            self::record($module, 'restored', $settings, $request);
        });

        return to_route('cms.website.configuration.edit', $module)->with('notice', 'Revision restored as a draft.');
    }

    public function previewState(Request $request): JsonResponse
    {
        $settings = self::validateSettings($request, 'appearance');
        if (isset($settings['background_image'])) {
            $settings['background_image'] = DB::transaction(fn () => CmsMediaController::libraryImage($settings['background_image']));
        }

        return BuilderPreviewState::store($request, 'site:appearance', $settings);
    }

    public function preview(Request $request): JsonResponse
    {
        $snapshot = BuilderPreviewState::read($request, 'site:appearance')
            ?? self::history('appearance')->latest('id')->first()?->content
            ?? self::defaults('appearance');

        return response()->json(self::theme($snapshot))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private static function validateSettings(Request $request, string $module): array
    {
        $rules = ['values' => ['sometimes', 'array']];
        $asset = ['nullable', 'string', Rule::exists('media_details', 'path')];
        if ($module === 'appearance') {
            foreach (array_merge(...array_values(config('site-appearance'))) as $key => $spec) {
                $kind = $spec[3] ?? null;
                $rules['values.'.$key] = match (true) {
                    $kind === 'image' => $asset,
                    $kind === null => ['nullable', 'regex:/^#[a-fA-F0-9]{6}$/D'],
                    is_string($kind[0]) => ['nullable', Rule::in($kind)],
                    default => ['nullable', ($spec[4] ?? null) === 'integer' ? 'integer' : 'numeric', 'between:'.implode(',', $kind)],
                };
            }
        } else {
            $rules += [
                'values.business_name' => ['nullable', 'string', 'max:120'],
                'values.social_image' => $asset,
                'values.catalogue_sort' => ['nullable', Rule::in(['featured', 'new', 'trending', 'bestsellers', 'price-low', 'price-high'])],
                'values.timezone' => ['nullable', 'timezone:all'],
                'values.catalogue_message' => ['nullable', 'string', 'max:250'],
                'values.hide_wishlist' => ['nullable', 'boolean'],
                'values.hide_social_sharing' => ['nullable', 'boolean'],
                'values.noindex' => ['nullable', 'boolean'],
                'values.robots_disallow' => ['nullable', 'string', 'max:2000'],
            ];
            if ($request->user()->can('manage-cms-staff')) {
                foreach (array_keys(config('business-email.mailboxes')) as $mailbox) {
                    $rules['values.'.$mailbox.'_email'] = ['bail', 'nullable', 'string', 'email:rfc', 'max:254', function ($field, $value, $fail): void {
                        if (! BusinessEmailService::allowed($value)) {
                            $fail('Choose an address available for website email.');
                        }
                    }];
                }
            }
        }
        $rules['values'][] = 'array:'.implode(',', array_map(fn ($key) => substr($key, 7), array_slice(array_keys($rules), 1)));
        $values = array_filter($request->validate($rules)['values'] ?? [], fn ($value): bool => $value !== null && $value !== '');
        if (isset($values['robots_disallow'])) {
            $paths = preg_split('/\R/', trim($values['robots_disallow']), flags: PREG_SPLIT_NO_EMPTY);
            foreach ($paths as $path) {
                if (! preg_match('~^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]*$~D', trim($path))) {
                    throw ValidationException::withMessages(['values.robots_disallow' => 'Enter one local path per line.']);
                }
            }
            $values['robots_disallow'] = implode("\n", array_unique(array_map('trim', $paths)));
        }

        return $values;
    }

    private static function preserveEmailAddresses(array $settings): array
    {
        $keys = array_map(fn (string $mailbox): string => $mailbox.'_email', array_keys(config('business-email.mailboxes')));

        return array_diff_key($settings, array_flip($keys)) + array_intersect_key(self::published('global'), array_flip($keys));
    }

    public static function assertVersion(string $module, int $version): void
    {
        WebsiteProfile::query()->lockForUpdate()->findOrFail(1);
        if ((int) self::history($module)->latest('id')->value('id') !== $version) {
            throw ValidationException::withMessages(['revision' => 'A newer revision exists. Reload before saving.']);
        }
    }

    public static function record(string $module, string $action, array $content, Request $request): void
    {
        BuilderRevision::query()->create([
            'subject' => 'site:'.$module,
            'action' => $action,
            'content' => $content,
            'user_id' => $request->user()->id,
        ]);
    }

    public static function theme(array $values): object
    {
        $tokens = [];
        $fonts = ['serif' => 'Georgia, serif', 'geist' => 'var(--font-geist-sans), Arial, sans-serif', 'system' => 'system-ui, sans-serif'];
        $shadows = ['none' => 'none', 'soft' => 'var(--shadow-raised)', 'raised' => 'var(--shadow-overlay)'];
        foreach (array_merge(...array_values(config('site-appearance'))) as $key => $spec) {
            if (! isset($values[$key])) {
                continue;
            }
            $value = $values[$key];
            $tokens[$spec[2]] = match ($key) {
                'primary', 'secondary' => $value,
                'heading_font', 'body_font' => $fonts[$value],
                'shadow' => $shadows[$value],
                'background_image' => 'url("'.CmsController::imageUrl($value).'")',
                default => $value.(($spec[4] ?? null) === 'px' ? 'px' : ''),
            };
        }
        if (isset($values['primary'])) {
            $tokens += [
                '--blue' => $values['primary'],
                '--button-primary-bg' => $values['primary'],
                '--focus-ring' => $values['primary'],
                '--dusty-rose' => $values['primary'],
            ];
        }

        if (isset($values['secondary'])) {
            $tokens += [
                '--blue-dark' => $values['secondary'],
                '--button-primary-hover' => $values['secondary'],
                '--button-light-text' => $values['secondary'],
            ];
        }
        if (isset($values['accent'])) {
            $tokens['--accent-rose'] = $values['accent'];
        }

        return (object) $tokens;
    }

    public static function globalSettings(): array
    {
        $settings = self::published('global');
        if (isset($settings['social_image'])) {
            $settings['social_image'] = CmsController::imageUrl(CmsMediaController::assetPath($settings['social_image']) ?? $settings['social_image']);
        }

        return $settings;
    }
}
