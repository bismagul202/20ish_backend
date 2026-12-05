@php($sharedEnabled = !isset($module) && !($singleSection ?? false))
<div class="builder-workspace" data-builder @if (isset($module)) data-storefront-module="{{ $module }}" data-max-sections="150" @endif @if ($sharedEnabled) data-capture-url="{{ route('cms.reusable.save', [], false) }}" @endif @if ($singleSection ?? false) data-single-section @endif data-active-panel="{{ ($singleSection ?? false) ? 'editor' : 'preview' }}" data-preview-endpoint="{{ $previewEndpoint ?? '' }}" data-types-list='@json($types)'>
    <script type="application/json" data-destination-options>@json(\App\Http\Controllers\BuilderDestinations::choices())</script>
    @foreach (['page', 'category', 'product', 'collection'] as $group)
        <datalist id="builder-destinations-{{ $group }}"></datalist>
    @endforeach
    @if (isset($module))
        <p class="storefront-save-state" data-storefront-save-state role="status">{{ $publicationStatus === 'Imported' ? 'Using imported storefront content' : 'All changes saved' }}</p>
        <div class="storefront-editor-grid">
            <section class="storefront-editor-panel" aria-labelledby="storefront-editor-heading">
                <header class="storefront-list-heading">
                    <div>
                        <h2 id="storefront-editor-heading">{{ ['navigation' => 'Menu links', 'header' => 'Header content', 'footer' => 'Footer content'][$module] }}</h2>
                        <p>Open an item to edit it. Use the handles or arrows to reorder items.</p>
                    </div>
                    <button type="button" data-add-section>{{ ['navigation' => 'Add menu item', 'header' => 'Add promotional link', 'footer' => 'Add footer item'][$module] }}</button>
                </header>
                @if ($module === 'navigation')
                    <div class="storefront-menu-switch photo-actions" aria-label="Menu to edit">
                        <button type="button" class="quiet" data-menu-view="desktop" aria-pressed="true">Desktop</button>
                        <button type="button" class="quiet" data-menu-view="mobile" aria-pressed="false">Mobile</button>
                    </div>
                @endif
                <div class="storefront-rows" data-section-fields>
                    @foreach ($sections as $index => $section)
                        @include('cms.storefront-builder-row')
                    @endforeach
                </div>
                <p class="storefront-empty" data-empty-section hidden>No items here yet.</p>
                <p class="storefront-status" role="status" data-builder-status></p>
            </section>
            <aside class="storefront-editor-panel storefront-structure" aria-labelledby="storefront-structure-heading">
                <h2 id="storefront-structure-heading">{{ $module === 'navigation' ? 'Menu structure' : ucfirst($module).' structure' }}</h2>
                <p>Visible items in your draft.</p>
                <ul data-storefront-structure></ul>
                <p>Publish to apply your changes to the storefront.</p>
            </aside>
        </div>
        <dialog class="panel builder-dialog storefront-preview-dialog" data-builder-storefront-preview>
            <div class="storefront-preview-heading">
                <h2>Storefront preview</h2>
                <button type="button" class="quiet" data-close-dialog>Close preview</button>
            </div>
            <div class="builder-preview">@include('cms.builder-preview')</div>
        </dialog>
    @else
    <div class="builder-panel-switcher photo-actions" role="group" aria-label="Builder panels">
        @foreach (['sections' => 'Sections', 'preview' => 'Preview', 'editor' => 'Edit section'] as $panel => $label)
            <button class="quiet" type="button" data-builder-panel="{{ $panel }}" aria-controls="builder-{{ $panel }}" aria-pressed="{{ $panel === 'preview' ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <aside class="panel builder-outline" id="builder-sections" aria-label="Page sections">
        <h2>{{ isset($module) ? "Items" : "Sections" }}</h2>
        <button type="button" class="quiet" data-add-section @if($singleSection ?? false) hidden @endif>Add section</button>
        @if ($sharedEnabled)<a href="{{ route('cms.reusable.index') }}">Manage reusable sections</a>@endif
        <ol data-outline></ol>
        <p class="muted" role="status" data-builder-status></p>
    </aside>
    <section class="panel builder-preview" id="builder-preview" aria-label="Storefront preview">
        @include('cms.builder-preview')
    </section>
    <section class="panel builder-inspector" id="builder-editor" aria-label="Section editor">
        <div data-section-fields>
            @php($saved = array_column($sections, null, 'id'))
            @foreach (old('sections', $sections) as $index => $section)
                @include($sectionView ?? 'cms.homepage-section', ['section' => \App\Models\HomepageLayout::resolveShared(array_replace($saved[$section['id']] ?? [], $section))])
            @endforeach
        </div>
        <p class="muted" data-empty-section>Select a section to edit its fields.</p>
    </section>
    @endif
    <template data-section-template>
        @include($sectionView ?? 'cms.homepage-section', ['index' => 'NEW', 'section' => ['id' => '', 'type' => 'content', 'enabled' => true]])
    </template>
    <dialog class="panel builder-dialog" data-section-library>
        <h2>{{ isset($module) ? "Item types" : "Section library" }}</h2>
        <div class="builder-type-list">
            @foreach ($types as $type => $label)
                @if (! str_starts_with($type, 'native-') && ! in_array($type, ['services', 'signature', 'offers', 'legacy']) && !(($module ?? null) === 'footer' && $type === 'link'))
                    <button type="button" class="quiet" data-add-type="{{ $type }}">{{ $label }}</button>
                @endif
            @endforeach
        </div>
        @if ($sharedEnabled)
            <h3>Reusable sections</h3>
            @forelse (\App\Http\Controllers\ReusableSectionController::entries(true) as $sharedId => $revision)
                @php($block = $revision->content['blocks'][0])
                @if (isset($types[$block['type']]))
                    <div>
                        <p>{{ ($block['title'] ?? '') ?: $types[$block['type']] }}</p>
                        <button type="button" class="quiet" data-insert-shared="{{ $sharedId }}" data-link-section>Add linked</button>
                        <button type="button" class="quiet" data-insert-shared="{{ $sharedId }}">Add copy</button>
                        <template data-shared-template="{{ $sharedId }}">
                            @include('cms.homepage-section', ['index' => 'NEW', 'section' => $block])
                        </template>
                    </div>
                @endif
            @empty
                <p class="muted">Publish a reusable section to add it here.</p>
            @endforelse
        @endif
        <button type="button" class="quiet save" data-close-dialog>Close</button>
    </dialog>
    <dialog class="panel builder-dialog" data-media-dialog data-library-url="{{ route('cms.media.index') }}" data-upload-url="{{ route('cms.media.upload') }}">
        <h2>Media Library</h2>
        <div class="toolbar">
            <label>Search images <input type="search" data-media-search></label>
            <label>Upload images <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-media-upload></label>
        </div>
        <p role="status" data-media-status></p>
        <div class="builder-media-results" data-media-results></div>
        <div class="photo-actions">
            <button type="button" class="quiet" data-media-previous>Previous</button>
            <button type="button" class="quiet" data-media-next>Next</button>
            <button type="button" class="quiet" data-close-dialog>Close</button>
        </div>
    </dialog>
</div>
<script type="module" src="/cms-page-builder.js"></script>
