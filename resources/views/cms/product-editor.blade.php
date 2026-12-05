@php
    $styles = \App\Models\Product::OPTION_STYLES;
    $hasVariants = $item->exists && $item->variants()->exists();
    $style = old('option_style', $item->option_style ?? ($hasVariants ? 'variant_list' : 'simple'));
    $assignment = old('category_id', $item->category_id);
    $mainCategory = is_numeric($assignment) ? ($categoryRoots[(int) $assignment] ?? null) : null;
    $selectedSubcategory = old('subcategory_id', $mainCategory && (int) $assignment !== $mainCategory ? $assignment : null);
    $selectedSubcategory = is_numeric($selectedSubcategory) ? (int) $selectedSubcategory : null;
    $children = $categories->whereNotNull('parent_id');
    $currentChildren = $children->filter(fn ($child) => $mainCategory !== null && ($categoryRoots[$child->id] ?? null) === $mainCategory);
@endphp
<form class="panel product-editor" data-product-editor method="post" enctype="multipart/form-data" action="{{ route('cms.save', ['products', $item->id]) }}">
    @csrf
    <section class="product-edit-section" aria-labelledby="product-basics">
        <h2 id="product-basics">Product basics</h2>
        <div class="fields">
            <label>Product title <input name="name" data-product-title required maxlength="255" value="{{ old('name', $item->name) }}"></label>
            <label>Status
                <select name="status">
                    @foreach (['draft' => 'Draft', 'active' => 'Published', 'archived' => 'Archived'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $item->status ?? 'draft') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Category
                <select name="category_id" data-product-category required>
                    <option value="">Select a category</option>
                    @foreach ($categories->whereNull('parent_id') as $category)
                        <option value="{{ $category->id }}" @selected($mainCategory === $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Subcategory
                <select name="subcategory_id" data-product-subcategory @disabled($currentChildren->isEmpty())>
                    <option value="">{{ $mainCategory === null ? 'Select a category first' : ($currentChildren->isEmpty() ? 'No subcategories available' : 'Select a subcategory (optional)') }}</option>
                    @foreach ($currentChildren as $child)
                        <option value="{{ $child->id }}" @selected($selectedSubcategory === $child->id)>{{ $child->name }}</option>
                    @endforeach
                </select>
            </label>
            <template data-product-subcategories>
                @foreach ($children as $child)
                    <option value="{{ $child->id }}" data-root="{{ $categoryRoots[$child->id] ?? '' }}">{{ $child->name }}</option>
                @endforeach
            </template>
            <label>SKU <input name="sku" maxlength="255" value="{{ old('sku', $item->sku) }}"><small>Leave blank to generate a SKU automatically.</small></label>
            <label>URL slug <input name="slug" data-product-slug pattern="[a-z0-9_-]+" maxlength="150" value="{{ old('slug', $item->slug) }}" placeholder="Generated from product title">
                @unless ($item->exists)<small data-slug-preview>Leave blank to generate it automatically.</small>@endunless
            </label>
            <label>Tags <input name="tags" maxlength="500" value="{{ old('tags', implode(', ', $item->tags ?? [])) }}"><small>Separate tags with commas.</small></label>
            <label>Price <input type="number" min="0.01" max="19.99" step="0.01" name="selling_price" required value="{{ old('selling_price', $item->selling_price) }}"></label>
            <div class="checks full">
                @foreach (['is_new_arrival' => 'New Arrivals', 'is_featured' => 'Trending Finds', 'is_bestseller' => 'Bestseller'] as $flag => $label)
                    <input type="hidden" name="{{ $flag }}" value="0"><label><input type="checkbox" name="{{ $flag }}" value="1" @checked(old($flag, $item->$flag))> {{ $label }}</label>
                @endforeach
            </div>
        </div>
    </section>
    <section class="product-edit-section" aria-labelledby="product-options">
        <h2 id="product-options">Product options and stock</h2>
        <div class="fields">
            <label>Option style
                <select name="option_style" data-option-style required>
                    @foreach ($styles as $value => [$label, $axes])
                        <option value="{{ $value }}" data-axes="{{ implode(' ', $axes) }}" @selected($style === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <small>For example, design and colour for keychains, colour and size for abayas, or colour only for scarves.</small>
            </label>
            @unless ($hasVariants)
                <label data-simple-stock @if($style !== 'simple') hidden @endif>Available stock
                    <input type="number" name="initial_stock" min="0" max="1000000" value="{{ old('initial_stock') }}" @disabled($style !== 'simple')>
                    <small>Optional for simple products. Leave blank if stock is managed separately.</small>
                </label>
            @endunless
        </div>
        <div data-new-options @if($style === 'simple') hidden @endif>
            <p class="muted">Add a row for each combination you sell. For example, Burgundy / Small and Burgundy / Medium can have different stock.</p>
            <div class="product-option-rows" data-option-rows>
                @foreach (old('new_variants', []) as $index => $row)
                    @include('cms.product-option-row', compact('index', 'row'))
                @endforeach
            </div>
            <template data-option-template>@include('cms.product-option-row', ['index' => '__INDEX__', 'row' => []])</template>
            <button class="button quiet" type="button" data-add-option>Add option</button>
        </div>
    </section>
    <section class="product-edit-section" aria-labelledby="product-content">
        <h2 id="product-content">Description and specifications</h2>
        <div class="fields">
            <label class="full">Short description <textarea name="short_description" maxlength="500" rows="2">{{ old('short_description', $item->short_description) }}</textarea></label>
            <label class="full">Full description <textarea name="description" maxlength="30000" rows="6">{{ old('description', $item->description) }}</textarea></label>
            @foreach (\App\Models\Product::DETAIL_FIELDS as $field => $label)
                <label>{{ $label }}<textarea name="details[{{ $field }}]" maxlength="3000" rows="3">{{ old('details.'.$field, $item->details[$field] ?? '') }}</textarea>
                    @if ($field === 'highlights')<small>Enter one feature per line.</small>@endif
                </label>
            @endforeach
        </div>
    </section>
    <section class="product-edit-section" aria-labelledby="product-gallery">
        <h2 id="product-gallery">Photo gallery</h2>
        <label>Add product photos
            <input type="file" name="images[]" data-product-images accept="image/jpeg,image/png,image/webp" multiple>
            <small>Select up to 8 photos at once. JPG, PNG or WebP, up to 2 MB each and 7 MB total per save.</small>
        </label>
        <p class="muted" data-photo-count aria-live="polite" hidden></p>
        <div class="photos" data-photo-previews hidden></div>
    </section>
    <details class="product-edit-section">
        <summary>Search engine listing (SEO)</summary>
        <div class="fields">
            <label>SEO title <input name="meta_title" maxlength="150" value="{{ old('meta_title', $item->meta_title) }}"></label>
            <label>SEO description <textarea name="meta_description" maxlength="255" rows="3">{{ old('meta_description', $item->meta_description) }}</textarea></label>
        </div>
    </details>
    <button class="save">{{ $item->exists ? 'Save changes' : 'Save product' }}</button>
</form>
<script src="/cms-product-editor.js" defer></script>
