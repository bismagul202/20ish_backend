@php($key = "sections[$index]")
@php($defaults = $fallbacks[$section['type']] ?? [])
<section class="builder-section" data-section hidden
    @if ($section['type'] === 'native-body' && in_array($page?->slug ?? null, ['shipping', 'returns', 'privacy', 'terms', 'our-handmade-story', 'personalisation', 'wedding-nikah']) && empty($section['title']) && empty($section['description'])) data-outline-hidden @endif>
    <input type="hidden" name="{{ $key }}[id]" value="{{ $section['id'] }}" data-id>
    <input type="hidden" name="{{ $key }}[type]" value="{{ $section['type'] }}" data-type>
    <input type="hidden" name="{{ $key }}[enabled]" value="{{ (int) $section['enabled'] }}" data-enabled>
    <input type="hidden" name="{{ $key }}[display]" value="{{ in_array($section['display'] ?? null, ['link-strip', 'signature-groups', 'collage-cards']) ? $section['display'] : '' }}" data-editorial-display @disabled(! in_array($section['display'] ?? null, ['link-strip', 'signature-groups', 'collage-cards']))>
    <h2 data-section-heading></h2>
    <input type="hidden" name="{{ $key }}[shared_section]" value="{{ $section['shared_section'] ?? '' }}" data-shared-section>
    @if (isset($section['shared_section']))
        <p>Linked to <a href="{{ route('cms.reusable.edit', $section['shared_section']) }}">a reusable section</a>. Duplicate this placement to make an independent copy.</p>
    @endif
    <div class="builder-fields" @if (isset($section['shared_section'])) hidden @endif>
        <details class="builder-field-group" open>
            <summary>Content</summary>
            <div>
                @if ($section['type'] !== 'native-checkout-content')
                    <label>Heading <input name="{{ $key }}[title]" value="{{ $section['title'] ?? '' }}" maxlength="150" placeholder="{{ $defaults['title'] ?? '' }}" data-section-title></label>
                <label data-types="hero native-hero native-policy-cta promotion trending new-arrivals offers signature">Eyebrow <input name="{{ $key }}[subtitle]" value="{{ $section['subtitle'] ?? '' }}" maxlength="150" placeholder="{{ $defaults['subtitle'] ?? '' }}"></label>
                <label>Description @if ($section['type'] === 'rich-text')<small>Use **bold**, *italic*, or lines beginning with - for a list.</small>@endif <textarea name="{{ $key }}[description]" maxlength="8000" rows="5" placeholder="{{ $defaults['description'] ?? '' }}">{{ $section['description'] ?? '' }}</textarea></label>
                @endif
                <div data-types="{{ implode(' ', array_filter(array_keys($types), fn ($type) => !str_starts_with($type, 'native-'))) }}{{ in_array($page?->slug ?? null, ['about', 'our-handmade-story', 'personalisation', 'wedding-nikah']) ? ' native-hero' : '' }} native-policy-cta native-contact-help">
                <label>Button label <input name="{{ $key }}[button_label]" value="{{ $section['button_label'] ?? '' }}" maxlength="100" placeholder="{{ $defaults['button_label'] ?? '' }}"></label>
                @include('cms.builder-link', ['prefix' => 'button'])
                </div>
                <div data-types="hero{{ in_array($page?->slug ?? null, ['our-handmade-story', 'personalisation', 'wedding-nikah']) ? ' native-hero' : '' }}">
                    <label>Secondary button label <input name="{{ $key }}[secondary_label]" value="{{ $section['secondary_label'] ?? '' }}" maxlength="100"></label>
                    @include('cms.builder-link', ['prefix' => 'secondary'])
                </div>
                <label data-types="categories category-grid">Category label overrides <small>One category slug and display label per line, separated by |.</small>
                    <textarea name="{{ $key }}[category_labels]" maxlength="2400" rows="4">{{ $section['category_labels'] ?? '' }}</textarea>
                </label>
                @foreach ($section['wording'] ?? [] as $copyKey => $value)
                    <label>{{ \Illuminate\Support\Str::headline(\Illuminate\Support\Str::after($copyKey, '.')) }}
                        <textarea name="{{ $key }}[wording][{{ $copyKey }}]" rows="2" maxlength="3000">{{ $value }}</textarea>
                    </label>
                @endforeach
                @include('cms.builder-shared-content')
                <div data-types="services benefits faq{{ ($page?->slug ?? null) === 'faq' ? ' native-body' : '' }}" data-repeat-items @if (isset($section['cards'])) data-legacy-replaced @endif>
                    <label>Items<textarea name="{{ $key }}[items]" maxlength="8000" rows="5" data-item-values>{{ $section['items'] ?? '' }}</textarea></label>
                    <div data-item-rows></div>
                    <button type="button" class="quiet" data-item-add>Add item</button>
                </div>
                <div data-types="native-contact-help">
                    @can('manage-cms-staff')
                        <p><a href="{{ route('cms.website.configuration.edit', 'global') }}#business-email">Manage public contact email addresses</a></p>
                    @endcan
                    <label>Phone <input type="tel" name="{{ $key }}[phone]" maxlength="35" value="{{ $section['phone'] ?? '' }}"></label>
                    <label>Address <textarea name="{{ $key }}[address]" maxlength="500">{{ $section['address'] ?? '' }}</textarea></label>
                    <label>Business hours <input name="{{ $key }}[hours]" maxlength="250" value="{{ $section['hours'] ?? '' }}"></label>
                </div>
                <div data-types="native-guides native-collections native-contact-help native-related native-support signature cards gallery benefits services faq{{ in_array($page?->slug ?? null, ['our-handmade-story', 'personalisation', 'wedding-nikah']) ? ' native-catalogue' : '' }}{{ ($page?->slug ?? null) === 'faq' ? ' native-body' : '' }}" data-card-editor>
                    <h3>Items</h3>
                    <input type="hidden" name="{{ $key }}[cards_present]" value="1" data-cards-present @disabled(! array_key_exists('cards', $section))>
                    <div data-card-list>
                        @foreach ($section['cards'] ?? [] as $position => $card)
                            @include('cms.builder-card', ['cardKey' => $key.'[cards]['.$position.']'])
                        @endforeach
                    </div>
                    <template data-card-template>
                        @include('cms.builder-card', ['cardKey' => $key.'[cards][CARD]', 'card' => []])
                    </template>
                    <button type="button" class="quiet" data-add-card>Add item</button>
                </div>
            </div>
        </details>
        <details class="builder-field-group">
            <summary>Media</summary>
            <div>
                <div data-types="hero native-hero native-story promotion offers image-text content legacy signature handmade occasions story">
                    @include('cms.builder-image', ['name' => $key.'[library_image]', 'remove' => $key.'[remove_image]', 'path' => $section['library_image'] ?? $section['image_path'] ?? null, 'label' => 'Desktop image', 'fallback' => $defaults['image'] ?? null])
                    <label>Image alt text <input name="{{ $key }}[alt]" maxlength="250" value="{{ $section['alt'] ?? '' }}"></label>
                    <label>Image focus <select name="{{ $key }}[image_position]">
                        <option value="">Default</option>
                        @foreach (['center', 'top', 'bottom', 'left', 'right'] as $position)
                            <option value="{{ $position }}" @selected(($section['image_position'] ?? null) === $position)>{{ ucfirst($position) }}</option>
                        @endforeach
                    </select></label>
                </div>
                <div data-types="hero native-hero native-story promotion offers image-text">
                    @include('cms.builder-image', ['name' => $key.'[mobile_library_image]', 'remove' => $key.'[remove_mobile_image]', 'path' => $section['mobile_library_image'] ?? $section['mobile_image_path'] ?? null, 'label' => 'Mobile image', 'fallback' => $defaults['mobile_image'] ?? null])
                </div>
                <div data-types="gallery" @if (isset($section['cards'])) data-legacy-replaced @endif>
                    @for ($position = 0; $position < 6; $position++)
                        @include('cms.builder-image', ['name' => $key.'[gallery_paths][]', 'remove' => null, 'path' => $section['type'] === 'native-collections' ? null : ($section['gallery_paths'][$position] ?? null), 'label' => 'Gallery image '.($position + 1)])
                    @endfor
                </div>
                <details data-types="categories category-grid">
                    <summary>Category image overrides</summary>
                    @for ($position = 0; $position < 6; $position++)
                        @php($entry = $section['category_media'][$position] ?? [])
                        <label>Category <select name="{{ $key }}[category_media][{{ $position }}][category]">
                            <option value="">Select a category</option>
                            @foreach ($categories as $slug => $label)
                                <option value="{{ $slug }}" @selected(($entry['category'] ?? null) === $slug)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                        @include('cms.builder-image', ['name' => $key.'[category_media]['.$position.'][path]', 'remove' => null, 'path' => $entry['path'] ?? null, 'label' => 'Category image'])
                    @endfor
                </details>
            </div>
        </details>
        <details class="builder-field-group">
            <summary>Layout</summary>
            <div>
                <div data-types="{{ implode(' ', array_merge(\App\Http\Controllers\BuilderSections::PRODUCT_TYPES, \App\Http\Controllers\BuilderSections::CATEGORY_TYPES)) }}">
                    <label>Display limit <input type="number" min="1" max="24" name="{{ $key }}[limit]" value="{{ $section['limit'] ?? '' }}"></label>
                    <label>Layout <select name="{{ $key }}[display]">
                        <option value="">Default</option>
                        @foreach (['grid' => 'Grid', 'carousel' => 'Carousel'] as $value => $label)
                            <option value="{{ $value }}" @selected(($section['display'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <label>Categories
                        <select multiple size="5" name="{{ $key }}[categories][]" data-ordered data-values='@json($section["categories"] ?? [])'>
                            @foreach ($categories as $slug => $label)<option value="{{ $slug }}">{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <div data-selection-order></div>
                </div>
                <div data-types="{{ implode(' ', \App\Http\Controllers\BuilderSections::PRODUCT_TYPES) }}">
                    <label>Product collection <select name="{{ $key }}[collection]">
                        <option value="">Section default</option>
                        @foreach (['trending' => 'Trending', 'new' => 'New arrivals', 'bestseller' => 'Best sellers', 'offers' => 'Special offers'] as $value => $label)
                            <option value="{{ $value }}" @selected(($section['collection'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <label>Selected products <select multiple size="5" name="{{ $key }}[products][]" data-ordered data-values='@json($section["products"] ?? [])'>
                        @foreach ($products as $slug => $label)<option value="{{ $slug }}">{{ $label }}</option>@endforeach
                    </select></label>
                    <div data-selection-order></div>
                </div>
                <label>Text alignment <select name="{{ $key }}[alignment]">
                    <option value="">Default</option>
                    @foreach (['left', 'center', 'right'] as $alignment)<option value="{{ $alignment }}" @selected(($section['alignment'] ?? null) === $alignment)>{{ ucfirst($alignment) }}</option>@endforeach
                </select></label>
            </div>
        </details>
        <details class="builder-field-group">
            <summary>Appearance</summary>
            <div>
                <label>Background preset <select name="{{ $key }}[background]">
                    <option value="">Default</option>
                    @foreach (['paper', 'rose', 'wine'] as $colour)<option value="{{ $colour }}" @selected(($section['background'] ?? null) === $colour)>{{ ucfirst($colour) }}</option>@endforeach
                </select></label>
                <label>Background colour <input name="{{ $key }}[background_color]" value="{{ $section['background_color'] ?? '' }}" maxlength="7" placeholder="#ffffff" pattern="#[a-fA-F0-9]{6}"></label>
                <label>Text colour <input name="{{ $key }}[text_color]" value="{{ $section['text_color'] ?? '' }}" maxlength="7" placeholder="#242424" pattern="#[a-fA-F0-9]{6}"></label>
            </div>
        </details>
    </div>
</section>
