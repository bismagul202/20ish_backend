@php($linkType = $section[$prefix.'_link_type'] ?? (empty($section[$prefix.'_url']) ? 'legacy' : (str_starts_with($section[$prefix.'_url'], 'https://') ? 'external' : 'internal')))
<div data-destination>
    <label>Destination type
        <select name="{{ $key }}[{{ $prefix }}_link_type]" data-link-type>
            @foreach (['legacy' => 'Existing default', 'page' => 'Existing Page', 'category' => 'Category', 'product' => 'Product', 'collection' => 'Collection', 'internal' => 'Custom Internal URL', 'external' => 'External URL', 'none' => 'No Link'] as $value => $label)
                <option value="{{ $value }}" @selected($linkType === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label data-entity-picker hidden>Search destinations
        <input list="" type="search" data-entity-search autocomplete="off">
        <input type="hidden" name="{{ $key }}[{{ $prefix }}_link_ref]" value="{{ $section[$prefix.'_link_ref'] ?? '' }}" data-link-ref>
    </label>
    <label data-manual-link>Destination URL
        <input name="{{ $key }}[{{ $prefix }}_url]" maxlength="500" value="{{ $section[$prefix.'_url'] ?? '' }}" placeholder="/shop">
    </label>
</div>
