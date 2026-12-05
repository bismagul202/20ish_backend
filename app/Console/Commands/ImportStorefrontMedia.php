<?php

namespace App\Console\Commands;

use App\Http\Controllers\CmsMediaController;
use App\Models\Banner;
use App\Models\BuilderRevision;
use App\Models\HomepageLayout;
use App\Models\Page;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class ImportStorefrontMedia extends Command
{
    protected $signature = 'cms:import-storefront-media {--json : Print the inventory and verification counts as JSON}';

    protected $description = 'Import storefront image bytes into the Media Library and link working drafts';

    private const REMOTE_SOURCE = '~^https://images\.unsplash\.com/photo-[a-z0-9-]+(?:\?[a-z0-9=&]+)?$~D';

    private const IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_ICO => 'ico',
    ];

    public function handle(): int
    {
        $frontend = realpath(base_path('../twentyfinds-frontend'));
        if ($frontend === false) {
            $this->error('The sibling storefront source directory could not be found.');

            return self::FAILURE;
        }

        [$sources, $databaseReferences] = $this->inventory($frontend);
        $stats = ['imported' => 0, 'reused' => 0, 'duplicates' => 0];
        $failures = [];
        $resolved = [];
        // Register original CMS files first so the importer can reuse existing uploads.
        uasort($sources, fn (array $left, array $right): int => isset($right['disk']) <=> isset($left['disk']));

        foreach ($sources as $source => $location) {
            try {
                [$path, $created] = $this->import($source, $location);
                $stats[$created ? 'imported' : 'reused']++;
                if (isset($resolved[$path])) {
                    $stats['duplicates']++;
                }
                $resolved[$path][] = $source;
            } catch (\Exception $exception) {
                $failures[$source] = $exception->getMessage();
            }
        }

        [$drafts, $slots, $rewritten] = $this->linkDrafts();
        $result = [
            'discovered' => count($sources),
            'database_reference_occurrences' => $databaseReferences,
            ...$stats,
            'unique_assets' => count($resolved),
            'library_records' => DB::table('media_details')->where('path', 'like', 'cms/%')->count(),
            'drafts_updated' => $drafts,
            'connected_builder_image_slots' => $slots,
            'slots_rewritten' => $rewritten,
            'failed' => $failures,
        ];
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            foreach ($result as $label => $value) {
                if (is_array($value)) {
                    foreach ($value as $source => $failure) {
                        $this->warn($source.' — '.$failure);
                    }
                } else {
                    $this->line(Str::headline($label).': '.$value);
                }
            }
        }

        return $failures === [] ? self::SUCCESS : self::FAILURE;
    }

    private function inventory(string $frontend): array
    {
        $sources = [];
        $disk = Storage::disk('public');
        foreach ($disk->allFiles('cms') as $path) {
            if (preg_match(CmsMediaController::PATH_PATTERN, $path)) {
                $sources[$path] = ['disk' => $path];
            }
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($frontend.'/public', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && preg_match('~\.(?:jpe?g|png|webp|ico)$~iD', $file->getFilename())) {
                $sources[substr($file->getPathname(), strlen($frontend.'/public'))] = ['local' => $file->getPathname()];
            }
        }

        // The storefront sample catalogue constructs these URLs from photo IDs.
        $sample = file_get_contents($frontend.'/src/features/storefront/data.ts');
        preg_match_all('/unsplash\("(photo-[a-z0-9-]+)"(?:,\s*(\d+))?\)/', $sample, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            [, $photo] = $match;
            $width = $match[2] ?? 900;
            $url = 'https://images.unsplash.com/'.$photo.'?auto=format&fit=crop&w='.($width ?: 900).'&q=85';
            $sources[$url] = ['remote' => $url];
        }

        $references = [];
        foreach (CmsMediaController::IMAGE_COLUMNS as [$table, $column]) {
            array_push($references, ...DB::table($table)->whereNotNull($column)->pluck($column)->all());
        }
        foreach (DB::table('media_details')->where('path', 'not like', 'cms/%')->pluck('path') as $path) {
            $references[] = $path;
        }
        foreach (HomepageLayout::query()->cursor() as $layout) {
            foreach (['draft', 'published', 'scheduled'] as $state) {
                array_push($references, ...$this->sectionPaths($layout->$state ?? []));
            }
        }
        foreach (Page::withTrashed()->whereNotNull('blocks')->cursor() as $page) {
            array_push($references, ...$this->sectionPaths($page->blocks));
        }
        foreach (BuilderRevision::query()->cursor() as $revision) {
            array_push($references, ...$this->sectionPaths($revision->subject === 'homepage' ? $revision->content : ($revision->content['blocks'] ?? [])));
        }

        foreach (array_unique(array_filter($references)) as $reference) {
            $source = CmsMediaController::sourceName($reference);
            if (isset($sources[$source])) {
                continue;
            }
            if (preg_match(CmsMediaController::PATH_PATTERN, $source)) {
                // An earlier run generated this CMS file. It is an output, not another source.
                if (DB::table('media_sources')->where('asset_path', $source)->exists() && $disk->exists($source)) {
                    continue;
                }
                $sources[$source] = ['disk' => $source];
            } elseif (str_starts_with($source, '/')) {
                $local = realpath($frontend.'/public'.$source);
                $sources[$source] = ['local' => $local && str_starts_with($local, $frontend.'/public/') ? $local : null];
            } else {
                $sources[$source] = ['remote' => $source];
            }
        }

        // Generated objects are outputs even though the disk inventory sees them on a rerun.
        foreach (DB::table('media_sources')->pluck('asset_path')->unique() as $path) {
            if (! DB::table('media_sources')->where('source_key', hash('sha256', $path))->exists()) {
                unset($sources[$path]);
            }
        }

        return [$sources, count(array_filter($references))];
    }

    private function sectionPaths(array $sections): array
    {
        return array_merge(...array_map(HomepageLayout::mediaPaths(...), $sections));
    }

    private function import(string $source, array $location): array
    {
        $disk = Storage::disk('public');
        $key = hash('sha256', $source);
        $prior = DB::table('media_sources')->where('source_key', $key)->value('asset_path');

        if (isset($location['remote']) && $prior && $disk->exists($prior)) {
            $expected = DB::table('media_details')->where('path', $prior)->value('sha256');
            if ($expected && $expected === hash('sha256', $disk->get($prior))) {
                return [$prior, false];
            }
        }

        if (isset($location['disk'])) {
            $bytes = $disk->get($location['disk']);
        } elseif (isset($location['local'])) {
            $bytes = file_get_contents($location['local']);
        } elseif (isset($location['remote']) && preg_match(self::REMOTE_SOURCE, $location['remote'])) {
            $bytes = Http::timeout(12)->connectTimeout(5)->withoutRedirecting()
                ->retry(2, 250)->get($location['remote'])->throw()->body();
        } else {
            throw new RuntimeException('Image source is missing or outside the storefront image provider.');
        }

        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        $extension = $size ? (self::IMAGE_TYPES[$size[2]] ?? null) : null;
        if (! $extension) {
            throw new RuntimeException('Source did not contain a supported raster image.');
        }

        $sha = hash('sha256', $bytes);
        $existing = DB::table('media_details')->where('sha256', $sha)->value('path');
        $path = $existing ?? $location['disk'] ?? 'cms/'.substr($sha, 0, 40).'.'.$extension;
        $created = ! $disk->exists($path);
        if ($created) {
            if (! $disk->put($path, $bytes)) {
                throw new RuntimeException('Could not write image to Laravel public storage.');
            }
        } elseif (hash('sha256', $disk->get($path)) !== $sha) {
            throw new RuntimeException('Stored image does not match its source checksum.');
        }

        DB::transaction(function () use ($source, $path, $sha, $size, $bytes, $key): void {
            $legacy = 'storefront/'.ltrim($source, '/');
            $metadata = DB::table('media_details')->where('path', $legacy)->first();
            DB::table('media_details')->insertOrIgnore([
                'path' => $path,
                'title' => $metadata->title ?? Str::headline(pathinfo(parse_url($source, PHP_URL_PATH), PATHINFO_FILENAME)),
                'alt' => $metadata->alt ?? null,
            ]);
            DB::table('media_details')->where('path', $path)->update([
                'sha256' => $sha, 'mime_type' => $size['mime'], 'bytes' => strlen($bytes),
                'width' => $size[0], 'height' => $size[1],
            ]);
            DB::table('media_sources')->upsert([
                ['source_key' => $key, 'source' => $source, 'asset_path' => $path],
            ], ['source_key'], ['asset_path']);
        });

        return [$path, $created];
    }

    private function linkSection(array $section, callable $link): array
    {
        $imageFields = static function (array $entry) use ($link): array {
            foreach (['image_path', 'mobile_image_path'] as $field) {
                if (isset($entry[$field])) {
                    $entry[$field] = $link($entry[$field]);
                }
            }

            return $entry;
        };
        $section = $imageFields($section);
        if (isset($section['gallery_paths'])) {
            $section['gallery_paths'] = array_map($link, $section['gallery_paths']);
        }
        if (isset($section['category_media'])) {
            $section['category_media'] = array_map(
                fn (array $entry): array => isset($entry['path']) ? [...$entry, 'path' => $link($entry['path'])] : $entry,
                $section['category_media'],
            );
        }
        if (isset($section['cards'])) {
            $section['cards'] = array_map($imageFields, $section['cards']);
        }

        return $section;
    }

    private function linkDrafts(): array
    {
        return DB::transaction(function (): array {
            $aliases = DB::table('media_sources')->pluck('asset_path', 'source')->all();
            $assets = array_fill_keys(array_values($aliases), true);
            $drafts = $slots = $rewritten = 0;
            $linkPath = function (?string $value) use ($aliases, $assets, &$slots, &$rewritten): ?string {
                if (! $value) {
                    return $value;
                }
                $asset = $aliases[CmsMediaController::sourceName($value)] ?? null;
                if ($asset || isset($assets[$value])) {
                    $slots++;
                }
                if ($asset && $asset !== $value) {
                    $rewritten++;
                }

                return $asset ?? $value;
            };
            $link = fn (array $sections): array => array_map(
                fn (array $section): array => $this->linkSection($section, $linkPath), $sections,
            );

            $layout = HomepageLayout::query()->lockForUpdate()->findOrFail(1);
            $homepage = $layout->draftSections();
            $campaigns = Banner::query()->whereIn('placement', ['hero', 'homepage', 'promotion'])
                ->where('status', 'active')
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->orderBy('sort_order')->orderBy('id')->get();
            $updated = $link(array_map(function (array $section) use ($campaigns, $aliases): array {
                $campaign = match ($section['type'] ?? null) {
                    'hero' => $campaigns->first(fn (Banner $banner): bool => in_array($banner->placement, ['hero', 'homepage'])),
                    'offers' => $campaigns->firstWhere('placement', 'promotion'),
                    default => null,
                };
                foreach (['image_path', 'mobile_image_path'] as $field) {
                    $source = $campaign?->$field;
                    if ($source && ! array_key_exists($field, $section) && isset($aliases[CmsMediaController::sourceName($source)])) {
                        $section[$field] = $source;
                    }
                }

                return $section;
            }, $homepage));
            if ($updated !== $homepage) {
                $layout->draft = $updated;
                $layout->revision++;
                $layout->save();
                BuilderRevision::query()->create(['subject' => 'homepage', 'action' => 'media-import', 'content' => $updated]);
                $drafts++;
            }

            foreach (Page::query()->lockForUpdate()->cursor() as $page) {
                $subject = 'page:'.$page->id;
                $revision = BuilderRevision::query()->where('subject', $subject)->latest('id')->first();
                $snapshot = $revision?->content ?? ['title' => $page->title, 'content' => $page->content, 'layout' => $page->layout, 'blocks' => $page->blocks ?? []];
                $sections = $snapshot['blocks'] ?? [];
                $updated = $link($sections);
                if ($updated !== $sections) {
                    BuilderRevision::query()->create(['subject' => $subject, 'action' => 'media-import', 'content' => [...$snapshot, 'blocks' => $updated]]);
                    $drafts++;
                }
            }

            return [$drafts, $slots, $rewritten];
        });
    }
}
