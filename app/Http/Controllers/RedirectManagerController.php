<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RedirectManagerController extends Controller
{
    public function index(Request $request): View
    {
        $redirects = SiteConfigurationController::published('redirects');
        $history = SiteConfigurationController::history('redirects');
        $revision = (int) $history->latest('id')->value('id');
        $q = $request->string('q')->trim()->toString();
        $filter = $request->string('active')->toString();
        $selected = $redirects[$request->string('edit')->toString()] ?? [];
        $destinations = BuilderDestinations::choices(published: true);
        $rows = array_filter($redirects, fn (array $row): bool => ($filter === '' || (string) (int) $row['active'] === $filter)
            && ($q === '' || str_contains(strtolower($row['source'].' '.self::destination($row, $destinations)), strtolower($q))));

        return view('cms.redirect-manager', compact('rows', 'selected', 'revision', 'q', 'filter', 'destinations'));
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'id' => ['nullable', 'uuid'],
            'source' => ['required', 'string', 'max:200'],
            'target' => ['nullable', 'string', 'max:300'],
            'reference' => ['nullable', 'string', 'max:150'],
            'status' => ['required', Rule::in([301, 302])],
            'active' => ['required', 'boolean'],
        ]);
        $source = self::localPath($data['source']);
        $destinations = BuilderDestinations::choices(published: true);
        $entry = [
            'id' => $data['id'] ?? (string) Str::uuid(),
            'source' => $source,
            'target' => $data['target'] ?? '',
            'reference' => $data['reference'] ?? '',
            'status' => (int) $data['status'],
            'active' => (bool) $data['active'],
        ];
        if (! $source || ! self::destination($entry, $destinations)) {
            throw ValidationException::withMessages(['source' => 'Use a public local source path and a recognized public destination.']);
        }
        DB::transaction(function () use ($request, $data, $entry, $destinations): void {
            SiteConfigurationController::assertVersion('redirects', (int) $data['revision']);
            $rows = SiteConfigurationController::published('redirects');
            $rows[$entry['id']] = $entry;
            if (count($rows) > 500 || count(array_unique(array_column($rows, 'source'))) !== count($rows)) {
                throw ValidationException::withMessages(['source' => 'Use a unique source. Up to 500 redirects are supported.']);
            }
            $active = array_column(array_filter($rows, fn (array $row): bool => $row['active']), null, 'source');
            foreach ($active as $path => $row) {
                if (! self::resolve($path, $active, $destinations)) {
                    throw ValidationException::withMessages(['target' => 'This rule would create a redirect loop, a long chain, or an unavailable destination.']);
                }
            }
            SiteConfigurationController::record('redirects', 'published', $rows, $request);
        });

        return to_route('cms.website.redirects')->with('notice', 'Redirect saved.');
    }

    public function remove(Request $request, string $id): RedirectResponse
    {
        $version = (int) $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];
        DB::transaction(function () use ($request, $id, $version): void {
            SiteConfigurationController::assertVersion('redirects', $version);
            $rows = SiteConfigurationController::published('redirects');
            abort_unless(isset($rows[$id]), 404);
            unset($rows[$id]);
            SiteConfigurationController::record('redirects', 'published', $rows, $request);
        });

        return to_route('cms.website.redirects')->with('notice', 'Redirect removed.');
    }

    public static function lookup(string $path): ?array
    {
        $path = self::localPath($path);
        if (! $path) {
            return null;
        }
        $active = array_column(array_filter(SiteConfigurationController::published('redirects'), fn (array $row): bool => $row['active']), null, 'source');
        if (! isset($active[$path])) {
            return null;
        }
        $target = self::resolve($path, $active, BuilderDestinations::choices(published: true));

        return $target ? ['target' => $target, 'status' => $active[$path]['status']] : null;
    }

    private static function resolve(string $path, array $active, array $destinations): ?string
    {
        $seen = [];
        $target = $path;
        while (isset($active[$path])) {
            if (isset($seen[$path]) || count($seen) >= 15) {
                return null;
            }
            $seen[$path] = true;
            $target = self::destination($active[$path], $destinations);
            if (! $target) {
                return null;
            }
            $path = explode('?', $target, 2)[0];
        }

        return $target;
    }

    public static function destination(array $row, array $destinations): ?string
    {
        if ($row['reference'] !== '') {
            [$group, $id] = array_pad(explode('|', $row['reference'], 2), 2, '');
            $url = $destinations[$group][$id]['url'] ?? '';
        } else {
            $url = $row['target'];
            $registered = array_merge(...array_map(array_values(...), array_values($destinations)));
            if ($url !== '/'.ltrim($url, '/') || ! in_array($url, array_column($registered, 'url'), true)) {
                return null;
            }
        }

        return self::localPath(explode('?', $url, 2)[0]) ? $url : null;
    }

    public static function localPath(string $path): ?string
    {
        $path = rtrim($path, '/') ?: '/';
        if (! preg_match('~^/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?$~D', $path)
            || preg_match('~^/(admin|api|checkout|account|storage|_next)(?:/|$)~i', $path)) {
            return null;
        }

        return $path;
    }
}
