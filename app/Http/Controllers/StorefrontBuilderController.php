<?php

namespace App\Http\Controllers;

use App\Models\WebsiteProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StorefrontBuilderController extends Controller
{
    public function edit(string $module): View
    {
        $query = StorefrontBuilderContent::history($module);
        $latest = (clone $query)->latest('id')->first();
        $publishedRevision = (clone $query)->where('action', 'published')->latest('id')->value('id');
        $history = $query->with('editor')->latest('id')->paginate(15);
        $version = $latest?->id ?? 0;
        $sections = $latest?->content ?? StorefrontBuilderContent::defaults($module);
        $previous = old('builder_sections');
        $submitted = is_string($previous) ? json_decode($previous, true) : null;
        if (is_array($submitted) && array_is_list($submitted)) {
            $sections = [];
            foreach ($submitted as $row) {
                if (! is_array($row) || ! is_string($row['id'] ?? null) || ! is_string($row['type'] ?? null)
                    || ! isset(StorefrontBuilderContent::TYPES[$module][$row['type']])) {
                    continue;
                }
                $scalarFields = array_filter($row, is_scalar(...));
                $scalarFields['wording'] = is_array($row['wording'] ?? null) ? array_filter($row['wording'], is_string(...)) : [];
                $sections[] = $scalarFields;
            }
        }
        $builderTitle = StorefrontBuilderContent::MODULES[$module];
        $types = StorefrontBuilderContent::TYPES[$module];
        $publicationStatus = $publishedRevision && $publishedRevision === $version ? 'Published' : ($version ? 'Draft' : 'Imported');
        $previewUrl = '/?preview=storefront-'.$module;
        $previewEndpoint = route('cms.website.builders.preview-state', $module, false);
        $restoreUrl = fn (int $id): string => route('cms.website.builders.restore', [$module, $id]);

        return view('cms.storefront-builder', compact('module', 'types', 'sections', 'history', 'version', 'publishedRevision', 'builderTitle', 'publicationStatus', 'previewUrl', 'previewEndpoint', 'restoreUrl'));
    }

    public function update(Request $request, string $module): RedirectResponse
    {
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'intent' => ['required', Rule::in(['draft', 'publish', 'preview'])],
        ]);
        $rows = $this->validatedRows($request, $module);
        $published = $input['intent'] === 'publish';
        DB::transaction(function () use ($request, $module, $rows, $input, $published): void {
            $this->assertVersion($module, (int) $input['revision']);
            foreach (StorefrontBuilderContent::mediaPaths($rows) as $path) {
                CmsMediaController::libraryImage($path);
            }
            StorefrontBuilderContent::history($module)->create([
                'subject' => 'storefront:'.$module,
                'user_id' => $request->user()->id,
                'action' => $published ? 'published' : 'saved',
                'content' => $rows,
            ]);
        });

        if ($input['intent'] === 'preview') {
            return redirect()->away('/?preview=storefront-'.$module);
        }

        return to_route('cms.website.builders.edit', $module)->with('notice', $published ? 'Storefront changes published.' : 'Draft saved.');
    }

    public function restore(Request $request, string $module, int $revision): RedirectResponse
    {
        $version = (int) $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];
        DB::transaction(function () use ($request, $module, $revision, $version): void {
            $this->assertVersion($module, $version);
            $snapshot = StorefrontBuilderContent::history($module)->findOrFail($revision);
            StorefrontBuilderContent::history($module)->create([
                'subject' => $snapshot->subject,
                'user_id' => $request->user()->id,
                'action' => 'restored',
                'content' => $snapshot->content,
            ]);
        });

        return to_route('cms.website.builders.edit', $module)->with('notice', 'Revision restored to the draft.');
    }

    public function previewState(Request $request, string $module): JsonResponse
    {
        return BuilderPreviewState::store($request, 'storefront:'.$module, $this->validatedRows($request, $module));
    }

    public function preview(Request $request, string $module): JsonResponse
    {
        $rows = BuilderPreviewState::read($request, 'storefront:'.$module)
            ?? StorefrontBuilderContent::history($module)->latest('id')->first()?->content
            ?? StorefrontBuilderContent::defaults($module);

        return response()->json(StorefrontBuilderContent::present($rows, BuilderDestinations::choices(published: true)))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function assertVersion(string $module, int $version): void
    {
        WebsiteProfile::query()->lockForUpdate()->findOrFail(1);
        if ((int) StorefrontBuilderContent::history($module)->latest('id')->value('id') !== $version) {
            throw ValidationException::withMessages(['revision' => 'Someone saved a newer draft. Reload the builder before saving.']);
        }
    }

    private function validatedRows(Request $request, string $module): array
    {
        $request->validate(['builder_sections' => ['required', 'string', 'json', 'max:300000']]);
        $request->merge(['rows' => json_decode($request->input('builder_sections'), true)]);
        $types = StorefrontBuilderContent::TYPES[$module];
        $fields = config('storefront-builders.'.$module.'.fields', []);
        $wording = config('storefront-builders.'.$module.'.wording', []);
        $rules = [
            'rows' => ['present', 'array', 'list', 'max:150'],
            'rows.*.id' => ['required', 'string', 'distinct:strict', 'regex:/^[a-z0-9-]{1,100}$/D'],
            'rows.*.type' => ['required', Rule::in(array_keys($types))],
            'rows.*.label' => ['nullable', 'string', 'max:160'],
            'rows.*.parent' => ['nullable', 'string', 'max:100'],
            'rows.*.enabled' => ['required', 'boolean'],
            'rows.*.menu' => ['nullable', Rule::in(['desktop', 'mobile'])],
            'rows.*.variant' => ['nullable', Rule::in(['published'])],
            'rows.*.alt' => ['nullable', 'string', 'max:250'],
            'rows.*.button_link_type' => ['nullable', Rule::in(['legacy', 'page', 'category', 'product', 'collection', 'internal', 'external', 'none'])],
            'rows.*.button_link_ref' => ['nullable', 'string', 'max:150'],
            'rows.*.button_url' => ['nullable', 'string', 'max:500'],
            'rows.*.announcement_visible' => ['nullable', 'boolean'],
            'rows.*.newsletter_visible' => ['nullable', 'boolean'],
        ];
        if ($wording) {
            $rules['rows.*.wording'] = ['nullable', 'array'];
            $rules['rows.*.wording.*'] = ['nullable', 'string', 'max:1000'];
        }
        foreach (StorefrontBuilderContent::imageFields() as $image) {
            $rules['rows.*.'.$image] = ['nullable', 'string', 'max:500'];
        }
        foreach ($fields as $key => $label) {
            $rules['rows.*.'.$key] = match ($key) {
                'email' => ['nullable', 'email:rfc', 'max:254'],
                'announcement_color', 'footer_background', 'footer_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'],
                'header_logo_width' => ['nullable', 'integer', 'between:36,200'],
                'footer_logo_width' => ['nullable', 'integer', 'between:36,240'],
                'desktop_menu', 'mobile_menu' => ['nullable', Rule::in(['desktop', 'mobile'])],
                'search_icon', 'account_icon', 'wishlist_icon', 'cart_icon' => ['nullable', Rule::in(['search', 'user', 'heart', 'bag'])],
                default => ['nullable', 'string', 'max:1000'],
            };
        }
        $keys = array_map(fn (string $rule): string => substr($rule, 7), array_filter(array_keys($rules),
            fn (string $rule): bool => str_starts_with($rule, 'rows.*.') && substr_count($rule, '.') === 2));
        $rules['rows.*'] = ['array:'.implode(',', $keys)];
        $rows = $request->validate($rules)['rows'];
        $index = array_column($rows, null, 'id');
        $destinations = BuilderDestinations::choices();

        $native = 0;
        foreach ($rows as &$row) {
            $row['enabled'] = (bool) $row['enabled'];
            if (isset($row['wording'])) {
                $row['wording'] = array_intersect_key($row['wording'], array_flip($wording));
            }
            foreach (['announcement_visible', 'newsletter_visible'] as $field) {
                if (isset($row[$field])) {
                    $row[$field] = (bool) $row[$field];
                }
            }
            if (str_starts_with($row['type'], 'native-')) {
                $native++;
                $row['enabled'] = true;
            }
            $this->validatePlacement($row, $index, $module);
            $this->validateDestination($row, $destinations);
            foreach (StorefrontBuilderContent::imageFields() as $field) {
                if ($path = $row[$field] ?? null) {
                    $row[$field] = CmsMediaController::assetPath($path) ?? $path;
                    $allowed = DB::table('media_details')->where('path', $row[$field])->exists();
                    if (! $allowed && ! preg_match('~^storefront/[a-z0-9-]+\.webp$~D', $row[$field])) {
                        throw ValidationException::withMessages(['builder_sections' => 'Choose an existing Media Library image.']);
                    }
                }
            }
        }
        if ($module !== 'navigation' && $native !== 1) {
            throw ValidationException::withMessages(['builder_sections' => 'Keep one settings section in this builder.']);
        }

        return $rows;
    }

    private function validatePlacement(array $row, array $index, string $module): void
    {
        $parentId = $row['parent'] ?? null;
        $parent = $index[$parentId] ?? null;
        $type = $row['type'];
        $valid = match ($module) {
            'navigation' => isset($row['menu']) && ($parentId
                ? $parent && ($parent['menu'] ?? null) === $row['menu']
                    && in_array($parent['type'], ['group', 'dropdown', 'mega'], true) && $type !== 'mega'
                : $type !== 'group'),
            'footer' => $type === 'link' ? ($parent['type'] ?? null) === 'column' : ! $parentId,
            default => ! $parentId,
        };
        $seen = [$row['id'] => true];
        for ($ancestor = $parent; $ancestor; $ancestor = $index[$ancestor['parent'] ?? ''] ?? null) {
            if (isset($seen[$ancestor['id']]) || count($seen) >= 8) {
                $valid = false;
                break;
            }
            $seen[$ancestor['id']] = true;
        }
        if (! $valid) {
            throw ValidationException::withMessages(['builder_sections' => 'Choose a valid parent in the same menu or footer. Nesting is limited to eight levels.']);
        }
        if (blank($row['label'] ?? null) && $type !== 'column') {
            throw ValidationException::withMessages(['builder_sections' => 'Enter a label for every item.']);
        }
    }

    private function validateDestination(array &$row, array $destinations): void
    {
        $type = $row['button_link_type'] ?? 'none';
        $url = $row['button_url'] ?? '';
        $ref = $row['button_link_ref'] ?? '';
        $valid = match ($type) {
            'internal' => preg_match('~^/(?![/\\\\])[^\\\\\s]*$~D', $url),
            'external' => filter_var($url, FILTER_VALIDATE_URL) && str_starts_with($url, 'https://') && ! str_contains($url, '\\'),
            'legacy', 'none' => ! in_array($row['type'], ['link', 'promotion', 'policy', 'social'], true),
            default => isset($destinations[$type][$ref]),
        };
        if (! $valid) {
            throw ValidationException::withMessages(['builder_sections' => 'Choose a destination for '.$row['label'].'.']);
        }
        if (! in_array($type, ['internal', 'external'], true)) {
            unset($row['button_url']);
        }
        if (! isset($destinations[$type])) {
            unset($row['button_link_ref']);
        }
    }
}
