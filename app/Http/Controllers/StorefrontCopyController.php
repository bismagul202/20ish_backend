<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StorefrontCopyController extends Controller
{
    private const IMAGE_PLACEMENTS = [
        'site' => ['site-logo', 'site-icon'],
        'footer' => ['footer-logo', 'footer-payment-1', 'footer-payment-2', 'footer-payment-3', 'footer-payment-4'],
        'homepage' => ['homepage', 'promotion', 'studio-handmade', 'studio-personalise', 'studio-wedding-nikah', 'budget-10'],
        'shop' => ['shop', 'new-in'],
        'about' => ['about', 'about-fashion', 'about-stationery'],
        'contact' => ['contact'],
        'our-handmade-story' => ['our-handmade-story'],
        'personalisation' => ['personalisation'],
        'wedding-nikah' => ['wedding-nikah'],
    ];

    public function edit(Request $request): View
    {
        $definitions = self::editableDefinitions();
        $groups = array_values(array_unique(array_map(fn (string $key): string => explode('.', $key, 2)[0], array_keys($definitions))));
        $selected = $request->string('group')->toString() ?: 'homepage';
        abort_unless(in_array($selected, $groups, true), 404);
        $fields = array_filter($definitions, fn (string $key): bool => str_starts_with($key, $selected.'.'), ARRAY_FILTER_USE_KEY);
        $overrides = DB::table('storefront_copy')->whereIn('key', array_keys($fields))->pluck('value', 'key');

        $placements = self::IMAGE_PLACEMENTS[$selected] ?? [];

        return view('cms.copy', compact('groups', 'selected', 'fields', 'overrides', 'placements'));
    }

    public function update(Request $request): RedirectResponse
    {
        $definitions = self::editableDefinitions();
        $data = $request->validate([
            'group' => ['required', 'string', 'max:100'],
            'copy' => ['required', 'array'],
            'copy.*' => ['nullable', 'string', 'max:8000'],
        ]);
        $updates = [];
        $resets = [];
        foreach ($data['copy'] as $key => $value) {
            if (! is_string($key) || ! isset($definitions[$key]) || ! str_starts_with($key, $data['group'].'.')) {
                throw ValidationException::withMessages(['copy' => 'An editable field was not recognised.']);
            }

            if ($value === null || $value === $definitions[$key]) {
                $resets[] = $key;

                continue;
            }

            if (str_starts_with($key, 'links.') && ! preg_match('~^(?:/(?!/)[^\\\\\s]*|https://[a-zA-Z0-9.-]+(?::[0-9]+)?(?:[/?#][^\\\\\s]*)?)$~D', $value)) {
                throw ValidationException::withMessages(['copy' => 'Enter a storefront path or an HTTPS URL.']);
            }

            if ($key === 'contact.whatsapp-number' && ! preg_match('/^[1-9][0-9]{7,14}$/D', $value)) {
                throw ValidationException::withMessages(['copy' => 'Enter the WhatsApp number with country code and digits only.']);
            }

            self::validatePlaceholders($key, $definitions[$key], $value);

            $updates[] = ['key' => $key, 'value' => $value];
        }

        DB::transaction(function () use ($updates, $resets): void {
            DB::table('storefront_copy')->whereIn('key', $resets)->delete();
            DB::table('storefront_copy')->upsert($updates, ['key'], ['value']);
        });

        return to_route('cms.copy', ['group' => $data['group']])->with('notice', '20ISH content published.');
    }

    private static function editableDefinitions(): array
    {
        return array_filter(self::definitions(), fn (string $key): bool => ! preg_match('/^faq\.(?:question-|answer-|group-)/', $key), ARRAY_FILTER_USE_KEY);
    }

    public static function validatePlaceholders(string $key, string $default, string $value): void
    {
        preg_match_all('/\{[a-zA-Z][a-zA-Z0-9_]*\}/', $default, $expected);
        preg_match_all('/\{[a-zA-Z][a-zA-Z0-9_]*\}/', $value, $received);
        if (array_diff($expected[0], $received[0]) || array_diff($received[0], $expected[0])) {
            throw ValidationException::withMessages(['copy' => "Keep the placeholders for {$key}: ".implode(', ', $expected[0])]);
        }
    }

    public static function definitions(): array
    {
        return json_decode(file_get_contents(resource_path('storefront-copy.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
