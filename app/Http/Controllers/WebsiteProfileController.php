<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\WebsiteProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WebsiteProfileController extends Controller
{
    public function edit(): View
    {
        $profile = WebsiteProfile::query()->findOrFail(1);
        $settings = $profile->draft ?? $profile->published ?? [];

        return view('cms.website-profile', compact('profile', 'settings'));
    }

    public function preview(): JsonResponse
    {
        $profile = WebsiteProfile::query()->findOrFail(1);

        return response()->json($profile->draft ?? $profile->published)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function availability(Request $request): JsonResponse
    {
        $settings = WebsiteProfile::query()->find(1)?->published;

        return response()->json([
            ...($request->filled('path') ? [
                'redirect' => RedirectManagerController::lookup($request->string('path')->limit(250)->toString()),
                'noindex' => (bool) (SiteConfigurationController::published('global')['noindex'] ?? false),
            ] : []),
            'maintenance' => (bool) ($settings['maintenance'] ?? false),
            'title' => $settings['maintenance_title'] ?? 'We’ll be back soon',
            'message' => $settings['maintenance_message'] ?? '20ISH is temporarily unavailable while we make updates.',
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request): RedirectResponse
    {
        $link = 'regex:~^(?:/(?!/)[^\\\\\s]*|https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:[/?#][^\\\\\s]*)?)$~D';
        $color = 'regex:/^#[0-9a-fA-F]{6}$/D';
        $rules = [
            'revision' => ['required', 'integer', 'min:0'],
            'intent' => ['required', Rule::in(['draft', 'preview', 'publish'])],
            'settings' => ['required', 'array'],
            'settings.name' => ['nullable', 'string', 'max:100'],
            'settings.tagline' => ['nullable', 'string', 'max:160'],
            'settings.primary_color' => ['nullable', $color],
            'settings.secondary_color' => ['nullable', $color],
            'settings.font' => ['nullable', Rule::in(['system', 'serif'])],
            'settings.header_logo_width' => ['nullable', 'integer', 'between:36,200'],
            'settings.footer_logo_width' => ['nullable', 'integer', 'between:36,240'],
            'settings.announcement_visible' => ['required', 'boolean'],
            'settings.announcement_title' => ['nullable', 'string', 'max:100'],
            'settings.announcement_text' => ['nullable', 'string', 'max:300'],
            'settings.announcement_url' => ['nullable', 'string', 'max:500', $link],
            'settings.announcement_color' => ['nullable', $color],
            'settings.footer_background' => ['nullable', $color],
            'settings.footer_color' => ['nullable', $color],
            'settings.email' => ['nullable', 'email:rfc', 'max:254'],
            'settings.phone' => ['nullable', 'regex:/^\+?[0-9(). -]{6,35}$/D'],
            'settings.address' => ['nullable', 'string', 'max:350'],
            'settings.hours' => ['nullable', 'string', 'max:250'],
            'settings.maintenance' => ['sometimes', 'boolean'],
            'settings.maintenance_title' => ['nullable', 'string', 'max:100'],
            'settings.maintenance_message' => ['nullable', 'string', 'max:400'],
            'settings.seo_title' => ['nullable', 'string', 'max:150'],
            'settings.seo_description' => ['nullable', 'string', 'max:255'],
        ];
        foreach (['header', 'mobile', 'footer', 'social'] as $menu) {
            $key = "settings.{$menu}_links";
            $rules[$key] = ['sometimes', 'array', 'max:50'];
            $rules[$key.'.*'] = ['array:label,href,group'];
            $rules[$key.'.*.label'] = ['required', 'string', 'max:100'];
            $rules[$key.'.*.href'] = ['required', 'string', 'max:500', $link];
            $rules[$key.'.*.group'] = ['nullable', 'string', 'max:100'];
            $rules["settings.custom_{$menu}"] = ['sometimes', 'boolean'];
        }
        $rules['settings'][1] .= ':'.implode(',', array_map(fn (string $key): string => substr($key, 9),
            array_filter(array_keys($rules), fn (string $key): bool => str_starts_with($key, 'settings.') && substr_count($key, '.') === 1)));

        $data = $request->validate($rules);
        $settings = $data['settings'];
        foreach (['header', 'mobile', 'footer', 'social'] as $menu) {
            $settings["{$menu}_links"] = array_values($settings["{$menu}_links"] ?? []);
            $settings["custom_{$menu}"] = (bool) ($settings["custom_{$menu}"] ?? false);
        }
        $settings['announcement_visible'] = (bool) $settings['announcement_visible'];

        DB::transaction(function () use ($request, $data, $settings): void {
            $profile = WebsiteProfile::query()->lockForUpdate()->findOrFail(1);
            if ($profile->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Someone saved a newer version. Reload website settings before saving.']);
            }
            foreach (['maintenance', 'maintenance_title', 'maintenance_message'] as $field) {
                if (! $request->user()->can('manage-cms-staff') || ! array_key_exists($field, $settings)) {
                    $settings[$field] = $profile->published[$field] ?? null;
                }
            }
            $settings['maintenance'] = (bool) $settings['maintenance'];
            $profile->draft = $settings;
            $published = $data['intent'] === 'publish';
            if ($published) {
                $profile->published = $settings;
            }
            $profile->revision++;
            $profile->save();
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'subject_type' => $profile->getMorphClass(),
                'subject_id' => $profile->id,
                'event' => $published ? 'published' : 'saved',
                'description' => $published ? 'Published website settings' : 'Saved website settings draft',
            ]);
        });

        if ($data['intent'] === 'preview') {
            return redirect()->away('/?preview=website');
        }

        return to_route('cms.website.edit')->with('notice', $data['intent'] === 'publish' ? 'Website settings published.' : 'Website settings draft saved.');
    }
}
