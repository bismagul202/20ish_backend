@extends('cms.layout')
@php
    $addSubcategory = $section === 'categories' && ! $item->exists && request()->query('preset') === 'subcategory';
    $isSubcategory = $addSubcategory || ($section === 'categories' && $item->parent_id !== null);
    $record = $isSubcategory ? 'subcategory' : \Illuminate\Support\Str::singular($section);
    $sectionLink = $isSubcategory ? ['section' => $section, 'tab' => 'subcategories'] : $section;
    $catalog = in_array($section, ['categories', 'products']);
    $name = $catalog ? 'name' : 'title';
    $copy = $section === 'pages' ? 'content' : 'description';
    $imageUrl = \App\Http\Controllers\CmsController::imageUrl($item->image_path);
@endphp
@section('title', ($item->exists ? 'Edit ' : 'Add ').$record)
@section('content')
    <a class="back" href="{{ ($section === 'pages' ? route('cms.pages') : route('cms.section', $sectionLink)) }}">Back to {{ $isSubcategory ? 'subcategories' : $section }}</a>
    <h1>{{ $item->exists ? 'Edit' : 'Add' }} {{ $record }}</h1>
    @if ($section === 'products')
        @include('cms.product-editor')
    @else
    <form class="panel" method="post" enctype="multipart/form-data" action="{{ $addSubcategory ? route('cms.save', ['section' => $section, 'preset' => 'subcategory']) : route('cms.save', [$section, $item->id]) }}">
        @csrf
        <div class="fields">
            <label>{{ ucfirst($name) }}
                <input name="{{ $name }}" required maxlength="255" value="{{ old($name, $item->$name) }}">
            </label>
            <label>Status
                <select name="status">
                    @if ($section === 'categories')
                        @foreach (\App\Models\Category::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $item->status ?? 'draft') === $value)>{{ $label }}</option>
                        @endforeach
                    @else
                    <option value="draft" @selected(old('status', $item->status ?? 'draft') === 'draft')>Draft</option>
                    @php($published = $section === 'pages' ? 'published' : 'active')
                    <option value="{{ $published }}" @selected(old('status', $item->status) === $published)>Published</option>
                    @if ($section === 'products')<option value="archived" @selected(old('status', $item->status) === 'archived')>Archived</option>@endif
                    @endif
                </select>
            </label>
            @if ($section !== 'banners')
                <label>URL slug
                    <input name="slug" pattern="[a-z0-9_-]+" maxlength="150" required value="{{ old('slug', $item->slug) }}">
                    <small>Use lowercase letters, numbers, hyphens or underscores.</small>
                    @if ($section === 'pages')<small>Use <code>homepage</code> to edit hero copy or <code>about</code>, <code>contact</code>, <code>faq</code>, <code>shipping</code>, <code>returns</code>, <code>privacy</code> or <code>terms</code> to edit an existing page. Use <code>site-announcement</code> or <code>site-footer</code> for those site-wide sections.</small>@endif
                </label>
            @endif

            @if ($catalog)
                @php($categoryField = $section === 'categories' ? 'parent_id' : 'category_id')
                <label>{{ $section === 'categories' ? 'Parent category' : 'Category' }}
                    <select name="{{ $categoryField }}" @required($section === 'products' || $addSubcategory)>
                        <option value="">{{ $addSubcategory ? 'Select a parent category' : ($section === 'categories' ? 'Top-level category' : 'Select a category') }}</option>
                        @foreach ($categories as $category)
                            @if ($section !== 'categories' || $item->id !== $category->id)
                                <option value="{{ $category->id }}" @selected((string) old($categoryField, $item->$categoryField) === (string) $category->id)>{{ $category->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
            @endif

            @if ($section === 'banners')
                <label>Placement
                    <select name="placement">
                        @foreach (\App\Http\Controllers\CmsController::BANNER_PLACEMENTS as $value => $label)
                            <option value="{{ $value }}" @selected(old('placement', $item->placement === 'hero' ? 'homepage' : $item->placement) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Button label <input name="button_label" maxlength="100" value="{{ old('button_label', $item->button_label) }}"></label>
                <label class="full">Banner description <textarea name="description" maxlength="4000" rows="3">{{ old('description', $item->description) }}</textarea></label>
                <label>Button destination <input name="target_url" placeholder="/shop" value="{{ old('target_url', $item->target_url) }}"><small>Optional 20ISH page path, such as /shop or /shop?deals=1.</small></label>
                <label>Starts at (UTC) <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $item->starts_at?->format('Y-m-d\TH:i')) }}"></label>
                <label>Ends at (UTC) <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $item->ends_at?->format('Y-m-d\TH:i')) }}"></label>
            @endif

            @if (in_array($section, ['categories', 'banners']))
                <label>Display order <input type="number" name="sort_order" required min="0" max="65535" value="{{ old('sort_order', $item->sort_order ?? 0) }}"><small>Lower numbers appear first.</small></label>
                <label class="full">Image
                    @if ($imageUrl)<img class="preview" src="{{ $imageUrl }}" alt="Current image">@endif
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                    <small>JPG, PNG or WebP, up to 2 MB.</small>
                </label>
                <label class="full">Or use an image from the media library
                    <input name="library_image" value="{{ old('library_image') }}" placeholder="cms/…">
                    <small>@can('manage-cms-content')Copy a file path from the <a href="{{ route('cms.media.index') }}" target="_blank" rel="noopener">media library</a>.@else Enter a file path provided by a content manager.@endcan</small>
                </label>
            @endif

            @if (in_array($section, ['categories', 'banners'], true))
                @php($extra = $section === 'banners' ? ['mobile_image', $item->mobile_image_path, 'Mobile image'] : ['category_banner', $item->banner_path, 'Category hero banner'])
                <label class="full">{{ $extra[2] }}
                    @if ($extra[1])<img class="preview" src="{{ \App\Http\Controllers\CmsController::imageUrl($extra[1]) }}" alt="Current image">@endif
                    <input type="file" name="{{ $extra[0] }}" accept="image/jpeg,image/png,image/webp">
                </label>
                @if ($extra[1])<div class="checks full"><label><input type="checkbox" name="remove_{{ $extra[0] }}" value="1"> Remove this image</label></div>@endif
            @endif

            @if ($section === 'categories')
                <div class="checks full">
                    <input type="hidden" name="storefront_visible" value="0">
                    <label><input type="checkbox" name="storefront_visible" value="1" @checked(old('storefront_visible', $item->storefront_visible ?? true))> Visible on storefront</label>
                    <input type="hidden" name="notify_enabled" value="0">
                    <label><input type="checkbox" name="notify_enabled" value="1" @checked(old('notify_enabled', $item->notify_enabled ?? true))> Show launch notification form</label>
                </div>
                <label>Coming Soon heading <input name="coming_soon_heading" maxlength="150" value="{{ old('coming_soon_heading', $item->coming_soon_heading) }}"></label>
                <label>Expected launch date <input type="date" name="expected_launch_date" value="{{ old('expected_launch_date', $item->expected_launch_date?->format('Y-m-d')) }}"><small>Optional. Use a confirmed estimate. This date never changes the category status automatically.</small></label>
                <label class="full">Coming Soon description <textarea name="coming_soon_description" maxlength="6000" rows="4">{{ old('coming_soon_description', $item->coming_soon_description) }}</textarea></label>
                <label>Coming Soon banner
                    @if ($item->coming_soon_banner_path)<img class="preview" src="{{ \App\Http\Controllers\CmsController::imageUrl($item->coming_soon_banner_path) }}" alt="Current Coming Soon banner">@endif
                    <input type="file" name="coming_soon_banner" accept="image/jpeg,image/png,image/webp">
                </label>
                <label>Or select a Media Library file path
                    <input name="coming_soon_banner_library" value="{{ old('coming_soon_banner_library') }}" placeholder="cms/…">
                    @can('manage-cms-content')<small>Copy a path from the <a href="{{ route('cms.media.index') }}" target="_blank" rel="noopener">Media Library</a>.</small>@endcan
                </label>
                @if ($item->coming_soon_banner_path)<div class="checks full"><label><input type="checkbox" name="remove_coming_soon_banner" value="1"> Remove Coming Soon banner override</label></div>@endif
            @endif

            @if ($section !== 'banners')
                <label class="full">{{ ucfirst($copy) }} <textarea name="{{ $copy }}" rows="{{ $section === 'pages' ? 11 : 5 }}" maxlength="30000">{{ old($copy, $item->$copy) }}</textarea></label>
            @endif
            @if ($section === 'pages')
                @include('cms.page-blocks')
                <label>SEO title <input name="meta_title" maxlength="150" value="{{ old('meta_title', $item->meta_title) }}"></label>
                <label>SEO description <input name="meta_description" maxlength="255" value="{{ old('meta_description', $item->meta_description) }}"></label>
            @endif
        </div>
        <button class="save">Save changes</button>
        @if ($section === 'pages' && $item->exists)
            <a class="button quiet" href="/pages/{{ $item->slug }}?preview=page" target="_blank" rel="noopener">Preview saved page</a>
            <a class="button quiet" href="{{ route('cms.confirm-delete', ['pages', $item->id]) }}">Delete page</a>
        @endif
    </form>
    @endif
    @if ($item->exists && in_array($section, ['products', 'categories'], true))
        <p class="save"><a href="{{ route('cms.confirm-delete', [$section, $item->id]) }}">Delete {{ \Illuminate\Support\Str::singular($section) }}</a></p>
    @endif

    @if ($section === 'products' && $item->exists)
        <section class="panel save">
            <h2>Product variants</h2>
            <p class="muted">Use a name such as Small / Burgundy. Leave the price empty to use the product price.</p>
            @foreach ($item->variants->load('inventory') as $option)
                <details class="variant-entry">
                    <summary>{{ $option->name ?: $option->sku }} &middot; {{ $option->is_active ? 'Published' : 'Draft' }}</summary>
                    @include('cms.variant', ['product' => $item, 'option' => $option])
                </details>
            @endforeach
            <h3>Add variant</h3>
            @include('cms.variant', ['product' => $item, 'option' => null])
        </section>
    @endif

    @if ($section === 'products' && $item->exists && $item->images->isNotEmpty())
        <section class="panel save">
            <h2>Product photos</h2>
            <div class="photos">
                @foreach ($item->images->sortByDesc('is_primary') as $photo)
                    <article class="photo">
                        <img src="{{ \App\Http\Controllers\CmsController::imageUrl($photo->image_path) }}" alt="{{ $photo->alt_text ?: $item->name }}">
                        <div class="photo-actions">
                            @if ($photo->is_primary)
                                <span class="pill">Primary</span>
                            @else
                                <form method="post" action="{{ route('cms.image', [$item, $photo, 'primary']) }}">@csrf<button class="quiet">Set primary</button></form>
                            @endif
                            <form method="post" action="{{ route('cms.image', [$item, $photo, 'remove']) }}">@csrf<button class="quiet">Remove</button></form>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
@endsection
