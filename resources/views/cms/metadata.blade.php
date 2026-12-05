@extends('cms.layout')
@section('title', 'SEO settings')
@section('content')
    <header class="dashboard-heading">
        <div><h1>Search and sharing</h1><p class="muted">Manage metadata for published storefront destinations.</p></div>
        <div class="photo-actions"><a class="button quiet" href="/sitemap.xml">Sitemap</a><a class="button quiet" href="/robots.txt">Robots.txt</a><a class="button quiet" href="{{ route('cms.website.configuration.edit', 'global') }}">Indexing rules</a></div>
    </header>
    <form class="toolbar" method="get">
        <label>Search pages, categories and products <input type="search" name="q" value="{{ $q }}"></label>
        <label>Filter <select name="filter">
            <option value="">All</option>
            @foreach (['missing' => 'Unset overrides', 'duplicate' => 'Duplicate metadata', 'excluded' => 'Excluded from indexing or sitemap'] as $key => $name)
                <option value="{{ $key }}" @selected($filter === $key)>{{ $name }}</option>
            @endforeach
        </select></label>
        <button class="quiet">Filter</button>
    </form>
    <details class="panel" @if ($q || $filter) open @endif>
        <summary>Storefront destinations ({{ $routes->count() }})</summary>
        <div class="scroll" style="max-height: 360px">
            <table><thead><tr><th>Destination</th><th>Metadata</th></tr></thead><tbody>
                @forelse ($routes as $entry)
                    <tr><td><a href="{{ route('cms.metadata.edit', ['path' => $entry['url'], 'q' => $q, 'filter' => $filter]) }}">{{ $entry['label'] }}</a><br><small>{{ $entry['url'] }}</small></td>
                        <td>{{ $entry['missing'] ? 'Uses storefront defaults' : 'Custom metadata' }} @if ($entry['duplicate']) <strong>· Duplicate</strong>@endif @if ($entry['excluded']) · Excluded @endif</td></tr>
                @empty
                    <tr><td colspan="2">No matching destinations.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </details>
    <form class="panel" method="post" action="{{ route('cms.metadata.update') }}" enctype="multipart/form-data" data-site-configuration
        data-default-title="{{ $seoDefaults['title'] }}" data-default-description="{{ $seoDefaults['description'] }}">
        @csrf
        <input type="hidden" name="path" value="{{ $path }}">
        <h2>{{ $path }}</h2>
        <div class="fields">
            @foreach (['title' => ['Meta title', 150, 60], 'description' => ['Meta description', 255, 155], 'keywords' => ['Meta keywords', 255, null], 'og_title' => ['Social sharing title', 150, 60], 'og_description' => ['Social sharing description', 255, 155], 'canonical' => ['Canonical URL', 500, null]] as $key => [$label, $limit, $guidance])
                <label>{{ $label }}
                    <input name="{{ $key }}" value="{{ old($key, $metadata?->$key) }}" maxlength="{{ $limit }}" @if (isset($seoDefaults[$key])) placeholder="{{ $seoDefaults[$key] }}" @endif>
                    @if ($guidance)<small data-seo-count="{{ $key }}" data-guide="{{ $guidance }}"></small>@endif
                </label>
            @endforeach
            @include('cms.builder-image', ['label' => 'Social sharing image', 'name' => 'og_asset', 'remove' => 'remove_og_image', 'path' => old('og_asset', $metadata?->og_image)])
            @foreach (['allow_index' => 'Search indexing', 'allow_follow' => 'Follow links', 'sitemap' => 'Include in sitemap'] as $key => $label)
                <label>{{ $label }} <select name="{{ $key }}">
                    <option value="1" @selected((bool) old($key, $metadata?->$key ?? true))>Yes</option>
                    <option value="0" @selected(!(bool) old($key, $metadata?->$key ?? true))>No</option>
                </select></label>
            @endforeach
            @if (str_starts_with($path, '/products/'))
                <label>Product structured data <select name="product_structured_data">
                    <option value="0">Disabled</option><option value="1" @selected((bool) old('product_structured_data', $metadata?->product_structured_data))>Enabled</option>
                </select></label>
            @endif
            <section class="panel" aria-label="Search result preview"><h3>Search result</h3><small>{{ $path }}</small><h4 data-seo-preview="title"></h4><p data-seo-preview="description"></p></section>
            <section class="panel" aria-label="Social sharing preview"><h3>Social sharing</h3><img class="preview" data-seo-social-image data-default-image="{{ \App\Http\Controllers\CmsController::imageUrl($defaultSocialImage) }}" alt="" hidden><h4 data-seo-preview="og_title"></h4><p data-seo-preview="og_description"></p></section>
        </div>
        <button class="save">Publish SEO settings</button>
        @include('cms.site-media-dialog')
    </form>
    <script type="module" src="/cms-site-configuration.js"></script>
@endsection
